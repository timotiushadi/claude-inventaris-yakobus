<?php

namespace Tests\Feature\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetStatusException;
use App\Exceptions\AssetTransferException;
use App\Exceptions\InterTenantGrantException;
use App\Exceptions\MaintenanceRecordException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\AssetMaintenance;
use App\Models\AssetTransfer;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Maintenance\MaintenanceRecorder;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 5.8a (F5-T6) -- PEMANGGIL kontrak `AssetTransactionConditions` (G-71). Penjaga lama
 * `AssetTransactionConditionsGuardTest` hanya menjaga BINDING (implementasi sementara diganti begitu tabel
 * modul lahir). Test ini melengkapi sisi lain: begitu implementasi sungguhan menjawab "PO aktif" atau "Periode
 * Stock Opname berjalan", setiap pintu Fase 5 yang wajib bertanya MEMANG bertanya dan menurut jawabannya.
 * Tiruan dicatat jumlah panggilannya supaya "ditolak" tidak lulus palsu karena alasan lain.
 *
 * Pengembalian peminjaman SELALU boleh (G-86), walau aset dalam PO aktif.
 */
class AssetTransactionConditionsCallersTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private User $setup;

    private Location $r1;

    private Location $r2;

    private TransferReason $reason;

    private Borrower $borrower;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 03:00:00');
        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->setup = User::factory()->create();

        app(TenantContext::class)->set($this->sy, remember: false);
        $main = Location::factory()->create(['tenant_id' => $this->sy->id]);
        $this->r1 = Location::factory()->room($main)->create();
        $this->r2 = Location::factory()->room($main)->create();
        $this->reason = TransferReason::factory()->create(['tenant_id' => $this->sy->id]);
        $this->borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Tiruan kontrak yang menghitung panggilannya.
     */
    private function fake(bool $inPurchaseOrder, ?string $auditPeriodId): object
    {
        $fake = new class($inPurchaseOrder, $auditPeriodId) implements AssetTransactionConditions
        {
            public int $purchaseOrderCalls = 0;

            public int $auditPeriodCalls = 0;

            public function __construct(public bool $inPurchaseOrder, public ?string $auditPeriodId) {}

            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                $this->purchaseOrderCalls++;

                return $this->inPurchaseOrder;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                $this->auditPeriodCalls++;

                return $this->auditPeriodId;
            }
        };

        $this->app->instance(AssetTransactionConditions::class, $fake);

        return $fake;
    }

    private function adminSession(): static
    {
        $user = $this->userWithRole($this->sy, Role::query()->where('code', 'admin')->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id]);
    }

    private function asset(): Asset
    {
        app(TenantContext::class)->set($this->sy, remember: false);

        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'location_id' => $this->r1->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
            'purchase_price' => '1000000.00',
            'other_costs' => '50000.00',
            'acquisition_value' => '1050000.00',
            'book_value_accounting' => '1050000.00',
            'book_value_tax' => '1050000.00',
        ]);
    }

    private function locationOf(Asset $asset): string
    {
        return Asset::query()->withoutGlobalScopes()->findOrFail($asset->id)->location_id;
    }

    /**
     * @return array<string, string>
     */
    private function moveBody(Asset $asset, string $to, string $expected, array $extra = []): array
    {
        return [
            'to_location_id' => $to,
            'master_transfer_reason_id' => $this->reason->id,
            'expected_location_id' => $expected,
            ...$extra,
        ];
    }

    public function test_an_active_purchase_order_stops_move_bulk_move_correction_loan_and_grant_but_never_the_return(): void
    {
        // Data yang harus ada SEBELUM tiruan terpasang: baris pemindahan untuk dikoreksi dan peminjaman terbuka.
        $moved = $this->asset();
        $row = app(AssetMover::class)->move($moved, $this->r2->id, $this->reason->id, $this->r1->id, $this->setup);
        $loaned = $this->asset();
        $loan = app(AssetLoanRecorder::class)->record($loaned, $this->borrower->id, '2026-10-15', '2026-10-18', null, $this->setup);
        $single = $this->asset();
        $bulk = $this->asset();
        $lend = $this->asset();
        $grant = $this->asset();
        $transfersBefore = AssetTransfer::query()->withoutGlobalScopes()->count();

        $fake = $this->fake(inPurchaseOrder: true, auditPeriodId: null);
        $calls = fn (): int => $fake->purchaseOrderCalls;

        // Pindah tunggal.
        $before = $calls();
        $this->adminSession()->postJson(route('assets.transfers.store', $single->id), $this->moveBody($single, $this->r2->id, $this->r1->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertGreaterThan($before, $calls(), 'Pindah tunggal tidak menanyakan kondisi PO.');
        $this->assertSame($this->r1->id, $this->locationOf($single));

        // Pindah massal.
        $before = $calls();
        $this->adminSession()->post(route('movements.bulk.store'), ['items' => [
            ['asset_id' => $bulk->id, 'to_location_id' => $this->r2->id, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id],
        ]])->assertSessionHasNoErrors();
        $summary = session('inertia.flash_data.bulk_transfer_result');
        $this->assertSame([], $summary['moved']);
        $this->assertCount(1, $summary['rejected']);
        $this->assertSame([$bulk->id, AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER], [$summary['rejected'][0]['asset_id'], $summary['rejected'][0]['reason']]);
        $this->assertGreaterThan($before, $calls(), 'Pindah massal tidak menanyakan kondisi PO.');
        $this->assertSame($this->r1->id, $this->locationOf($bulk));

        // Koreksi pemindahan.
        $before = $calls();
        $this->adminSession()->postJson(route('assets.transfers.cancellation.store', [$moved->id, $row->id]), ['master_transfer_reason_id' => $this->reason->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transfer')
            ->assertJsonPath('errors.transfer.0', AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertGreaterThan($before, $calls(), 'Koreksi tidak menanyakan kondisi PO.');
        $this->assertSame($this->r2->id, $this->locationOf($moved));
        $this->assertSame($transfersBefore, AssetTransfer::query()->withoutGlobalScopes()->count(), 'Tidak ada baris pemindahan baru dari pintu yang ditolak.');

        // Pinjam.
        $before = $calls();
        $this->adminSession()->postJson(route('assets.loans.store', $lend->id), [
            'borrower_id' => $this->borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', AssetLoanException::messageFor(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertGreaterThan($before, $calls(), 'Pinjam tidak menanyakan kondisi PO.');
        $this->assertFalse(Asset::query()->withoutGlobalScopes()->findOrFail($lend->id)->is_on_loan);
        $this->assertSame(0, AssetLoan::query()->withoutGlobalScopes()->where('asset_id', $lend->id)->count());

        // Ajukan hibah.
        $before = $calls();
        $this->adminSession()->postJson(route('assets.grants.store', $grant->id), ['to_tenant_id' => $this->jp->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', InterTenantGrantException::messageFor(InterTenantGrantException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertGreaterThan($before, $calls(), 'Pengajuan hibah tidak menanyakan kondisi PO.');
        $this->assertSame(0, InterTenantTransfer::query()->withoutGlobalScopes()->count());

        // Kembalikan: SELALU boleh (G-86), walau aset berada dalam PO aktif.
        $this->adminSession()->post(route('assets.loans.return.store', [$loaned->id, $loan->id]), [
            'actual_return_date' => '2026-10-15', 'returned_by_name' => 'Pak Budi',
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $loaned->id));
        $this->assertFalse(Asset::query()->withoutGlobalScopes()->findOrFail($loaned->id)->is_on_loan);
        $this->assertNotNull(AssetLoan::query()->withoutGlobalScopes()->findOrFail($loan->id)->actual_return_date);
    }

    public function test_an_active_purchase_order_stops_the_manual_status_change_and_the_maintenance_record_through_the_contract(): void
    {
        $status = MasterStatus::query()->where('code', 'RUSAK_RINGAN')->firstOrFail();
        $asset = $this->asset();
        $workType = WorkType::factory()->create(['tenant_id' => $this->sy->id]);
        $data = ['maintenance_date' => '2026-10-10', 'master_work_type_id' => $workType->id];
        $fake = $this->fake(inPurchaseOrder: true, auditPeriodId: null);

        // Ubah status MANUAL.
        $before = $fake->purchaseOrderCalls;
        try {
            app(AssetStatusChanger::class)->changeManually($asset, $status, $this->setup, 'uji');
            $this->fail('Ubah status manual seharusnya ditolak.');
        } catch (AssetStatusException $e) {
            $this->assertSame(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER, $e->reason);
        }
        $this->assertGreaterThan($before, $fake->purchaseOrderCalls, 'AssetStatusChanger tidak menanyakan kondisi PO.');
        $this->assertSame('BAIK', MasterStatus::query()->findOrFail(Asset::query()->findOrFail($asset->id)->master_status_id)->code);

        // Catat pemeliharaan internal.
        $before = $fake->purchaseOrderCalls;
        try {
            app(MaintenanceRecorder::class)->record($asset, $data, null, null, $this->setup);
            $this->fail('Pencatatan pemeliharaan seharusnya ditolak.');
        } catch (MaintenanceRecordException $e) {
            $this->assertSame(MaintenanceRecordException::REASON_IN_ACTIVE_PURCHASE_ORDER, $e->reason);
        }
        $this->assertGreaterThan($before, $fake->purchaseOrderCalls, 'MaintenanceRecorder tidak menanyakan kondisi PO.');
        $this->assertSame(0, AssetMaintenance::query()->withoutGlobalScopes()->count());

        // Kontrol positif: jawaban "tidak" membuat keduanya berhasil.
        $fake->inPurchaseOrder = false;
        app(AssetStatusChanger::class)->changeManually($asset, $status, $this->setup, 'uji');
        app(MaintenanceRecorder::class)->record($asset, $data, null, null, $this->setup);
        $this->assertSame(1, AssetMaintenance::query()->withoutGlobalScopes()->count());
    }

    public function test_a_running_audit_period_requires_confirmation_for_move_and_correction_and_is_recorded_on_the_row(): void
    {
        $period = (string) Str::uuid7();
        $asset = $this->asset();
        $fake = $this->fake(inPurchaseOrder: false, auditPeriodId: $period);

        // Pindah tanpa konfirmasi: 422 pada audit_period_confirmed, tidak ada yang berubah.
        $before = $fake->auditPeriodCalls;
        $this->adminSession()->postJson(route('assets.transfers.store', $asset->id), $this->moveBody($asset, $this->r2->id, $this->r1->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audit_period_confirmed')
            ->assertJsonPath('errors.audit_period_confirmed.0', AssetTransferException::messageFor(AssetTransferException::REASON_AUDIT_CONFIRMATION_REQUIRED));
        $this->assertGreaterThan($before, $fake->auditPeriodCalls, 'Pindah tidak menanyakan Periode Stock Opname.');
        $this->assertSame($this->r1->id, $this->locationOf($asset));
        $this->assertSame(0, AssetTransfer::query()->withoutGlobalScopes()->count());

        // Dengan konfirmasi: berhasil, baris menandai periode.
        $this->adminSession()->post(route('assets.transfers.store', $asset->id), $this->moveBody($asset, $this->r2->id, $this->r1->id, ['audit_period_confirmed' => 1]))
            ->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $asset->id));
        $this->assertSame($this->r2->id, $this->locationOf($asset));
        $moved = AssetTransfer::query()->withoutGlobalScopes()->sole();
        $this->assertTrue($moved->during_audit_period);
        $this->assertSame($period, $moved->stock_opname_period_id);

        // Koreksi tanpa konfirmasi: ditolak; dengan konfirmasi: baris pembatalan juga menandai periode.
        $this->adminSession()->postJson(route('assets.transfers.cancellation.store', [$asset->id, $moved->id]), ['master_transfer_reason_id' => $this->reason->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audit_period_confirmed');
        $this->assertSame($this->r2->id, $this->locationOf($asset));
        $this->assertSame(1, AssetTransfer::query()->withoutGlobalScopes()->count());

        $this->adminSession()->post(route('assets.transfers.cancellation.store', [$asset->id, $moved->id]), [
            'master_transfer_reason_id' => $this->reason->id, 'audit_period_confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->r1->id, $this->locationOf($asset));
        $cancellation = AssetTransfer::query()->withoutGlobalScopes()->where('is_cancellation', true)->sole();
        $this->assertSame([true, $period], [$cancellation->during_audit_period, $cancellation->stock_opname_period_id]);
    }

    public function test_a_running_audit_period_requires_one_confirmation_for_bulk_move_and_is_recorded_on_every_row(): void
    {
        $period = (string) Str::uuid7();
        $a = $this->asset();
        $b = $this->asset();
        $fake = $this->fake(inPurchaseOrder: false, auditPeriodId: $period);
        $items = [
            ['asset_id' => $a->id, 'to_location_id' => $this->r2->id, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id],
            ['asset_id' => $b->id, 'to_location_id' => $this->r2->id, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id],
        ];

        // Tanpa konfirmasi: setiap aset ditolak dengan alasan konfirmasi audit, tidak ada yang berpindah.
        $before = $fake->auditPeriodCalls;
        $this->adminSession()->post(route('movements.bulk.store'), ['items' => $items])->assertSessionHasNoErrors();
        $summary = session('inertia.flash_data.bulk_transfer_result');
        $this->assertSame([], $summary['moved']);
        $this->assertEqualsCanonicalizing(
            [[$a->id, AssetTransferException::REASON_AUDIT_CONFIRMATION_REQUIRED], [$b->id, AssetTransferException::REASON_AUDIT_CONFIRMATION_REQUIRED]],
            array_map(fn (array $r): array => [$r['asset_id'], $r['reason']], $summary['rejected']),
        );
        $this->assertGreaterThan($before, $fake->auditPeriodCalls, 'Pindah massal tidak menanyakan Periode Stock Opname.');
        $this->assertSame([$this->r1->id, $this->r1->id], [$this->locationOf($a), $this->locationOf($b)]);
        $this->assertSame(0, AssetTransfer::query()->withoutGlobalScopes()->count());

        // Satu konfirmasi untuk seluruh batch: keduanya berpindah, tiap baris menandai periode.
        $this->adminSession()->post(route('movements.bulk.store'), ['items' => $items, 'audit_period_confirmed' => 1])->assertSessionHasNoErrors();
        $summary = session('inertia.flash_data.bulk_transfer_result');
        $this->assertCount(2, $summary['moved']);
        $this->assertSame([], $summary['rejected']);
        $this->assertSame([$this->r2->id, $this->r2->id], [$this->locationOf($a), $this->locationOf($b)]);
        $rows = AssetTransfer::query()->withoutGlobalScopes()->where('kind', 'massal')->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame([true, $period], [$row->during_audit_period, $row->stock_opname_period_id]);
        }
    }
}
