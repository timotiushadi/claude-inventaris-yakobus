<?php

namespace Tests\Feature\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetStatusException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\TransactionLockingStatus;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 5.4a -- penulis tunggal `AssetLoanRecorder` (BR-131, BR-132,
 * BR-148, G-85..G-87, DD-33): baris peminjaman dan `is_on_loan` berubah bersama
 * dalam satu transaksi, larangan tidak meninggalkan baris apa pun, dan kolom
 * lain aset tidak tersentuh. Kunci baris sungguhan diuji di grup `mysql` (tahap B).
 */
class AssetLoanRecorderTest extends TestCase
{
    use CapturesLogRecords, RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);
        Carbon::setTestNow('2026-10-11 03:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
            ...$overrides,
        ]);
    }

    private function borrower(?Tenant $tenant = null): Borrower
    {
        return Borrower::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);
    }

    private function recorder(): AssetLoanRecorder
    {
        return app(AssetLoanRecorder::class);
    }

    private function record(Asset $asset, ?string $borrowerId = null, string $loanDate = '2026-10-10', string $plannedDate = '2026-10-20', ?string $note = 'Untuk misa'): AssetLoan
    {
        return $this->recorder()->record($asset, $borrowerId ?? $this->borrower()->id, $loanDate, $plannedDate, $note, $this->user);
    }

    private function bindPurchaseOrder(): void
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
     * Pencatatan harus ditolak dengan alasan tertentu tanpa meninggalkan baris
     * peminjaman dan tanpa menyalakan penanda.
     *
     * @param  callable(): mixed  $attempt
     */
    private function assertRejected(Asset $asset, string $reason, callable $attempt): void
    {
        $wasOnLoan = $asset->fresh()->is_on_loan;
        $before = AssetLoan::query()->count();

        try {
            $attempt();
            $this->fail("Peminjaman seharusnya ditolak dengan alasan [{$reason}].");
        } catch (AssetLoanException $e) {
            $this->assertSame($reason, $e->reason);
        }

        $this->assertSame($before, AssetLoan::query()->count());
        $this->assertSame($wasOnLoan, $asset->fresh()->is_on_loan);
    }

    public function test_a_loan_is_recorded_and_the_marker_is_switched_on(): void
    {
        $asset = $this->asset();
        $borrower = $this->borrower();

        $loan = $this->record($asset, $borrower->id, '2026-10-10', '2026-10-20', 'Untuk misa');

        $this->assertNull($loan->fresh()->actual_return_date);
        $this->assertSame($asset->id, $loan->fresh()->open_asset_id);
        $this->assertSame($this->tenant->id, $loan->tenant_id);
        $this->assertSame($borrower->id, $loan->borrower_id);
        $this->assertSame('2026-10-10', $loan->fresh()->loan_date->toDateString());
        $this->assertSame('2026-10-20', $loan->fresh()->planned_return_date->toDateString());
        $this->assertSame('Untuk misa', $loan->note);
        $this->assertSame($this->user->id, $loan->created_by);
        $this->assertTrue($asset->fresh()->is_on_loan);
        $this->assertTrue($asset->is_on_loan, 'instans pemanggil ikut disegarkan');
        $this->assertSame($this->user->id, $asset->fresh()->updated_by);
    }

    public function test_the_note_is_trimmed_and_blank_becomes_null(): void
    {
        $trimmed = $this->record($this->asset(), note: "  Untuk misa \n");
        $blank = $this->record($this->asset(), note: '   ');

        $this->assertSame('Untuk misa', $trimmed->fresh()->note);
        $this->assertNull($blank->fresh()->note);
    }

    public function test_status_location_division_number_and_components_are_untouched(): void
    {
        $asset = $this->asset();
        AssetChildItem::factory()->typeB()->create(['asset_id' => $asset->id]);
        AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);
        $before = $asset->fresh()->only(['asset_number', 'division_id', 'master_status_id', 'location_id', 'location_needs_verification', 'book_value_accounting', 'book_value_tax']);
        $childrenBefore = AssetChildItem::query()->orderBy('id')->get()->toArray();

        $this->record($asset);

        $this->assertSame($before, $asset->fresh()->only(array_keys($before)));
        $this->assertSame($childrenBefore, AssetChildItem::query()->orderBy('id')->get()->toArray());
    }

    public function test_the_loan_bumps_asset_updated_at_so_open_edit_forms_become_stale(): void
    {
        $asset = $this->asset();
        $before = $asset->fresh()->updated_at;
        $this->travel(10)->minutes();

        $this->record($asset);

        $this->assertTrue($asset->fresh()->updated_at->greaterThan($before));
    }

    public function test_a_locking_builtin_status_blocks_the_loan(): void
    {
        $asset = $this->asset([], 'DALAM_PROSES_PENGHAPUSAN');

        $this->assertRejected($asset, AssetLoanException::REASON_STATUS_LOCKED, fn () => $this->record($asset));
    }

    public function test_an_admin_made_locking_status_blocks_the_loan(): void
    {
        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $asset = $this->asset(['master_status_id' => $locking->id]);

        $this->assertRejected($asset, AssetLoanException::REASON_STATUS_LOCKED, fn () => $this->record($asset));
    }

    public function test_a_non_locking_status_other_than_good_is_allowed(): void
    {
        $open = MasterStatus::factory()->create(['mengunci_transaksi' => false, 'is_system' => false]);
        $asset = $this->asset(['master_status_id' => $open->id]);

        $this->record($asset);

        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    public function test_an_asset_in_an_active_purchase_order_blocks_the_loan(): void
    {
        $this->bindPurchaseOrder();
        $asset = $this->asset();

        $this->assertRejected($asset, AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER, fn () => $this->record($asset));
    }

    public function test_the_precedence_is_on_loan_then_status_then_purchase_order(): void
    {
        $this->bindPurchaseOrder();
        $asset = $this->asset([], 'DALAM_PROSES_PENGHAPUSAN');
        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]);

        $this->assertSame(AssetLoanException::REASON_ALREADY_ON_LOAN, $this->recorder()->blockingReason($asset->fresh()));

        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => false]);

        $this->assertSame(AssetLoanException::REASON_STATUS_LOCKED, $this->recorder()->blockingReason($asset->fresh()));

        DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => MasterStatus::query()->where('code', 'BAIK')->value('id')]);

        $this->assertSame(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER, $this->recorder()->blockingReason($asset->fresh()));
    }

    public function test_a_second_loan_of_an_asset_already_on_loan_is_a_conflict(): void
    {
        $asset = $this->asset();
        $this->record($asset);

        $this->assertRejected($asset, AssetLoanException::REASON_ALREADY_ON_LOAN, fn () => $this->record($asset));
        $this->assertSame(1, AssetLoan::query()->count());
    }

    public function test_the_unique_index_is_the_last_layer_when_the_marker_is_forged_off(): void
    {
        $asset = $this->asset();
        $this->record($asset);
        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => false]);

        try {
            $this->record($asset);
            $this->fail('Peminjaman terbuka kedua seharusnya ditolak UNIQUE.');
        } catch (AssetLoanException $e) {
            $this->assertSame(AssetLoanException::REASON_ALREADY_ON_LOAN, $e->reason);
            $this->assertContains($e->reason, AssetLoanException::CONFLICT_REASONS);
        }

        $this->assertSame(1, AssetLoan::query()->count());
    }

    public function test_every_unusable_borrower_gets_the_same_message(): void
    {
        $asset = $this->asset();
        $inactive = $this->borrower();
        $inactive->forceFill(['is_active' => false])->save();
        $discarded = $this->borrower();
        $discarded->discard();
        $foreign = $this->borrower(Tenant::factory()->create(['code' => 'JP']));

        $messages = [];

        foreach ([$inactive->id, $discarded->id, $foreign->id, (string) Str::uuid()] as $borrowerId) {
            try {
                $this->record($asset, $borrowerId);
                $this->fail('Peminjam tidak sah seharusnya ditolak.');
            } catch (AssetLoanException $e) {
                $this->assertSame(AssetLoanException::REASON_BORROWER_UNAVAILABLE, $e->reason);
                $this->assertSame('borrower_id', $e->field());
                $messages[] = $e->toValidationException()->errors()['borrower_id'][0];
            }
        }

        $this->assertCount(1, array_unique($messages));
        $this->assertSame(0, AssetLoan::query()->count());
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    public function test_today_in_wib_is_allowed_and_tomorrow_in_wib_is_rejected(): void
    {
        // 18:00 UTC tanggal 11 = 01:00 WIB tanggal 12.
        $this->travelTo(Carbon::parse('2026-10-11 18:00:00', 'UTC'));

        $today = $this->asset();
        $this->record($today, loanDate: '2026-10-12', plannedDate: '2026-10-12');
        $this->assertTrue($today->fresh()->is_on_loan);

        $tomorrow = $this->asset();
        $this->assertRejected($tomorrow, AssetLoanException::REASON_LOAN_DATE_IN_FUTURE, fn () => $this->record($tomorrow, loanDate: '2026-10-13', plannedDate: '2026-10-20'));
    }

    public function test_the_planned_date_may_equal_the_loan_date_but_not_precede_it(): void
    {
        $same = $this->asset();
        $this->record($same, loanDate: '2026-10-10', plannedDate: '2026-10-10');
        $this->assertTrue($same->fresh()->is_on_loan);

        $before = $this->asset();
        $this->assertRejected($before, AssetLoanException::REASON_PLANNED_BEFORE_LOAN, fn () => $this->record($before, loanDate: '2026-10-10', plannedDate: '2026-10-09'));
    }

    public function test_dates_outside_the_supported_range_or_not_in_the_calendar_are_rejected(): void
    {
        $asset = $this->asset();

        $cases = [
            'loan_date terlalu lama' => ['1999-12-31', '2026-10-20', 'loan_date'],
            'planned terlalu jauh' => ['2026-10-10', '2100-01-01', 'planned_return_date'],
            'bukan tanggal kalender' => ['2026-02-30', '2026-10-20', 'loan_date'],
            'bentuk salah' => ['10/10/2026', '2026-10-20', 'loan_date'],
            'tanpa nol di depan' => ['2026-1-5', '2026-10-20', 'loan_date'],
        ];

        foreach ($cases as $label => [$loanDate, $plannedDate, $field]) {
            try {
                $this->record($asset, loanDate: $loanDate, plannedDate: $plannedDate);
                $this->fail("Kasus [{$label}] seharusnya ditolak.");
            } catch (AssetLoanException $e) {
                $this->assertSame(AssetLoanException::REASON_DATE_OUT_OF_RANGE, $e->reason, $label);
                $this->assertSame($field, $e->field(), $label);
            }
        }

        $this->assertSame(0, AssetLoan::query()->count());
    }

    public function test_the_range_boundaries_themselves_are_accepted(): void
    {
        $this->travelTo(Carbon::parse('2026-10-11 03:00:00', 'UTC'));
        $asset = $this->asset();

        $this->record($asset, loanDate: '2000-01-01', plannedDate: '2099-12-31');

        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    public function test_date_checks_come_before_any_lock_or_borrower_check(): void
    {
        $asset = $this->asset([], 'DALAM_PROSES_PENGHAPUSAN');

        $this->assertRejected($asset, AssetLoanException::REASON_DATE_OUT_OF_RANGE, fn () => $this->record($asset, (string) Str::uuid(), '2026-02-30', '2026-10-20'));
    }

    public function test_a_failure_after_the_loan_row_is_written_rolls_everything_back(): void
    {
        $asset = $this->asset();
        $armed = true;

        // Terjadi SETELAH baris asset_loans ditulis, masih di dalam transaksi.
        Asset::updating(function () use (&$armed): void {
            if ($armed) {
                throw new \RuntimeException('galat uji setelah peminjaman ditulis');
            }
        });

        try {
            $this->record($asset);
            $this->fail('Galat uji seharusnya dilempar.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('galat uji setelah peminjaman ditulis', $exception->getMessage());
        } finally {
            $armed = false;
        }

        $this->assertSame(0, AssetLoan::query()->count(), 'Baris peminjaman harus ikut dibatalkan.');
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    public function test_a_rejection_is_logged_at_info_not_error(): void
    {
        $asset = $this->asset([], 'DALAM_PROSES_PENGHAPUSAN');
        $logs = $this->captureLogRecords();

        try {
            $this->record($asset);
        } catch (AssetLoanException $e) {
            report($e);
        }

        $this->assertFalse($logs->hasErrorRecords());
        $this->assertFalse($logs->hasCriticalRecords());
        $this->assertTrue($logs->hasInfoRecords());
        $this->assertSame(AssetLoanException::REASON_STATUS_LOCKED, $logs->getRecords()[0]->context['reason']);
        $this->assertSame($asset->id, $logs->getRecords()[0]->context['asset_id']);
    }

    public function test_blocking_reason_is_null_exactly_when_record_succeeds(): void
    {
        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $onLoan = $this->asset();
        $this->record($onLoan);

        $scenarios = [
            'normal' => [$this->asset(), null],
            'status bawaan mengunci' => [$this->asset([], 'DALAM_PROSES_PENGHAPUSAN'), AssetLoanException::REASON_STATUS_LOCKED],
            'status Admin mengunci' => [$this->asset(['master_status_id' => $locking->id]), AssetLoanException::REASON_STATUS_LOCKED],
            'sedang dipinjam' => [$onLoan->fresh(), AssetLoanException::REASON_ALREADY_ON_LOAN],
        ];

        foreach ($scenarios as $label => [$asset, $expected]) {
            $this->assertSame($expected, $this->recorder()->blockingReason($asset), $label);
            $this->assertSame($expected, $this->recorder()->blockingReason($asset, lockStatus: true), $label.' (berkunci)');

            if ($label === 'sedang dipinjam') {
                continue;
            }

            try {
                $this->record($asset);
                $this->assertNull($expected, $label);
            } catch (AssetLoanException $e) {
                $this->assertSame($expected, $e->reason, $label);
            }
        }

        $this->bindPurchaseOrder();
        $po = $this->asset();
        $this->assertSame(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER, $this->recorder()->blockingReason($po));
        $this->assertRejected($po, AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER, fn () => $this->record($po));
    }

    public function test_the_locking_status_helper_ignores_a_stale_loaded_relation_on_the_locked_path(): void
    {
        $asset = $this->asset();
        $asset->load('status');
        $locking = MasterStatus::query()->where('code', 'DALAM_PROSES_PENGHAPUSAN')->firstOrFail();
        DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $locking->id]);
        $asset->master_status_id = $locking->id;

        $this->assertFalse(TransactionLockingStatus::locks($asset), 'relasi yang dimuat dipakai di jalur tanpa kunci');
        $this->assertTrue(TransactionLockingStatus::locks($asset, lockStatus: true));
    }

    public function test_the_loan_marker_cannot_be_switched_off_by_a_direct_save(): void
    {
        $asset = $this->asset();
        $this->record($asset);

        $this->expectException(AssetStatusException::class);

        $asset->fresh()->forceFill(['is_on_loan' => false])->save();
    }
}
