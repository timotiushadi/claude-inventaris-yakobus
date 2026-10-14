<?php

namespace Tests\Feature\Concurrency;

use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferStatus;
use App\Models\AssetLoan;
use App\Models\InterTenantTransfer;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Assets\FiscalCalendar;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Checkpoint 5.8b, M61 (default arsitek, pola M6): pengikat rute Fase 5 di MySQL SUNGGUHAN. Kolom string
 * MySQL memakai collation `utf8mb4_0900_ai_ci` (tidak membedakan huruf besar/kecil) sedangkan SQLite
 * membandingkan biner, jadi hanya di sini terbukti bahwa UUID atau nomor dengan huruf lain tidak
 * membuka baris tenant lain lewat `Route::bind('grant')`, `Route::bind('incoming')`, dan `scopeBindings()`
 * pada `{loan}`. Tidak ada proses kedua di sini; yang diuji perilaku pencarian, bukan kunci baris.
 *
 * Tiap kasus negatif dipasangkan dengan KONTROL positif: baris milik SENDIRI dengan huruf berbeda tetap
 * terbuka (MySQL tidak membedakan huruf), supaya 404 bukan hasil huruf yang salah dibaca.
 */
#[Group('mysql')]
class TenantBindingMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase;

    private Tenant $jp;

    private Tenant $ag;

    protected function setUp(): void
    {
        parent::setUp();

        // Job CI MySQL tidak membangun frontend (tanpa manifest Vite).
        $this->withoutVite();

        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();

        // Satu Admin di ketiga tenant: yang berbeda hanya tenant aktif sesi.
        $role = Role::query()->where('code', 'admin')->firstOrFail();
        $user = User::factory()->create();

        foreach ([$this->sy, $this->jp, $this->ag] as $tenant) {
            UserTenantRole::factory()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role_id' => $role->id,
                'granted_by' => $user->id,
            ]);
        }

        $this->actingAs($user);
    }

    private function selectTenant(Tenant $tenant): void
    {
        $this->post(route('tenant.selection.store'), ['tenant_id' => $tenant->id])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($tenant->id, session(TenantContext::SESSION_KEY));
    }

    /**
     * Catatan Hibah SY -> JP. Penjaga `creating` menuntut tenant asal = tenant aktif.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function syGrant(array $attributes = []): InterTenantTransfer
    {
        app(TenantContext::class)->set($this->sy, remember: false);

        return InterTenantTransfer::factory()->grant()->create([
            'from_tenant_id' => $this->sy->id,
            'to_tenant_id' => $this->jp->id,
            'from_asset_id' => $this->makeAsset()->id,
            ...$attributes,
        ]);
    }

    /**
     * (a) `{grant}` hanya terikat ke Buku milik tenant ASAL. Tenant tujuan (JP) dan tenant ketiga (AG) yang
     * memakai UUID huruf BESAR milik baris SY mendapat 404 yang sama dengan UUID acak. KONTROL: SY sendiri
     * membuka barisnya dengan UUID huruf besar (collation tidak membedakan huruf) dan mendapat 200.
     * Mutasi bukti merah: buang `where('from_tenant_id', ...)` di `Route::bind('grant')`.
     */
    public function test_m61a_another_tenants_grant_uuid_in_uppercase_is_404_like_a_random_uuid(): void
    {
        $grant = $this->syGrant();
        $upper = strtoupper($grant->id);
        $this->assertNotSame($grant->id, $upper);
        $random = '00000000-0000-4000-8000-000000000000';

        foreach ([$this->jp, $this->ag] as $tenant) {
            $this->selectTenant($tenant);

            $this->get(route('grants.show', $random))->assertNotFound();
            $this->get(route('grants.show', $upper))->assertNotFound();
            $this->get(route('grants.show', $grant->id))->assertNotFound();
            $this->get(route('grants.print', $upper))->assertNotFound();
        }

        $this->selectTenant($this->sy);
        $this->get(route('grants.show', $upper))->assertOk();
        $this->get(route('grants.print', $upper))->assertOk();
    }

    /**
     * (b) `{incoming}` hanya terikat ke Buku Hibah yang MENUJU tenant aktif. Tenant ketiga (AG) dan tenant
     * asal (SY) dengan nomor huruf kecil milik baris SY -> JP mendapat 404 (sama dengan nomor asing); tidak
     * ada draft yang lahir. KONTROL: JP (tujuan) dengan nomor huruf kecil yang sama TIDAK 404 -- binding
     * menemukan barisnya meski huruf berbeda (alihan, bukan 404). Hasil aksinya (draft terbuka atau tidak) TIDAK
     * ditegaskan: yang dibuktikan hanya bahwa pengikat menemukan baris tujuan.
     */
    public function test_m61b_a_lowercase_transfer_number_of_another_tenants_incoming_grant_is_404(): void
    {
        config(['inventory.gift_valuation_policy' => 'original_cost']);
        $grant = $this->syGrant([
            'status' => InterTenantTransferStatus::DitutupDiAsal,
            'ba_status' => GrantBaStatus::Final,
            'ba_number' => 'BA/001/2026',
            'document_path' => 'grant-documents/ba.pdf',
        ]);
        $lower = strtolower($grant->transfer_number);
        $this->assertNotSame($grant->transfer_number, $lower);

        foreach ([$this->ag, $this->sy] as $tenant) {
            $this->selectTenant($tenant);

            $this->post(route('grants.incoming.receive', 'XX-BP-2026-9999'))->assertNotFound();
            $this->post(route('grants.incoming.receive', $lower))->assertNotFound();
            $this->post(route('grants.incoming.receive', $grant->transfer_number))->assertNotFound();
        }

        $this->assertNull($grant->fresh()->to_draft_id, 'Penolakan 404 tidak boleh membuka draft.');

        $this->selectTenant($this->jp);
        $control = $this->post(route('grants.incoming.receive', $lower));
        $this->assertNotSame(404, $control->getStatusCode(), 'Kontrol: baris tujuan dengan huruf berbeda tetap ditemukan.');
        $control->assertRedirect();
    }

    /**
     * (c) `{loan}` milik ASET LAIN (tenant sama) dengan UUID huruf besar: 404 lewat `scopeBindings()`, sama
     * dengan UUID acak; peminjamannya tidak tersentuh. KONTROL: peminjaman milik aset di URL, UUID huruf
     * besar, tetap ditemukan (bukan 404) dan pengembaliannya berjalan.
     */
    public function test_m61c_a_loan_of_another_asset_with_an_uppercase_uuid_is_404_under_scoped_bindings(): void
    {
        $assetA = $this->makeAsset();
        $assetB = $this->makeAsset();
        $loanA = AssetLoan::factory()->create(['asset_id' => $assetA->id]);
        $loanB = AssetLoan::factory()->create(['asset_id' => $assetB->id]);
        DB::table('assets')->whereIn('id', [$assetA->id, $assetB->id])->update(['is_on_loan' => true]);

        $this->selectTenant($this->sy);
        $payload = [
            'actual_return_date' => FiscalCalendar::today()->toDateString(),
            'returned_by_name' => 'Pak Budi',
            'return_condition_note' => 'Baik',
        ];

        $this->post(route('assets.loans.return.store', [$assetA->id, '00000000-0000-4000-8000-000000000000']), $payload)->assertNotFound();
        $this->post(route('assets.loans.return.store', [$assetA->id, strtoupper($loanB->id)]), $payload)->assertNotFound();
        $this->post(route('assets.loans.return.store', [$assetA->id, $loanB->id]), $payload)->assertNotFound();

        $this->assertNull(AssetLoan::query()->whereKey($loanB->id)->value('actual_return_date'));
        $this->assertNull(AssetLoan::query()->whereKey($loanA->id)->value('actual_return_date'));

        $control = $this->post(route('assets.loans.return.store', [$assetA->id, strtoupper($loanA->id)]), $payload);
        $this->assertNotSame(404, $control->getStatusCode(), 'Kontrol: peminjaman milik aset di URL tetap ditemukan.');
        $this->assertNotNull(AssetLoan::query()->whereKey($loanA->id)->value('actual_return_date'));
        $this->assertNull(AssetLoan::query()->whereKey($loanB->id)->value('actual_return_date'));
    }
}
