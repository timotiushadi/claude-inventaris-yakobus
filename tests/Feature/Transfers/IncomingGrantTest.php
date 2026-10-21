<?php

namespace Tests\Feature\Transfers;

use App\Enums\AcquisitionSource;
use App\Enums\InterTenantTransferStatus as S;
use App\Enums\TaxGroup;
use App\Exceptions\AssetDraftException;
use App\Exceptions\GiftValuationException;
use App\Exceptions\InterTenantGrantException as Ex;
use App\Exceptions\InterTenantTransferException;
use App\Http\Controllers\Assets\AssetDraftController;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\Division;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetFinalizer;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use App\Support\Transfers\InterTenantGrantReceiver;
use App\Support\Transfers\InterTenantTransferLedger;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use RuntimeException;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Terima Hibah antar tenant di SISI TUJUAN (checkpoint 5.6b, tahap B3): F13, tombol Terima yang membuka draft
 * (idempoten), pembuangan draft, finalisasi menjadi aset BARU dengan nilai dari resolver kebijakan, Buku Selesai
 * dengan dua langkah, kunci Edit Aset, isolasi tiga tenant, dan daftar putih payload. Lewat HTTP bila
 * mungkin; penulis dipanggil langsung untuk jalur yang tidak punya rute.
 */
class IncomingGrantTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    private User $actor;

    private MasterCategory $parent;

    private MasterItem $item;

    private Location $room;

    private Division $division;

    private Location $syRoom;

    private Division $syDivision;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        Storage::fake(GrantDocumentFiles::DISK);
        Storage::fake('public');
        $this->actor = User::factory()->create(['name' => 'Pelaku Asal']);

        // Master data milik tenant TUJUAN (Jenis Barang, Ruangan, Divisi dipilih petugas tujuan sendiri).
        $this->parent = MasterCategory::factory()->create(['code' => '070', 'default_useful_life_years' => 5, 'default_tax_group' => TaxGroup::II, 'requires_photo' => false]);
        $sub = MasterCategory::factory()->sub($this->parent)->create(['name' => 'Kursi']);
        $this->item = MasterItem::factory()->create(['tenant_id' => $this->jp->id, 'master_category_id' => $sub->id, 'name' => 'Kursi Lipat Besi']);
        $this->room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->jp->id]))->create();
        $this->division = Division::factory()->create(['tenant_id' => $this->jp->id, 'name' => 'Liturgi']);

        // Pabrik Lokasi hanya punya 10 kode unik per test: ruangan dan divisi asal dipakai ulang.
        $this->syRoom = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->sy->id]))->create();
        $this->syDivision = Division::factory()->create(['tenant_id' => $this->sy->id]);

        $this->asTenant($this->sy);
    }

    private function asTenant(Tenant $tenant): void
    {
        app(TenantContext::class)->set($tenant, remember: false);
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->jp;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());
        $this->asTenant($tenant);
        $session = [TenantContext::SESSION_KEY => $tenant->id];
        $this->rememberActor($user, $session);

        return $this->actingAs($user)->withSession($session);
    }

    private function originAsset(): Asset
    {
        $this->asTenant($this->sy);

        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'location_id' => $this->syRoom->id,
            'division_id' => $this->syDivision->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
            'purchase_price' => '1000000.00',
            'other_costs' => '50000.00',
            'acquisition_value' => '1050000.00',
            'book_value_accounting' => '1050000.00',
            'book_value_tax' => '1050000.00',
            'acquired_day' => 15, 'acquired_month' => 3, 'acquired_year' => 2024,
            'useful_life_years' => 5,
            'tax_group' => TaxGroup::I,
        ]);
    }

    private function requestedGrant(?Asset $asset = null): InterTenantTransfer
    {
        $asset ??= $this->originAsset();
        $this->asTenant($this->sy);

        return app(InterTenantGrantor::class)->request($asset, $this->jp, $this->actor);
    }

    /** Hibah yang sudah Ditutup di Asal (BA final), siap diterima tenant tujuan. */
    private function closedGrant(?Asset $asset = null): InterTenantTransfer
    {
        $grant = $this->requestedGrant($asset);

        return app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/001/2026', UploadedFile::fake()->create('ba.pdf', 50, 'application/pdf'), $this->actor);
    }

    private function receiver(): InterTenantGrantReceiver
    {
        return app(InterTenantGrantReceiver::class);
    }

    private function jpUser(string $roleCode = 'inventaris'): User
    {
        return $this->userWithRole($this->jp, Role::query()->where('code', $roleCode)->firstOrFail());
    }

    /** Buka draft penerima sebagai tenant tujuan lewat penulis resmi. */
    private function openDraft(InterTenantTransfer $grant, ?User $by = null): AssetDraft
    {
        $this->asTenant($this->jp);

        return $this->receiver()->openDraft($grant, $by ?? $this->jpUser());
    }

    /** Isian wizard petugas tujuan LENGKAP, ditambah isian nilai/sumber yang harus diabaikan. */
    private function fillDraft(AssetDraft $draft, array $overrides = []): void
    {
        $this->actingAsRole('inventaris')->post(route('assets.drafts.update', $draft), [
            'master_item_id' => $this->item->id,
            'location_id' => $this->room->id,
            'division_id' => $this->division->id,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'brand' => 'Chitose',
            // Isian di bawah ini diabaikan untuk draft hibah.
            'acquisition_source' => AcquisitionSource::Pembelian->value,
            'purchase_price' => '999', 'other_costs' => '9', 'acquired_day' => '1', 'acquired_month' => '1', 'acquired_year' => '2001',
            'useful_life_years' => '20', 'tax_group' => 'IV', 'invoice_number' => 'NOTA-X', 'quantity' => '3',
            ...$overrides,
        ])->assertSessionHasNoErrors();
    }

    private function finalize(AssetDraft $draft): Asset
    {
        $this->asTenant($this->jp);

        return app(AssetFinalizer::class)->finalize($draft->fresh(), $this->jpUser()->id);
    }

    private function policy(string $value): void
    {
        config(['inventory.gift_valuation_policy' => $value]);
    }

    private function fresh(InterTenantTransfer $grant): InterTenantTransfer
    {
        $this->asTenant($this->jp);

        return InterTenantTransfer::query()->findOrFail($grant->id);
    }

    private function reasonOf(callable $call): ?string
    {
        try {
            $call();
        } catch (Ex $e) {
            return $e->reason;
        }

        return null;
    }

    // ---- F13: daftar hibah masuk ----

    public function test_the_incoming_list_holds_only_closed_grants_toward_the_active_tenant(): void
    {
        $closed = $this->closedGrant();
        $this->requestedGrant();                              // masih Diajukan: belum dapat diterima
        $received = $this->closedGrant();
        $this->openDraft($received);
        $this->fillDraft(AssetDraft::query()->firstOrFail());
        $this->finalize(AssetDraft::query()->firstOrFail());  // Selesai: tidak lagi menunggu

        $this->asTenant($this->jp);
        $numbers = $this->receiver()->listIncoming()->pluck('transfer_number')->all();

        $this->assertSame([$closed->transfer_number], $numbers);

        // Asal dan tenant ketiga tidak melihat apa pun sebagai hibah MASUK.
        $this->asTenant($this->sy);
        $this->assertCount(0, $this->receiver()->listIncoming());
        $this->asTenant($this->ag);
        $this->assertCount(0, $this->receiver()->listIncoming());
    }

    public function test_the_f13_payload_is_an_exact_whitelist_without_bait(): void
    {
        $grant = $this->closedGrant();
        DB::table('inter_tenant_transfers')->where('id', $grant->id)->update(['note' => 'CATATAN-RAHASIA']);

        $response = $this->actingAsRole('inventaris')->get(route('grants.incoming.index'))->assertOk();
        $row = $response->viewData('page')['props']['incoming'][0];

        $this->assertSame(
            collect(['transfer_number', 'asset_number', 'item_description', 'counterparty_code', 'status', 'closed_on', 'held', 'receive_href', 'draft_href'])->sort()->values()->all(),
            collect(array_keys($row))->sort()->values()->all(),
        );
        $this->assertSame('SY', $row['counterparty_code']);
        $this->assertSame('ditutup_di_asal', $row['status']);
        $this->assertSame(now()->setTimezone('Asia/Jakarta')->toDateString(), $row['closed_on']);
        $this->assertFalse($row['held']);
        $this->assertSame(route('grants.incoming.receive', $grant->transfer_number, absolute: false), $row['receive_href']);
        $this->assertNull($row['draft_href']);

        $json = (string) json_encode($response->viewData('page')['props']['incoming']);
        foreach ([$grant->id, $grant->from_asset_id, 'BA\/001', 'BA/001', 'CATATAN-RAHASIA', 'Pelaku Asal', $grant->from_room_text] as $bait) {
            $this->assertStringNotContainsString($bait, $json, $bait);
        }
        foreach (['"id"', 'document_path', 'ba_number', 'cancel_reason', 'from_room_text', 'actor', 'note', 'purchase_price'] as $key) {
            $this->assertStringNotContainsString($key, $json, $key);
        }
    }

    public function test_the_f13_route_is_not_swallowed_by_the_origin_grant_parameter(): void
    {
        $this->actingAsRole('inventaris')->get('/grants/incoming')->assertOk()->assertInertia(fn (Assert $page) => $page->component('grants/incoming')->has('incoming'));
    }

    public function test_the_f13_list_is_empty_for_the_origin_and_for_a_third_tenant_and_forbidden_without_the_capability(): void
    {
        $this->closedGrant();

        $this->actingAsRole('inventaris', $this->sy)->get(route('grants.incoming.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('incoming', []));
        $this->actingAsRole('inventaris', $this->ag)->get(route('grants.incoming.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('incoming', []));
        $this->actingAsRole('bendahara')->get(route('grants.incoming.index'))->assertForbidden();
    }

    public function test_the_f13_row_shows_the_draft_link_and_the_held_mark_once_a_draft_is_open(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);

        $row = $this->actingAsRole('inventaris')->get(route('grants.incoming.index'))->viewData('page')['props']['incoming'][0];

        $this->assertTrue($row['held']);
        $this->assertSame(route('assets.drafts.edit', $draft, absolute: false), $row['draft_href']);
    }

    // ---- tombol Terima (HTTP) ----

    public function test_receive_opens_a_draft_and_redirects_to_the_wizard(): void
    {
        $grant = $this->closedGrant();

        $response = $this->actingAsRole('inventaris')->post(route('grants.incoming.receive', $grant->transfer_number));

        $draft = AssetDraft::query()->sole();
        $response->assertRedirect(route('assets.drafts.edit', $draft));
        $this->assertSame($grant->id, $draft->grant_transfer_id);
        $this->assertSame($draft->id, $this->fresh($grant)->to_draft_id);
        $this->assertNull($draft->master_item_id);
        $this->assertSame([
            'acquisition_source' => 'hibah_antar_tenant',
            'origin_asset_number' => $grant->from_asset_number,
            'origin_item_description' => $grant->item_description,
        ], $draft->payload);
        $this->assertArrayNotHasKey('location_id', $draft->payload);
        $this->assertArrayNotHasKey('division_id', $draft->payload);
    }

    public function test_receive_is_idempotent_and_returns_the_same_draft(): void
    {
        $grant = $this->closedGrant();

        $first = $this->actingAsRole('inventaris')->post(route('grants.incoming.receive', $grant->transfer_number));
        $second = $this->actingAsRole('admin')->post(route('grants.incoming.receive', $grant->transfer_number));

        $this->assertSame(1, AssetDraft::query()->count());
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
    }

    public function test_a_discarded_draft_clears_to_draft_id_and_a_new_receive_opens_a_new_draft(): void
    {
        $grant = $this->closedGrant();
        $first = $this->openDraft($grant);
        $this->assertTrue($this->fresh($grant)->to_draft_id === $first->id);

        $this->actingAsRole('inventaris')->delete(route('assets.drafts.destroy', $first))->assertRedirect(route('assets.drafts.index'));

        $this->assertNull($this->fresh($grant)->to_draft_id);
        $this->assertSame(0, AssetDraft::query()->count());
        // Tidak lagi Tertahan: tanpa draft terbuka baris hanya "menunggu diterima".
        $this->assertFalse(InterTenantTransfer::query()->held()->exists());

        $second = $this->openDraft($grant);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($second->id, $this->fresh($grant)->to_draft_id);
    }

    public function test_an_overwritten_stale_pointer_is_repaired_when_receive_is_pressed_again(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        DB::table('inter_tenant_transfers')->where('id', $grant->id)->update(['to_draft_id' => (string) fake()->uuid()]);

        $again = $this->openDraft($grant);

        $this->assertSame($draft->id, $again->id);
        $this->assertSame($draft->id, $this->fresh($grant)->to_draft_id);
    }

    public function test_receive_is_not_available_to_the_origin_a_third_tenant_unknown_numbers_or_loans(): void
    {
        $grant = $this->closedGrant();

        $this->actingAsRole('admin', $this->sy)->post(route('grants.incoming.receive', $grant->transfer_number))->assertNotFound();
        $this->actingAsRole('admin', $this->ag)->post(route('grants.incoming.receive', $grant->transfer_number))->assertNotFound();
        $this->actingAsRole('admin')->post(route('grants.incoming.receive', 'SY-BP-2026-9999'))->assertNotFound();
        $this->assertSame(0, AssetDraft::query()->count());
    }

    public function test_receive_is_forbidden_without_both_capabilities_and_before_the_final_ba(): void
    {
        $closed = $this->closedGrant();
        $requested = $this->requestedGrant();

        $this->actingAsRole('bendahara')->post(route('grants.incoming.receive', $closed->transfer_number))->assertForbidden();
        $this->actingAsRole('romo')->post(route('grants.incoming.receive', $closed->transfer_number))->assertForbidden();
        // Masih Diajukan: BA belum final, belum ada yang dapat diterima.
        $this->actingAsRole('admin')->post(route('grants.incoming.receive', $requested->transfer_number))->assertForbidden();
        $this->assertSame(0, AssetDraft::query()->count());
    }

    public function test_the_policy_requires_both_asset_manage_and_bulk_draft(): void
    {
        $grant = $this->closedGrant();
        $this->asTenant($this->jp);
        $buku = InterTenantTransfer::query()->findOrFail($grant->id);

        $onlyManage = $this->userWithRole($this->jp, $this->roleWith('manage_only', ['asset.manage']));
        $onlyDraft = $this->userWithRole($this->jp, $this->roleWith('draft_only', ['asset.bulk-draft']));
        $both = $this->userWithRole($this->jp, $this->roleWith('both', ['asset.manage', 'asset.bulk-draft']));

        $this->assertFalse($onlyManage->can('receiveGrant', $buku));
        $this->assertFalse($onlyDraft->can('receiveGrant', $buku));
        $this->assertTrue($both->can('receiveGrant', $buku));

        // Sisi asal tidak pernah berwenang menerima hibahnya sendiri.
        $this->asTenant($this->sy);
        $originView = InterTenantTransfer::query()->findOrFail($grant->id);
        $originAdmin = $this->userWithRole($this->sy, $this->roleWith('both_sy', ['asset.manage', 'asset.bulk-draft']));
        $this->assertFalse($originAdmin->can('receiveGrant', $originView));
    }

    public function test_an_inactive_receiving_tenant_cannot_open_a_draft(): void
    {
        $grant = $this->closedGrant();
        $this->jp->update(['is_active' => false]);
        $this->asTenant($this->jp);

        $this->assertSame(Ex::REASON_RECEIVER_TENANT_INACTIVE, $this->reasonOf(fn () => $this->receiver()->openDraft($grant, $this->jpUser())));
        $this->assertSame(0, AssetDraft::query()->count());
        $this->assertNull($this->fresh($grant)->to_draft_id);
    }

    public function test_open_draft_rejects_a_grant_that_is_not_waiting_for_receipt(): void
    {
        $requested = $this->requestedGrant();
        $this->asTenant($this->jp);

        $this->assertSame(Ex::REASON_NOT_AWAITING_RECEIPT, $this->reasonOf(fn () => $this->receiver()->openDraft($requested, $this->jpUser())));
    }

    public function test_an_unknown_policy_fails_before_the_staff_fills_the_wizard(): void
    {
        $grant = $this->closedGrant();
        $this->policy('nonsense');
        $this->asTenant($this->jp);

        $this->expectException(GiftValuationException::class);
        $this->receiver()->openDraft($grant, $this->jpUser());
    }

    // ---- penyimpanan draft hibah ----

    public function test_saving_a_grant_draft_drops_the_value_fields_and_keeps_the_markers(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);

        $this->fillDraft($draft);

        $payload = $draft->fresh()->payload;
        $this->assertSame($grant->from_asset_number, $payload['origin_asset_number']);
        $this->assertSame(AcquisitionSource::HibahAntarTenant->value, $payload['acquisition_source']);
        foreach (['purchase_price', 'other_costs', 'acquired_day', 'acquired_month', 'acquired_year', 'useful_life_years', 'tax_group', 'invoice_number', 'quantity', 'mitra_id', 'donor_id'] as $ignored) {
            $this->assertArrayNotHasKey($ignored, $payload, $ignored);
        }
        $this->assertSame($this->item->id, $payload['master_item_id']);
        $this->assertSame($draft->id, $this->fresh($grant)->to_draft_id);
    }

    // ---- finalisasi: opsi A ----

    public function test_finalizing_a_grant_draft_creates_a_new_asset_with_the_original_values_under_option_a(): void
    {
        $this->policy('original_cost');
        $origin = $this->originAsset();
        $grant = $this->closedGrant($origin);
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);

        $response = $this->actingAsRole('inventaris')->post(route('assets.drafts.finalize.store', $draft));

        $asset = Asset::query()->sole();
        $response->assertRedirect(route('assets.finalized', $asset));

        $this->assertSame($this->jp->id, $asset->tenant_id);
        $this->assertSame('JP-070-000001-2024', $asset->asset_number);          // nomor baru penomoran tenant tujuan, tahun perolehan asal
        $this->assertSame($origin->asset_number, $asset->origin_asset_number);
        $this->assertSame(AcquisitionSource::HibahAntarTenant, $asset->acquisition_source);
        $this->assertSame('BAIK', $asset->status->code);
        $this->assertSame($this->item->id, $asset->master_item_id);
        $this->assertSame($this->room->id, $asset->location_id);
        $this->assertSame($this->division->id, $asset->division_id);

        // Nilai dari potret (opsi A), BUKAN dari isian wizard (999 / 2001 / 20 / IV diabaikan).
        $this->assertSame('1000000.00', $asset->purchase_price);
        $this->assertSame('50000.00', $asset->other_costs);
        $this->assertSame('1050000.00', $asset->acquisition_value);
        $this->assertSame([15, 3, 2024], [$asset->acquired_day, $asset->acquired_month, $asset->acquired_year]);
        $this->assertSame(5, $asset->useful_life_years);
        $this->assertSame(TaxGroup::I, $asset->tax_group);
        $this->assertSame('1050000.00', $asset->book_value_accounting);
        $this->assertSame('1050000.00', $asset->book_value_tax);
        $this->assertNull($asset->invoice_number);
        $this->assertNull($asset->mitra_id);
        $this->assertNull($asset->donor_id);
        $this->assertNull($asset->purchase_date);
        // Kategori tujuan berumur 5 / pajak II: pajak I disalin berarti penyimpangan dari bawaan.
        $this->assertSame(Asset::SOURCE_DEFAULT_KATEGORI, $asset->useful_life_source);
        $this->assertSame(Asset::SOURCE_OVERRIDE_MANUAL, $asset->tax_group_source);
    }

    public function test_finalizing_closes_the_ledger_atomically_with_a_paired_step_and_removes_the_draft(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $user = $this->jpUser();

        $this->asTenant($this->jp);
        $asset = app(AssetFinalizer::class)->finalize($draft->fresh(), $user->id);

        $closed = $this->fresh($grant);
        $this->assertSame(S::Selesai, $closed->status);
        $this->assertSame($asset->id, $closed->to_asset_id);
        $this->assertSame($asset->asset_number, $closed->to_asset_number);
        $this->assertSame($this->room->room_number.' · '.$this->room->name, $closed->to_room_text);
        $this->assertNull($closed->to_draft_id);
        $this->assertSame(0, AssetDraft::query()->count());

        $steps = $closed->steps->map(fn ($step) => [$step->step->value, $step->actor_id])->all();
        $this->assertSame([['diajukan', $this->actor->id], ['ditutup_di_asal', $this->actor->id], ['terbit_di_tujuan', $user->id], ['selesai', $user->id]], $steps);
        $this->assertFalse(InterTenantTransfer::query()->held()->exists());
        $this->assertFalse(InterTenantTransfer::query()->inGrantProcess()->exists());
    }

    public function test_the_origin_asset_stays_in_the_origin_tenant_untouched(): void
    {
        $origin = $this->originAsset();
        $grant = $this->closedGrant($origin);
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $asset = $this->finalize($draft);

        $this->asTenant($this->sy);
        $archived = Asset::query()->findOrFail($origin->id);
        $this->assertSame($this->sy->id, $archived->tenant_id);
        $this->assertSame('DIHIBAHKAN', $archived->status->code);
        $this->assertNull($archived->origin_asset_number);

        // Isolasi dua arah: tujuan tidak melihat aset asal dan asal tidak melihat aset baru tujuan.
        $this->assertNull(Asset::query()->find($asset->id));
        $this->asTenant($this->jp);
        $this->assertNull(Asset::query()->find($origin->id));
        $this->assertNull(InterTenantTransfer::query()->findOrFail($grant->id)->fromAsset);
        $this->assertSame($asset->id, InterTenantTransfer::query()->findOrFail($grant->id)->toAsset?->id);
        $this->asTenant($this->sy);
        $this->assertNull(InterTenantTransfer::query()->findOrFail($grant->id)->toAsset);
    }

    public function test_the_asset_number_continues_the_destination_counter(): void
    {
        $first = $this->closedGrant();
        $second = $this->closedGrant();
        $draftOne = $this->openDraft($first);
        $this->fillDraft($draftOne);
        $one = $this->finalize($draftOne);
        $draftTwo = $this->openDraft($second);
        $this->fillDraft($draftTwo);
        $two = $this->finalize($draftTwo);

        $this->assertSame('JP-070-000001-2024', $one->asset_number);
        $this->assertSame('JP-070-000002-2024', $two->asset_number);
    }

    // ---- finalisasi: opsi B ----

    public function test_option_b_uses_the_book_value_the_finalization_date_and_the_remaining_life(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 13)->setTime(10, 0));
        $this->policy('book_value');
        $origin = $this->originAsset();   // diperoleh 15 Mar 2024, umur 5 tahun -> habis 15 Mar 2029
        $grant = $this->closedGrant($origin);
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);

        $asset = $this->finalize($draft);

        $this->assertSame('1050000.00', $asset->purchase_price);       // = nilai buku akuntansi
        $this->assertSame('1050000.00', $asset->acquisition_value);
        $this->assertNull($asset->other_costs);
        $this->assertSame([13, 10, 2026], [$asset->acquired_day, $asset->acquired_month, $asset->acquired_year]);
        $this->assertSame(3, $asset->useful_life_years);               // 2 tahun 5 bulan -> dibulatkan ke atas
        $this->assertSame(TaxGroup::I, $asset->tax_group);
        $this->assertSame('1050000.00', $asset->book_value_accounting);
        $this->assertStringEndsWith('-2026', $asset->asset_number);   // nomor memuat tahun terima pada opsi B
    }

    // ---- finalisasi: penolakan dan atomisitas ----

    public function test_an_incomplete_wizard_is_refused_and_changes_nothing(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        // Tanpa Jenis Barang, Ruangan, dan Divisi (petugas tujuan wajib memilih sendiri).
        $this->actingAsRole('inventaris')->post(route('assets.drafts.update', $draft), ['brand' => 'X'])->assertSessionHasNoErrors();

        $this->asTenant($this->jp);

        try {
            app(AssetFinalizer::class)->finalize($draft->fresh(), $this->jpUser()->id);
            $this->fail('Finalisasi tanpa Jenis Barang/Ruangan/Divisi seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['master_item_id', 'location_id', 'division_id', 'unit_type'], array_keys($e->errors()));
        }

        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(S::DitutupDiAsal, $this->fresh($grant)->status);
        $this->assertSame(1, AssetDraft::query()->count());
    }

    public function test_a_wizard_that_echoes_the_ignored_fields_back_is_not_refused_and_nothing_of_them_is_stored(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);

        // Isian yang "diabaikan" dengan bentuk SALAH (harga bukan angka, bulan 99, sumber penanda hibah): tetap tersimpan.
        $this->actingAsRole('inventaris')->post(route('assets.drafts.update', $draft), [
            'master_item_id' => $this->item->id,
            'location_id' => $this->room->id,
            'division_id' => $this->division->id,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'acquisition_source' => AcquisitionSource::HibahAntarTenant->value,
            'purchase_price' => 'bukan-angka', 'other_costs' => '-5', 'acquired_day' => '99', 'acquired_month' => '99', 'acquired_year' => '1',
            'useful_life_years' => '500', 'tax_group' => 'ZZ', 'purchase_date' => 'kemarin', 'quantity' => '9999', 'mitra_id' => str_repeat('x', 80),
        ])->assertSessionHasNoErrors();

        $payload = $draft->fresh()->payload;
        $this->assertSame(AcquisitionSource::HibahAntarTenant->value, $payload['acquisition_source']);
        $this->assertSame($grant->from_asset_number, $payload['origin_asset_number']);
        $this->assertSame($this->item->id, $payload['master_item_id']);
        foreach (['purchase_price', 'other_costs', 'acquired_day', 'acquired_month', 'acquired_year', 'useful_life_years', 'tax_group', 'purchase_date', 'quantity', 'mitra_id'] as $ignored) {
            $this->assertArrayNotHasKey($ignored, $payload, $ignored);
        }
    }

    public function test_a_normal_draft_still_validates_its_value_fields(): void
    {
        $this->actingAsRole('inventaris')->post(route('assets.drafts.store'), ['purchase_price' => 'bukan-angka'])->assertSessionHasErrors('purchase_price');
    }

    public function test_a_missing_value_snapshot_refuses_the_finalization_and_changes_nothing(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        DB::table('inter_tenant_grant_valuations')->where('inter_tenant_transfer_id', $grant->id)->delete();
        $counterBefore = (int) DB::table('asset_number_counters')->sum('last_number');

        $this->asTenant($this->jp);

        try {
            app(AssetFinalizer::class)->finalize($draft->fresh(), $this->jpUser()->id);
            $this->fail('Finalisasi tanpa potret nilai seharusnya ditolak.');
        } catch (GiftValuationException $e) {
            $this->assertStringContainsString('potret nilai', $e->getMessage());
        }

        $this->assertSame(0, Asset::query()->count());
        $this->assertSame($counterBefore, (int) DB::table('asset_number_counters')->sum('last_number'));
        $closed = $this->fresh($grant);
        $this->assertSame(S::DitutupDiAsal, $closed->status);
        $this->assertSame($draft->id, $closed->to_draft_id);
        $this->assertSame(1, AssetDraft::query()->count());
        $this->assertSame(0, DB::table('inter_tenant_transfer_steps')->where('step', 'terbit_di_tujuan')->count());
    }

    public function test_opening_a_draft_fails_before_the_wizard_when_the_value_snapshot_is_missing(): void
    {
        $grant = $this->closedGrant();
        DB::table('inter_tenant_grant_valuations')->where('inter_tenant_transfer_id', $grant->id)->delete();
        $this->asTenant($this->jp);

        try {
            $this->receiver()->openDraft($grant, $this->jpUser());
            $this->fail('Buka draft tanpa potret nilai seharusnya ditolak.');
        } catch (GiftValuationException) {
            // diharapkan
        }

        $this->assertSame(0, AssetDraft::query()->count());
        $this->assertNull($this->fresh($grant)->to_draft_id);
    }

    public function test_the_receive_button_answers_a_clear_toast_instead_of_a_500_when_the_value_cannot_be_computed(): void
    {
        $grant = $this->closedGrant();
        DB::table('inter_tenant_grant_valuations')->where('inter_tenant_transfer_id', $grant->id)->delete();

        $this->withoutExceptionHandling();
        $response = $this->actingAsRole('inventaris')->from(route('grants.incoming.index'))->post(route('grants.incoming.receive', $grant->transfer_number));

        $response->assertRedirect(route('grants.incoming.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.valuation_unavailable'));
        $this->assertSame(0, AssetDraft::query()->count());
    }

    public function test_a_unique_violation_on_the_draft_marker_maps_to_the_existing_draft(): void
    {
        $grant = $this->closedGrant();
        $this->asTenant($this->jp);
        $rawId = (string) fake()->uuid();

        // Simulasi pesaing: baris draft untuk hibah yang sama muncul tepat sebelum INSERT (UNIQUE `asset_drafts_grant_transfer_unique`).
        AssetDraft::creating(function () use ($grant, $rawId): void {
            DB::table('asset_drafts')->insert([
                'id' => $rawId, 'tenant_id' => $this->jp->id, 'grant_transfer_id' => $grant->id, 'payload' => '{}',
                'created_by' => $this->jpUser()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $draft = $this->receiver()->openDraft($grant, $this->jpUser());

        $this->assertSame($rawId, $draft->id);
        $this->assertSame(1, AssetDraft::query()->count());
        $this->assertSame($rawId, $this->fresh($grant)->to_draft_id);
    }

    public function test_a_grant_draft_cannot_be_deleted_through_the_model_but_only_through_the_receiver(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);

        try {
            $draft->delete();
            $this->fail('Hapus langsung draft hibah seharusnya ditolak.');
        } catch (LogicException) {
            // diharapkan
        }

        $this->assertSame(1, AssetDraft::query()->count());
        $this->assertSame($draft->id, $this->fresh($grant)->to_draft_id);

        $this->receiver()->discardDraft($draft);

        $this->assertSame(0, AssetDraft::query()->count());
        $this->assertNull($this->fresh($grant)->to_draft_id);
    }

    public function test_discard_draft_reports_true_only_when_it_really_deleted_the_draft(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $stale = $draft->fresh();

        $this->assertTrue($this->receiver()->discardDraft($draft));
        // Draft yang sudah tidak ada (dibuang/difinalkan lebih dulu): false, tanpa galat.
        $this->assertFalse($this->receiver()->discardDraft($stale));
    }

    public function test_discarding_a_draft_that_was_just_finalized_keeps_the_asset_photos_and_answers_info(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $disk = Storage::disk('public');
        $disk->put("asset-drafts/{$draft->id}/p.jpg", 'x');
        $payload = $draft->fresh()->payload;
        $payload['photos'] = [['path' => "asset-drafts/{$draft->id}/p.jpg", 'is_primary' => true]];
        $draft->forceFill(['payload' => $payload])->save();
        $stale = $draft->fresh();

        $asset = $this->finalize($draft);
        $disk->assertExists("assets/{$asset->id}/p.jpg");

        // Balapan: tombol Buang ditekan dengan model yang sudah basi (draft difinalkan di antara pengikatan rute dan kunci).
        $this->actingAsRole('inventaris');
        $response = app(AssetDraftController::class)->destroy($stale);

        $this->assertSame(route('assets.drafts.index'), $response->getTargetUrl());
        $disk->assertExists("assets/{$asset->id}/p.jpg");
        $this->assertSame('info', session('inertia.flash_data.toast.type'));
        $this->assertSame(__('ui.asset_drafts.flash.already_gone'), session('inertia.flash_data.toast.message'));
    }

    public function test_the_finalize_route_answers_a_clear_toast_instead_of_a_500_when_the_value_snapshot_vanished(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        DB::table('inter_tenant_grant_valuations')->where('inter_tenant_transfer_id', $grant->id)->delete();

        $this->actingAsRole('inventaris')->post(route('assets.drafts.finalize.store', $draft))
            ->assertRedirect()
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.valuation_unavailable'));

        $this->assertSame(1, AssetDraft::query()->count());
        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(S::DitutupDiAsal, $this->fresh($grant)->status);
    }

    public function test_an_ordinary_draft_is_still_deletable_directly(): void
    {
        $this->asTenant($this->jp);
        $draft = AssetDraft::query()->create(['payload' => [], 'created_by' => $this->jpUser()->id]);

        $draft->delete();

        $this->assertSame(0, AssetDraft::query()->count());
    }

    public function test_a_bulk_grant_draft_is_refused(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $draft->refresh();
        $payload = $draft->payload;
        $payload['quantity'] = 3;
        $draft->forceFill(['payload' => $payload])->save();

        $this->asTenant($this->jp);
        $this->expectException(ValidationException::class);

        try {
            app(AssetFinalizer::class)->finalize($draft->fresh(), $this->jpUser()->id);
        } finally {
            $this->assertSame(0, Asset::query()->count());
        }
    }

    public function test_finalizing_the_same_draft_twice_creates_one_asset_and_the_second_is_a_conflict(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $stale = $draft->fresh();
        $this->finalize($draft);

        $this->asTenant($this->jp);
        $this->expectException(AssetDraftException::class);

        try {
            app(AssetFinalizer::class)->finalize($stale, $this->jpUser()->id);
        } finally {
            $this->assertSame(1, Asset::query()->count());
            $this->assertSame(2, DB::table('inter_tenant_transfer_steps')->whereIn('step', ['terbit_di_tujuan', 'selesai'])->count());
        }
    }

    public function test_a_failure_while_recording_the_receipt_rolls_everything_back(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $counterBefore = (int) DB::table('asset_number_counters')->sum('last_number');

        $this->app->bind(InterTenantTransferLedger::class, fn ($app) => new class($app->make(TenantContext::class)) extends InterTenantTransferLedger
        {
            public function recordGrantReceived(InterTenantTransfer $locked, Asset $newAsset, string $actorId): InterTenantTransfer
            {
                throw new RuntimeException('gagal di tengah');
            }
        });

        $this->asTenant($this->jp);

        try {
            app(AssetFinalizer::class)->finalize($draft->fresh(), $this->jpUser()->id);
            $this->fail('Seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertSame('gagal di tengah', $e->getMessage());
        }

        $this->assertSame(0, Asset::query()->count());                                          // aset baru batal
        $this->assertSame($counterBefore, (int) DB::table('asset_number_counters')->sum('last_number')); // nomor mundur
        $closed = $this->fresh($grant);
        $this->assertSame(S::DitutupDiAsal, $closed->status);                                   // Buku tidak berubah
        $this->assertNull($closed->to_asset_id);
        $this->assertSame($draft->id, $closed->to_draft_id);
        $this->assertSame(1, AssetDraft::query()->count());                                      // draft tetap
        $this->assertSame(0, DB::table('inter_tenant_transfer_steps')->where('step', 'terbit_di_tujuan')->count());
    }

    public function test_an_inactive_receiving_tenant_cannot_finalize_a_draft_that_was_already_open(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $this->jp->update(['is_active' => false]);

        $this->assertSame(Ex::REASON_RECEIVER_TENANT_INACTIVE, $this->reasonOf(fn () => $this->finalize($draft)));
        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(S::DitutupDiAsal, $this->fresh($grant)->status);
    }

    public function test_the_unique_indexes_are_the_last_defence_and_map_to_already_received(): void
    {
        $grant = $this->closedGrant();
        $other = $this->closedGrant();
        $this->asTenant($this->jp);
        $buku = InterTenantTransfer::query()->findOrFail($grant->id);
        $asset = Asset::factory()->create(['tenant_id' => $this->jp->id, 'location_id' => $this->room->id, 'division_id' => $this->division->id]);

        // UNIQUE to_asset_id: aset yang sudah menjadi hasil catatan lain.
        $this->writeResult($other, $asset);

        $this->assertSame(Ex::REASON_ALREADY_RECEIVED, $this->reasonOfTransaction(fn () => app(InterTenantTransferLedger::class)->recordGrantReceived($buku, $asset, $this->actor->id)));
        // Transaksi dibatalkan seluruhnya: langkah yang sempat ditulis ikut mundur.
        $this->assertSame(0, DB::table('inter_tenant_transfer_steps')->where('inter_tenant_transfer_id', $buku->id)->where('step', 'terbit_di_tujuan')->count());
        $this->assertSame(S::DitutupDiAsal, $this->fresh($grant)->status);

        // UNIQUE langkah (catatan, langkah): langkah terbit_di_tujuan yang sudah ada.
        $third = $this->closedGrant();
        $this->asTenant($this->jp);
        $thirdBuku = InterTenantTransfer::query()->findOrFail($third->id);
        DB::table('inter_tenant_transfer_steps')->insert([
            'id' => (string) fake()->uuid(), 'inter_tenant_transfer_id' => $third->id, 'from_tenant_id' => $this->sy->id, 'to_tenant_id' => $this->jp->id,
            'step' => 'terbit_di_tujuan', 'actor_id' => $this->actor->id, 'occurred_at' => now(), 'created_at' => now(),
        ]);
        $fresh = Asset::factory()->create(['tenant_id' => $this->jp->id, 'location_id' => $this->room->id, 'division_id' => $this->division->id]);

        $this->assertSame(Ex::REASON_ALREADY_RECEIVED, $this->reasonOfTransaction(fn () => app(InterTenantTransferLedger::class)->recordGrantReceived($thirdBuku, $fresh, $this->actor->id)));
    }

    private function reasonOfTransaction(callable $call): ?string
    {
        try {
            DB::transaction($call);
        } catch (Ex $e) {
            return $e->reason;
        }

        return null;
    }

    private function writeResult(InterTenantTransfer $grant, Asset $asset): void
    {
        $this->asTenant($this->jp);
        $buku = InterTenantTransfer::query()->findOrFail($grant->id);
        DB::transaction(fn () => app(InterTenantTransferLedger::class)->recordGrantReceived($buku, $asset, $this->actor->id));
    }

    // ---- penjaga model S2 ----

    public function test_the_model_refuses_a_result_asset_that_does_not_belong_to_the_destination(): void
    {
        $grant = $this->closedGrant();
        $originAsset = $this->originAsset();
        $this->asTenant($this->jp);
        $buku = InterTenantTransfer::query()->findOrFail($grant->id);

        $this->expectException(InterTenantTransferException::class);
        InterTenantTransfer::unlocking(['status', 'to_asset_id', 'to_asset_number'], function () use ($buku, $originAsset): void {
            $buku->forceFill(['status' => S::Selesai, 'to_asset_id' => $originAsset->id, 'to_asset_number' => 'SY-XXX'])->save();
        });
    }

    public function test_the_ledger_refuses_a_result_asset_of_another_tenant(): void
    {
        $grant = $this->closedGrant();
        $foreign = $this->originAsset();
        $this->asTenant($this->jp);
        $buku = InterTenantTransfer::query()->findOrFail($grant->id);

        $this->expectException(InterTenantTransferException::class);
        DB::transaction(fn () => app(InterTenantTransferLedger::class)->recordGrantReceived($buku, $foreign, $this->actor->id));
    }

    public function test_the_origin_cannot_write_the_destination_columns(): void
    {
        $grant = $this->closedGrant();
        $this->asTenant($this->sy);
        $buku = InterTenantTransfer::query()->findOrFail($grant->id);

        $this->expectException(InterTenantTransferException::class);
        InterTenantTransfer::unlocking(['to_draft_id'], function () use ($buku): void {
            $buku->forceFill(['to_draft_id' => (string) fake()->uuid()])->save();
        });
    }

    // ---- F11 sesudah diterima ----

    public function test_the_destination_ledger_row_links_to_its_own_new_asset_after_receipt(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);
        $asset = $this->finalize($draft);

        $row = $this->actingAsRole('admin')->getScreen(route('transfer-ledger.index'))->assertOk()->viewData('page')['props']['transfers']['data'][0];

        $this->assertSame('selesai', $row['status']);
        $this->assertNull($row['receive_href']);
        $this->assertSame($asset->asset_number, $row['to_asset_number']);
        $this->assertSame(route('assets.show', $asset, absolute: false), $row['to_asset_href']);
        $json = (string) json_encode($row);
        $this->assertStringNotContainsString($grant->from_asset_id, $json);

        // Asal melihat nomor aset baru sebagai teks tanpa tautan ke aset tujuan.
        $originRow = $this->actingAsRole('admin', $this->sy)->getScreen(route('transfer-ledger.index'))->viewData('page')['props']['transfers']['data'][0];
        $this->assertSame($asset->asset_number, $originRow['to_asset_number']);
        $this->assertStringNotContainsString($asset->id, (string) json_encode($originRow));
    }

    public function test_the_destination_ledger_row_carries_the_receive_link_only_while_waiting_and_for_the_capable(): void
    {
        $grant = $this->closedGrant();

        $admin = $this->actingAsRole('admin')->getScreen(route('transfer-ledger.index'))->viewData('page')['props']['transfers']['data'][0];
        $this->assertSame(route('grants.incoming.receive', $grant->transfer_number, absolute: false), $admin['receive_href']);

        $viewer = $this->actingAsRole('romo')->getScreen(route('transfer-ledger.index'))->viewData('page')['props']['transfers']['data'][0];
        $this->assertNull($viewer['receive_href']);
    }

    // ---- Edit Aset terkunci ----

    /**
     * @return array<string, mixed>
     */
    private function editPayload(Asset $asset, array $overrides = []): array
    {
        $asset = Asset::query()->findOrFail($asset->id);

        return [
            'updated_at' => $asset->updated_at->toIso8601String(),
            'master_item_id' => $asset->master_item_id,
            'name_note' => $asset->name_note,
            'brand' => $asset->brand,
            'model_type' => $asset->model_type,
            'serial_number' => $asset->serial_number,
            'acquired_day' => $asset->acquired_day,
            'acquired_month' => $asset->acquired_month,
            'acquired_year' => $asset->acquired_year,
            'division_id' => $asset->division_id,
            'unit_type' => $asset->unit_type,
            'acquisition_source' => $asset->acquisition_source->value,
            'invoice_number' => $asset->invoice_number,
            'purchase_date' => $asset->purchase_date?->toDateString(),
            'mitra_id' => $asset->mitra_id,
            'donor_id' => $asset->donor_id,
            ...$overrides,
        ];
    }

    private function receivedAsset(): Asset
    {
        $draft = $this->openDraft($this->closedGrant());
        $this->fillDraft($draft);

        return $this->finalize($draft);
    }

    public function test_edit_locks_the_source_and_the_acquisition_date_of_a_grant_asset(): void
    {
        $asset = $this->receivedAsset();

        $this->actingAsRole('admin')->post(route('assets.update', $asset->id), $this->editPayload($asset, ['acquisition_source' => 'pembelian']), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('acquisition_source');
        $this->actingAsRole('admin')->post(route('assets.update', $asset->id), $this->editPayload($asset, ['acquired_year' => 2023]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('acquired_year');
        $this->actingAsRole('admin')->post(route('assets.update', $asset->id), $this->editPayload($asset, ['acquired_day' => 1, 'acquired_month' => 2]), ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->asTenant($this->jp);
        $after = Asset::query()->findOrFail($asset->id);
        $this->assertSame(AcquisitionSource::HibahAntarTenant, $after->acquisition_source);
        $this->assertSame([15, 3, 2024], [$after->acquired_day, $after->acquired_month, $after->acquired_year]);
    }

    public function test_edit_still_lets_the_staff_change_unlocked_fields_of_a_grant_asset(): void
    {
        $asset = $this->receivedAsset();

        $this->actingAsRole('admin')->post(route('assets.update', $asset->id), $this->editPayload($asset, ['brand' => 'Merek Baru']), ['Accept' => 'application/json'])
            ->assertRedirect();

        $this->asTenant($this->jp);
        $after = Asset::query()->findOrFail($asset->id);
        $this->assertSame('Merek Baru', $after->brand);
        $this->assertSame(AcquisitionSource::HibahAntarTenant, $after->acquisition_source);
        $this->assertSame($asset->origin_asset_number, $after->origin_asset_number);
    }

    // ---- props layar (B4) ----

    public function test_the_wizard_props_carry_a_whitelisted_grant_summary_with_the_value_preview(): void
    {
        $this->policy('original_cost');
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);

        $props = $this->actingAsRole('inventaris')->get(route('assets.drafts.edit', $draft))->assertOk()->viewData('page')['props'];
        $summary = $props['draft']['grant'];

        $this->assertSame(
            ['transfer_number', 'origin_asset_number', 'origin_item_description', 'origin_tenant_code', 'valuation', 'valuation_error'],
            array_keys($summary),
        );
        $this->assertSame('SY', $summary['origin_tenant_code']);
        $this->assertSame($grant->from_asset_number, $summary['origin_asset_number']);
        $this->assertFalse($summary['valuation_error']);
        $this->assertSame('original_cost', $summary['valuation']['policy']);
        $this->assertSame('1050000.00', $summary['valuation']['acquisition_value']);
        $this->assertSame('2024-03-15', $summary['valuation']['acquired_date']);
        $this->assertSame(5, $summary['valuation']['useful_life_years']);

        $json = (string) json_encode($summary);
        foreach ([$grant->id, $grant->from_asset_id, $grant->from_room_text, 'BA/001'] as $bait) {
            $this->assertStringNotContainsString($bait, $json, $bait);
        }
    }

    public function test_the_wizard_summary_reports_a_valuation_error_instead_of_breaking_the_page(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        DB::table('inter_tenant_grant_valuations')->where('inter_tenant_transfer_id', $grant->id)->delete();

        $summary = $this->actingAsRole('inventaris')->get(route('assets.drafts.edit', $draft))->assertOk()->viewData('page')['props']['draft']['grant'];

        $this->assertTrue($summary['valuation_error']);
        $this->assertNull($summary['valuation']);
    }

    public function test_an_ordinary_draft_has_no_grant_summary(): void
    {
        $this->asTenant($this->jp);
        $draft = AssetDraft::query()->create(['payload' => [], 'created_by' => $this->jpUser()->id]);

        $props = $this->actingAsRole('inventaris')->get(route('assets.drafts.edit', $draft))->assertOk()->viewData('page')['props'];

        $this->assertNull($props['draft']['grant']);
    }

    public function test_the_finalize_page_shows_the_grant_summary_and_takes_the_year_from_the_value_policy(): void
    {
        $this->policy('original_cost');
        $grant = $this->closedGrant();
        $draft = $this->openDraft($grant);
        $this->fillDraft($draft);

        $props = $this->actingAsRole('inventaris')->get(route('assets.drafts.finalize.show', $draft))->assertOk()->viewData('page')['props'];

        $this->assertSame('hibah_antar_tenant', $props['draft']['acquisition_source']);
        $this->assertSame('2024-03-15', $props['draft']['acquired_date']);
        $this->assertSame('JP-070-······-2024', $props['draft']['number_preview']);
        $this->assertSame($grant->transfer_number, $props['grant']['transfer_number']);
        $this->assertSame([], $props['problems']);
    }

    public function test_the_draft_list_marks_a_grant_draft_with_the_origin_tenant_code(): void
    {
        $grant = $this->closedGrant();
        $this->openDraft($grant);
        $this->asTenant($this->jp);
        AssetDraft::query()->create(['payload' => [], 'created_by' => $this->jpUser()->id]);

        $rows = collect($this->actingAsRole('inventaris')->get(route('assets.drafts.index'))->assertOk()->viewData('page')['props']['drafts']);

        $this->assertEqualsCanonicalizing(['SY', null], $rows->pluck('grant_from')->all());
    }

    public function test_the_edit_props_flag_a_grant_asset_as_locked_and_the_detail_shows_the_origin_number(): void
    {
        $asset = $this->receivedAsset();

        $edit = $this->actingAsRole('admin')->get(route('assets.edit', $asset->id))->assertOk()->viewData('page')['props'];
        $this->assertTrue($edit['grant_locked']);
        $this->assertSame($asset->origin_asset_number, $edit['origin_asset_number']);
        $this->assertSame('hibah_antar_tenant', $edit['asset']['acquisition_source']);

        $show = $this->actingAsRole('admin')->get(route('assets.show', $asset->id))->assertOk()->viewData('page')['props'];
        $this->assertSame($asset->origin_asset_number, $show['asset']['origin_asset_number']);
    }

    public function test_the_ledger_tells_the_page_whether_the_receive_screen_is_reachable(): void
    {
        $this->closedGrant();

        $admin = $this->actingAsRole('admin')->getScreen(route('transfer-ledger.index'))->viewData('page')['props']['can'];
        $this->assertTrue($admin['receive_grant']);

        $viewer = $this->actingAsRole('romo')->getScreen(route('transfer-ledger.index'))->viewData('page')['props']['can'];
        $this->assertFalse($viewer['receive_grant']);
    }

    // ---- menu dan rute ----

    public function test_the_receive_routes_are_registered_before_the_origin_grant_routes(): void
    {
        $names = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->getName())->filter()->values()->all();

        $this->assertLessThan(array_search('grants.show', $names, true), array_search('grants.incoming.index', $names, true));
        $this->assertSame('/grants/incoming', route('grants.incoming.index', absolute: false));
    }
}
