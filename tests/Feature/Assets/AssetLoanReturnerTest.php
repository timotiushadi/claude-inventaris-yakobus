<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Checkpoint 5.4a -- penutup tunggal `AssetLoanReturner` (BR-133, G-85..G-87,
 * DD-33): kolom pengembalian diisi sekali, `is_on_loan` mati bersamaan, dan
 * pengembalian SELALU boleh (G-86).
 */
class AssetLoanReturnerTest extends TestCase
{
    use RefreshDatabase;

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

    private function asset(string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
        ]);
    }

    private function borrow(?Asset $asset = null, ?Borrower $borrower = null, string $loanDate = '2026-10-05'): AssetLoan
    {
        $asset ??= $this->asset();
        $borrower ??= Borrower::factory()->create(['tenant_id' => $this->tenant->id]);

        return app(AssetLoanRecorder::class)->record($asset, $borrower->id, $loanDate, '2026-10-20', 'Catatan pinjam', $this->user);
    }

    private function giveBack(AssetLoan $loan, string $date = '2026-10-10', string $name = 'Pak Budi', ?string $note = 'Kondisi baik'): AssetLoan
    {
        return app(AssetLoanReturner::class)->returnLoan($loan, $date, $name, $note, $this->user);
    }

    /**
     * @param  callable(): mixed  $attempt
     */
    private function assertRejected(AssetLoan $loan, string $reason, callable $attempt): void
    {
        try {
            $attempt();
            $this->fail("Pengembalian seharusnya ditolak dengan alasan [{$reason}].");
        } catch (AssetLoanException $e) {
            $this->assertSame($reason, $e->reason);
        }

        $this->assertNull($loan->fresh()->actual_return_date);
        $this->assertTrue($loan->asset->fresh()->is_on_loan);
    }

    public function test_a_return_closes_the_row_and_switches_the_marker_off(): void
    {
        $loan = $this->borrow();
        $columns = ['asset_id', 'borrower_id', 'loan_date', 'planned_return_date', 'note', 'created_by', 'tenant_id'];
        $definition = Arr::only(DB::table('asset_loans')->where('id', $loan->id)->first() ? (array) DB::table('asset_loans')->where('id', $loan->id)->first() : [], $columns);
        $asset = $loan->asset->fresh();

        $returned = $this->giveBack($loan);

        $fresh = $returned->fresh();
        $this->assertSame('2026-10-10', $fresh->actual_return_date->toDateString());
        $this->assertSame('Pak Budi', $fresh->returned_by_name);
        $this->assertSame('Kondisi baik', $fresh->return_condition_note);
        $this->assertSame($this->user->id, $fresh->returned_by);
        $this->assertNull($fresh->open_asset_id);
        $this->assertSame($definition, Arr::only((array) DB::table('asset_loans')->where('id', $loan->id)->first(), $columns));
        $this->assertFalse($asset->fresh()->is_on_loan);
        $this->assertSame($asset->master_status_id, $asset->fresh()->master_status_id);
        $this->assertSame($asset->location_id, $asset->fresh()->location_id);
        $this->assertSame($asset->division_id, $asset->fresh()->division_id);
        $this->assertSame($asset->asset_number, $asset->fresh()->asset_number);
    }

    public function test_the_name_is_trimmed_and_an_empty_note_becomes_null(): void
    {
        $loan = $this->borrow();

        $this->giveBack($loan, name: '  Bu Ani  ', note: '   ');

        $this->assertSame('Bu Ani', $loan->fresh()->returned_by_name);
        $this->assertNull($loan->fresh()->return_condition_note);
    }

    public function test_a_blank_returner_name_is_a_code_path_error_without_reason(): void
    {
        $loan = $this->borrow();

        try {
            $this->giveBack($loan, name: '   ');
            $this->fail('Nama pengembali kosong seharusnya ditolak.');
        } catch (AssetLoanException $e) {
            $this->assertNull($e->reason);
            $this->assertFalse($e->report(), 'tanpa alasan = dicatat sebagai galat biasa');
        }

        $this->assertNull($loan->fresh()->actual_return_date);
    }

    public function test_a_second_return_is_a_conflict_and_changes_nothing(): void
    {
        $loan = $this->borrow();
        $this->giveBack($loan, '2026-10-10', 'Pak Budi');

        try {
            $this->giveBack($loan->fresh(), '2026-10-11', 'Orang Lain');
            $this->fail('Pengembalian kedua seharusnya ditolak.');
        } catch (AssetLoanException $e) {
            $this->assertSame(AssetLoanException::REASON_ALREADY_RETURNED, $e->reason);
            $this->assertContains($e->reason, AssetLoanException::CONFLICT_REASONS);
        }

        $this->assertSame('2026-10-10', $loan->fresh()->actual_return_date->toDateString());
        $this->assertSame('Pak Budi', $loan->fresh()->returned_by_name);
    }

    public function test_a_stale_instance_cannot_close_a_loan_that_was_already_closed(): void
    {
        $loan = $this->borrow();
        $stale = AssetLoan::query()->findOrFail($loan->id);
        $this->giveBack($loan);

        $this->expectException(AssetLoanException::class);

        $this->giveBack($stale);
    }

    public function test_a_return_is_allowed_while_the_asset_status_now_locks_transactions(): void
    {
        $loan = $this->borrow();
        $locking = MasterStatus::query()->where('code', 'DALAM_PROSES_PENGHAPUSAN')->firstOrFail();
        DB::table('assets')->where('id', $loan->asset_id)->update(['master_status_id' => $locking->id]);

        $this->giveBack($loan);

        $this->assertFalse($loan->asset->fresh()->is_on_loan);
        $this->assertSame($locking->id, $loan->asset->fresh()->master_status_id);
    }

    public function test_a_return_is_allowed_after_the_borrower_is_discarded_or_deactivated(): void
    {
        $discardedBorrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);
        $discarded = $this->borrow(borrower: $discardedBorrower);
        // discard() menolak Peminjam dengan pinjaman terbuka; ini hasil celah G-66 (balapan buang).
        DB::table('borrowers')->where('id', $discardedBorrower->id)->update(['deleted_at' => now()]);

        $inactiveBorrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);
        $inactive = $this->borrow(borrower: $inactiveBorrower);
        $inactiveBorrower->forceFill(['is_active' => false])->save();

        $this->giveBack($discarded);
        $this->giveBack($inactive);

        $this->assertNotNull($discarded->fresh()->actual_return_date);
        $this->assertNotNull($inactive->fresh()->actual_return_date);
        $this->assertFalse($discarded->asset->fresh()->is_on_loan);
        $this->assertFalse($inactive->asset->fresh()->is_on_loan);
    }

    public function test_the_return_date_boundaries(): void
    {
        // Hari ini WIB = 2026-10-11.
        $future = $this->borrow(loanDate: '2026-10-05');
        $this->assertRejected($future, AssetLoanException::REASON_RETURN_IN_FUTURE, fn () => $this->giveBack($future, '2026-10-12'));

        $before = $this->borrow(loanDate: '2026-10-05');
        $this->assertRejected($before, AssetLoanException::REASON_RETURN_BEFORE_LOAN, fn () => $this->giveBack($before, '2026-10-04'));

        $sameDay = $this->borrow(loanDate: '2026-10-05');
        $this->giveBack($sameDay, '2026-10-05');
        $this->assertSame('2026-10-05', $sameDay->fresh()->actual_return_date->toDateString());

        $today = $this->borrow(loanDate: '2026-10-05');
        $this->giveBack($today, '2026-10-11');
        $this->assertSame('2026-10-11', $today->fresh()->actual_return_date->toDateString());
    }

    public function test_the_wib_day_decides_what_today_is(): void
    {
        $this->travelTo(Carbon::parse('2026-10-11 18:00:00', 'UTC'));
        $loan = $this->borrow(loanDate: '2026-10-05');

        $this->giveBack($loan, '2026-10-12');

        $this->assertSame('2026-10-12', $loan->fresh()->actual_return_date->toDateString());

        $other = $this->borrow(loanDate: '2026-10-05');
        $this->assertRejected($other, AssetLoanException::REASON_RETURN_IN_FUTURE, fn () => $this->giveBack($other, '2026-10-13'));
    }

    public function test_invalid_dates_are_out_of_range_and_checked_before_locking(): void
    {
        $loan = $this->borrow();

        foreach (['1999-12-31', '2100-01-01', '2026-02-30', '11-10-2026', ''] as $date) {
            $this->assertRejected($loan, AssetLoanException::REASON_DATE_OUT_OF_RANGE, fn () => $this->giveBack($loan, $date));
        }
    }

    public function test_the_asset_can_be_borrowed_again_after_the_return(): void
    {
        $loan = $this->borrow();
        $asset = $loan->asset;
        $this->giveBack($loan);

        $second = $this->borrow($asset->fresh(), loanDate: '2026-10-11');

        $this->assertSame(2, AssetLoan::query()->where('asset_id', $asset->id)->count());
        $this->assertSame($asset->id, $second->fresh()->open_asset_id);
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    public function test_the_marker_always_equals_the_existence_of_an_open_loan(): void
    {
        $assets = [$this->asset(), $this->asset(), $this->asset()];
        $loans = array_map(fn (Asset $asset): AssetLoan => $this->borrow($asset), $assets);
        $this->giveBack($loans[1]);

        foreach ($assets as $asset) {
            $this->assertSame(
                AssetLoan::query()->where('asset_id', $asset->id)->whereNull('actual_return_date')->exists(),
                $asset->fresh()->is_on_loan,
            );
        }
    }

    public function test_a_failure_after_the_loan_row_is_closed_rolls_everything_back(): void
    {
        $loan = $this->borrow();
        $armed = true;

        // Terjadi SETELAH kolom pengembalian ditulis, masih di dalam transaksi.
        Asset::updating(function () use (&$armed): void {
            if ($armed) {
                throw new \RuntimeException('galat uji setelah pengembalian ditulis');
            }
        });

        try {
            $this->giveBack($loan);
            $this->fail('Galat uji seharusnya dilempar.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('galat uji setelah pengembalian ditulis', $exception->getMessage());
        } finally {
            $armed = false;
        }

        $this->assertNull($loan->fresh()->actual_return_date);
        $this->assertNull($loan->fresh()->returned_by_name);
        $this->assertTrue($loan->asset->fresh()->is_on_loan);
    }

    public function test_a_loan_of_another_tenant_is_not_found(): void
    {
        $loan = $this->borrow();
        $other = Tenant::factory()->create(['code' => 'JP']);
        app(TenantContext::class)->set($other);

        $this->expectException(ModelNotFoundException::class);

        $this->giveBack($loan);
    }
}
