<?php

namespace Tests\Feature\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetLoanPayload;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\FiscalCalendar;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 5.4b -- sisi baca aksi Pinjamkan/Kembalikan di Detail Aset (SCR-C03) dan
 * kartu scan (SCR-D01): `can.lend`/`can.return_loan`, peminjaman terbuka dibaca dari baris
 * (bukan penanda), alasan terhalang dari aturan tunggal `AssetLoanRecorder::blockingReason()`,
 * pilihan Peminjam yang SEJALAN dengan pencatatan, dan riwayat yang hanya bagi `movement.view`.
 */
class AssetLoanPayloadTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
        Carbon::setTestNow('2026-10-11 03:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function actingAsRole(string $roleCode): static
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function userFor(string $roleCode): User
    {
        return $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());
    }

    private function asset(string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
        ]);
    }

    /**
     * Peminjaman terbuka sungguhan: baris terbuka dan penanda menyala.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function openLoan(Asset $asset, array $overrides = []): AssetLoan
    {
        $loan = AssetLoan::factory()->create(['asset_id' => $asset->id, ...$overrides]);
        Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());

        return $loan;
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadFor(string $roleCode, Asset $asset): array
    {
        return app(AssetLoanPayload::class)->for($this->userFor($roleCode), Asset::query()->findOrFail($asset->id));
    }

    private function bindActivePurchaseOrder(): void
    {
        $this->app->bind(AssetTransactionConditions::class, fn () => new class implements AssetTransactionConditions
        {
            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                return true;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                return null;
            }
        });
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function scenarios(): array
    {
        return [
            'normal' => ['normal'],
            'status mengunci' => ['locked'],
            'PO aktif' => ['in_po'],
            'sudah dipinjam' => ['on_loan'],
        ];
    }

    /**
     * TES KESEPAKATAN: `lend_blocked_reason === null` jika dan hanya jika
     * `AssetLoanRecorder::record()` berhasil.
     */
    #[DataProvider('scenarios')]
    public function test_the_blocked_reason_agrees_with_the_recorder(string $scenario): void
    {
        $asset = $this->asset();
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);

        match ($scenario) {
            'locked' => DB::table('assets')->where('id', $asset->id)->update([
                'master_status_id' => MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false])->id,
            ]),
            'in_po' => $this->bindActivePurchaseOrder(),
            // Penanda menyala tanpa baris terbuka: tidak ada peminjaman untuk ditampilkan, jadi alasannya yang dikirim.
            'on_loan' => DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]),
            default => null,
        };

        $payload = $this->payloadFor('admin', $asset);

        try {
            app(AssetLoanRecorder::class)->record(
                Asset::query()->findOrFail($asset->id),
                $borrower->id,
                FiscalCalendar::today()->toDateString(),
                FiscalCalendar::today()->addDays(3)->toDateString(),
                null,
                $this->userFor('admin'),
            );
            $succeeded = true;
        } catch (AssetLoanException) {
            $succeeded = false;
        }

        $this->assertSame($succeeded, $payload['lend_blocked_reason'] === null, $scenario);
        $this->assertSame($scenario === 'normal', $succeeded);
        $this->assertSame($scenario === 'normal', $payload['loan_options'] !== null, 'Pilihan Peminjam hanya bila boleh dipinjamkan.');
        $this->assertNull($payload['current_loan']);
    }

    public function test_the_borrower_choices_are_exactly_those_the_recorder_accepts(): void
    {
        $good = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Aktif']);
        $inactive = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => false]);
        $discarded = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);
        DB::table('borrowers')->where('id', $discarded->id)->update(['deleted_at' => now()]);
        $foreign = Borrower::factory()->create(['tenant_id' => $this->other->id]);

        $payload = $this->payloadFor('admin', $this->asset());
        $offered = collect($payload['loan_options']['borrowers'])->pluck('id')->all();

        $this->assertSame([$good->id], $offered);

        foreach ([$good, $inactive, $discarded, $foreign] as $borrower) {
            try {
                app(AssetLoanRecorder::class)->record(
                    $this->asset(),
                    $borrower->id,
                    FiscalCalendar::today()->toDateString(),
                    FiscalCalendar::today()->addDay()->toDateString(),
                    null,
                    $this->userFor('admin'),
                );
                $accepted = true;
            } catch (AssetLoanException) {
                $accepted = false;
            }

            $this->assertSame(in_array($borrower->id, $offered, true), $accepted, "Peminjam {$borrower->id}");
        }
    }

    public function test_borrower_phone_and_address_are_never_sent(): void
    {
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'phone' => '0812-RAHASIA-77', 'address' => 'Jl. Rahasia 99']);
        $asset = $this->asset();

        $payload = $this->payloadFor('admin', $asset);
        $this->assertSame([['id' => $borrower->id, 'name' => $borrower->name, 'institution' => $borrower->institution, 'internal_tenant' => null]], $payload['loan_options']['borrowers']);

        $loanAsset = $this->asset();
        $this->openLoan($loanAsset, ['borrower_id' => $borrower->id]);

        foreach (['admin', 'romo'] as $role) {
            $json = json_encode($this->payloadFor($role, $loanAsset), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('RAHASIA', $json);
            $this->assertStringNotContainsString('phone', $json);
            $this->assertStringNotContainsString('address', $json);
        }

        $this->actingAsRole('romo')->get(route('assets.show', $loanAsset))->assertOk();
        $this->assertStringNotContainsString('RAHASIA', $this->actingAsRole('romo')->get(route('assets.show', $loanAsset))->getContent());
    }

    public function test_current_loan_comes_from_the_open_row_not_from_the_marker(): void
    {
        // Penanda menyala tanpa baris: macet, tetapi tidak ada peminjaman untuk ditutup.
        $marked = $this->asset();
        DB::table('assets')->where('id', $marked->id)->update(['is_on_loan' => true]);

        $stuck = $this->payloadFor('admin', $marked);
        $this->assertNull($stuck['current_loan']);
        $this->assertSame(AssetLoanException::messageFor(AssetLoanException::REASON_ALREADY_ON_LOAN), $stuck['lend_blocked_reason']);
        $this->assertNull($stuck['loan_options']);

        // Baris terbuka dengan penanda mati: tetap terbaca sebagai peminjaman berjalan.
        $unmarked = $this->asset();
        $loan = $this->openLoan($unmarked);
        DB::table('assets')->where('id', $unmarked->id)->update(['is_on_loan' => false]);

        $this->assertSame($loan->id, $this->payloadFor('admin', $unmarked)['current_loan']['id']);
    }

    public function test_the_stuck_state_text_never_tells_the_user_to_return_the_item(): void
    {
        $stuck = $this->asset();
        DB::table('assets')->where('id', $stuck->id)->update(['is_on_loan' => true]);

        $payload = $this->payloadFor('admin', $stuck);

        $this->assertNull($payload['current_loan']);
        $this->assertNotNull($payload['lend_blocked_reason']);
        $this->assertStringContainsStringIgnoringCase('sudah tercatat sedang dipinjam', $payload['lend_blocked_reason']);
        $this->assertStringNotContainsStringIgnoringCase('kembalikan', $payload['lend_blocked_reason']);
        $this->assertStringNotContainsStringIgnoringCase('pengembalian', $payload['lend_blocked_reason']);
    }

    public function test_the_borrower_master_usage_column_is_labelled_as_running_loans(): void
    {
        $this->assertSame('Peminjaman Berjalan', __('ui.master_data.borrowers.usage'));
    }

    public function test_current_loan_has_the_agreed_shape_and_timing(): void
    {
        $asset = $this->asset();
        $loan = $this->openLoan($asset, ['loan_date' => '2026-10-01', 'planned_return_date' => '2026-10-15', 'note' => 'Misa']);

        $current = $this->payloadFor('admin', $asset)['current_loan'];

        $this->assertSame([
            'id' => $loan->id,
            'borrower' => ['name' => $loan->borrower->name, 'institution' => $loan->borrower->institution, 'internal_tenant' => null],
            'loan_date' => '2026-10-01',
            'planned_return_date' => '2026-10-15',
            'note' => 'Misa',
            'state' => 'running',
            'days_overdue' => null,
            'days_remaining' => 4,
        ], $current);

        Carbon::setTestNow('2026-10-17 03:00:00');
        $late = $this->payloadFor('admin', $asset)['current_loan'];
        $this->assertSame('overdue', $late['state']);
        $this->assertSame(2, $late['days_overdue']);
        $this->assertNull($late['days_remaining']);
    }

    public function test_the_borrower_who_is_discarded_later_is_still_readable(): void
    {
        $asset = $this->asset();
        $loan = $this->openLoan($asset);
        DB::table('borrowers')->where('id', $loan->borrower_id)->update(['deleted_at' => now()]);

        $this->assertSame($loan->borrower->name, $this->payloadFor('admin', $asset)['current_loan']['borrower']['name']);
    }

    /**
     * Ketujuh role memegang `movement.view` (PRD-10), jadi semuanya melihat peminjaman
     * terbuka dan riwayatnya; hanya tiga yang memegang `asset.loan.record`.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true],
            'inventaris' => ['inventaris', true],
            'sarpras' => ['sarpras', true],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    #[DataProvider('roles')]
    public function test_the_detail_screen_sends_loan_props_per_role(string $role, bool $canLend): void
    {
        $asset = $this->asset();
        $loan = $this->openLoan($asset);

        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('can.lend', $canLend)
            ->where('can.return_loan', $canLend)
            ->where('current_loan.id', $loan->id)
            ->where('lend_blocked_reason', null)
            ->where('loan_options', null)
            ->has('loans', 1));
    }

    public function test_loan_history_is_only_sent_to_holders_of_movement_view(): void
    {
        $asset = $this->asset();
        $this->openLoan($asset);

        // `asset.loan.record` tanpa `movement.view`: boleh melihat peminjaman terbuka, bukan riwayatnya.
        $user = $this->userWithRole($this->tenant, $this->roleWith('uji-pinjam', ['asset.view', 'asset.loan.record']));
        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('can.lend', true)
            ->has('current_loan')
            ->where('loans', []));

        // Tanpa keduanya: tidak ada peminjaman sama sekali.
        $viewer = $this->userWithRole($this->tenant, $this->roleWith('uji-lihat', ['asset.view']));
        $this->actingAs($viewer)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('can.lend', false)
            ->where('current_loan', null)
            ->where('lend_blocked_reason', null)
            ->where('loan_options', null)
            ->where('loans', []));
    }

    public function test_the_history_lists_every_loan_with_the_agreed_shape(): void
    {
        $asset = $this->asset();
        $returned = AssetLoan::factory()->returned()->create(['asset_id' => $asset->id, 'loan_date' => '2026-09-01', 'planned_return_date' => '2026-09-10']);
        $open = $this->openLoan($asset, ['loan_date' => '2026-10-02', 'planned_return_date' => '2026-10-05']);

        $this->actingAsRole('romo')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('loans', fn ($rows): bool => collect($rows)->pluck('id')->all() === [$open->id, $returned->id])
            ->where('loans.0.state', 'overdue')
            ->where('loans.0.days_overdue', 6)
            ->where('loans.0.actual_return_date', null)
            ->where('loans.0.returner', null)
            ->where('loans.1.state', 'returned')
            ->where('loans.1.actual_return_date', '2026-10-10')
            ->where('loans.1.returned_by_name', 'Pengembali Uji')
            ->where('loans.1.creator', $returned->creator->name)
            ->where('loans.1.returner', $returned->returner->name)
            ->where('loans.1.borrower', ['name' => $returned->borrower->name, 'institution' => $returned->borrower->institution, 'internal_tenant' => null]));
    }

    public function test_an_asset_with_a_locked_status_explains_why_it_cannot_be_lent(): void
    {
        $asset = $this->asset();
        DB::table('assets')->where('id', $asset->id)->update([
            'master_status_id' => MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false])->id,
        ]);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('lend_blocked_reason', AssetLoanException::messageFor(AssetLoanException::REASON_STATUS_LOCKED))
            ->where('loan_options', null)
            ->where('can.lend', true));
    }

    public function test_the_detail_query_count_does_not_grow_with_the_number_of_loans(): void
    {
        $asset = $this->asset();
        AssetLoan::factory()->returned()->create(['asset_id' => $asset->id]);

        $count = function () use ($asset): int {
            $this->actingAsRole('admin');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('assets.show', $asset))->assertOk();

            return count(DB::getQueryLog());
        };

        $one = $count();

        for ($i = 0; $i < 4; $i++) {
            AssetLoan::factory()->returned()->create(['asset_id' => $asset->id]);
        }

        $this->assertSame($one, $count());
    }

    public function test_the_scan_card_carries_the_same_loan_props(): void
    {
        $free = $this->asset();
        $borrowed = $this->asset();
        $loan = $this->openLoan($borrowed);

        $this->actingAsRole('sarpras')->get(route('scan.assets.show', $free))->assertInertia(fn (Assert $page) => $page
            ->where('result.can.lend', true)
            ->where('result.can.return_loan', true)
            ->where('result.current_loan', null)
            ->where('result.lend_blocked_reason', null)
            ->has('result.loan_options.borrowers'));

        $this->actingAsRole('sarpras')->get(route('scan.assets.show', $borrowed))->assertInertia(fn (Assert $page) => $page
            ->where('result.current_loan.id', $loan->id)
            ->where('result.loan_options', null));

        // Auditor: melihat peminjaman, tanpa tombol.
        $this->actingAsRole('auditor')->get(route('scan.assets.show', $borrowed))->assertInertia(fn (Assert $page) => $page
            ->where('result.can.lend', false)
            ->where('result.can.return_loan', false)
            ->where('result.current_loan.id', $loan->id));

        // Tanpa movement.view dan asset.loan.record: tidak melihat peminjaman.
        $viewer = $this->userWithRole($this->tenant, $this->roleWith('uji-scan', ['asset.view', 'asset.scan-qr']));
        $this->actingAs($viewer)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('scan.assets.show', $borrowed))->assertInertia(fn (Assert $page) => $page
            ->where('result.current_loan', null));
    }
}
