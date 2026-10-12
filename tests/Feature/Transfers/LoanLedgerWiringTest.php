<?php

namespace Tests\Feature\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferCounter;
use App\Models\InterTenantTransferStep;
use App\Models\MasterStatus;
use App\Models\User;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantTransferLedger;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\TestCase;

/**
 * Sambungan satu panggilan `AssetLoanRecorder`/`AssetLoanReturner` ke
 * `InterTenantTransferLedger` (G-161, ADR-0012 butir 8), checkpoint 5.5a tahap 2.
 */
class LoanLedgerWiringTest extends TestCase
{
    use BuildsInterTenantWorld, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->buildTenants();
        $this->user = User::factory()->create();
        $this->travelTo('2026-10-12 03:00:00');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function asset(): Asset
    {
        return $this->assetInActiveTenant([
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
        ]);
    }

    private function record(Asset $asset, Borrower $borrower): AssetLoan
    {
        return app(AssetLoanRecorder::class)->record($asset, $borrower->id, '2026-10-10', '2026-10-20', null, $this->user);
    }

    private function giveBack(AssetLoan $loan): AssetLoan
    {
        return app(AssetLoanReturner::class)->returnLoan($loan, '2026-10-11', 'Pak Budi', null, $this->user);
    }

    /**
     * Ledger yang melempar di titik tertentu.
     */
    private function failingLedger(string $method): void
    {
        $this->app->bind(InterTenantTransferLedger::class, fn () => match ($method) {
            'recordLoanOpened' => new class(app(TenantContext::class)) extends InterTenantTransferLedger
            {
                public function recordLoanOpened(Asset $asset, AssetLoan $loan, Borrower $borrower, User $by): never
                {
                    throw new RuntimeException('Ledger gagal.');
                }
            },
            default => new class(app(TenantContext::class)) extends InterTenantTransferLedger
            {
                protected function closeLoan(Asset $asset, AssetLoan $loan, Borrower $borrower, User $by): never
                {
                    throw new RuntimeException('Ledger gagal.');
                }
            },
        });
    }

    public function test_an_internal_loan_writes_one_row_and_two_steps_with_the_loan(): void
    {
        $asset = $this->asset();
        $borrower = $this->internalBorrower();

        $loan = $this->record($asset, $borrower);

        $transfer = InterTenantTransfer::query()->sole();
        $this->assertSame($loan->id, $transfer->asset_loan_id);
        $this->assertSame(InterTenantTransferStatus::Berjalan, $transfer->status);
        $this->assertSame($this->destination->id, $transfer->to_tenant_id);
        $this->assertSame(2, InterTenantTransferStep::query()->count());
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    public function test_a_plain_borrower_writes_no_ledger_row(): void
    {
        $this->record($this->asset(), $this->plainBorrower());

        $this->assertSame(0, InterTenantTransfer::query()->count());
        $this->assertSame(0, InterTenantTransferStep::query()->count());
    }

    public function test_the_ledger_rows_roll_back_with_the_loan(): void
    {
        $asset = $this->asset();
        $borrower = $this->internalBorrower();

        try {
            DB::transaction(function () use ($asset, $borrower): void {
                $this->record($asset, $borrower);

                throw new RuntimeException('transaksi luar dibatalkan');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, AssetLoan::query()->count());
        $this->assertSame(0, InterTenantTransfer::query()->count());
        $this->assertSame(0, InterTenantTransferStep::query()->count());
        $this->assertSame(0, InterTenantTransferCounter::query()->sum('last_number'));
    }

    public function test_a_ledger_failure_while_recording_cancels_the_loan_too(): void
    {
        $asset = $this->asset();
        $borrower = $this->internalBorrower();
        $this->failingLedger('recordLoanOpened');

        try {
            $this->record($asset, $borrower);
            $this->fail('Kegagalan Buku harus menggagalkan pencatatan.');
        } catch (RuntimeException $e) {
            $this->assertSame('Ledger gagal.', $e->getMessage());
        }

        $this->assertSame(0, AssetLoan::query()->count());
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    public function test_numbers_follow_the_origin_tenant_and_the_recording_year(): void
    {
        $borrower = $this->internalBorrower();
        $this->record($this->asset(), $borrower);
        // Peminjam yang sama tidak boleh dipinjam dua kali bersamaan pada aset yang sama, tetapi aset lain boleh.
        $this->record($this->asset(), $borrower);

        $this->assertSame(
            ['SY-BP-2026-0001', 'SY-BP-2026-0002'],
            InterTenantTransfer::query()->orderBy('transfer_number')->pluck('transfer_number')->all(),
        );
    }

    public function test_returning_an_internal_loan_completes_the_row_with_two_more_steps(): void
    {
        $loan = $this->record($this->asset(), $this->internalBorrower());

        $this->giveBack($loan);

        $transfer = InterTenantTransfer::query()->sole();
        $this->assertSame(InterTenantTransferStatus::Selesai, $transfer->status);
        $this->assertSame(4, InterTenantTransferStep::query()->count());
        $this->assertNull($transfer->backfilled_at);
    }

    public function test_returning_a_loan_without_a_ledger_row_creates_a_complete_one(): void
    {
        $asset = $this->asset();
        $loan = $this->loanFor($asset, $this->internalBorrower());
        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]);

        $this->giveBack($loan);

        $transfer = InterTenantTransfer::query()->sole();
        $this->assertSame(InterTenantTransferStatus::Selesai, $transfer->status);
        $this->assertNotNull($transfer->backfilled_at);
        $this->assertSame(4, InterTenantTransferStep::query()->count());
    }

    public function test_a_ledger_failure_never_fails_the_return(): void
    {
        $asset = $this->asset();
        $loan = $this->record($asset, $this->internalBorrower());
        $this->failingLedger('closeLoan');

        $closed = $this->giveBack($loan);

        $this->assertNotNull($closed->actual_return_date);
        $this->assertFalse($asset->fresh()->is_on_loan);
        // Buku tidak ikut selesai: ketidakcocokan inilah yang tampil sebagai Tertahan.
        $this->assertSame(InterTenantTransferStatus::Berjalan, InterTenantTransfer::query()->sole()->status);
        $this->assertSame(1, InterTenantTransfer::query()->held()->count());
    }

    public function test_a_ledger_failure_in_the_middle_of_the_return_rolls_back_its_own_writes_but_not_the_return(): void
    {
        $asset = $this->asset();
        $loan = $this->record($asset, $this->internalBorrower());
        $counterBefore = (int) InterTenantTransferCounter::query()->sum('last_number');
        $this->assertSame(2, InterTenantTransferStep::query()->count());

        // Menulis satu langkah dan menaikkan penghitung, lalu melempar di tengah.
        $this->app->bind(InterTenantTransferLedger::class, fn () => new class(app(TenantContext::class)) extends InterTenantTransferLedger
        {
            protected function closeLoan(Asset $asset, AssetLoan $loan, Borrower $borrower, User $by): never
            {
                $transfer = $this->lockExisting($loan);
                $this->insertStep($transfer, InterTenantTransferStatus::Dikembalikan, $by->id, now());
                $this->nextNumber();

                throw new RuntimeException('gagal di tengah');
            }
        });

        $closed = $this->giveBack($loan);

        $this->assertNotNull($closed->fresh()->actual_return_date);
        $this->assertFalse($asset->fresh()->is_on_loan);
        $this->assertSame(2, InterTenantTransferStep::query()->count());
        $this->assertSame($counterBefore, (int) InterTenantTransferCounter::query()->sum('last_number'));
        $this->assertSame(InterTenantTransferStatus::Berjalan, InterTenantTransfer::query()->sole()->status);
    }

    public function test_the_destination_stays_a_snippet_even_if_the_borrower_is_changed_after_the_loan(): void
    {
        $loan = $this->record($this->asset(), $borrower = $this->internalBorrower());
        DB::table('borrowers')->where('id', $borrower->id)->update(['internal_tenant_id' => $this->outsider->id]);

        $this->giveBack($loan);

        $transfer = InterTenantTransfer::query()->sole();
        $this->assertSame($this->destination->id, $transfer->to_tenant_id);
        $this->assertSame(InterTenantTransferStatus::Selesai, $transfer->status);

        $this->context->set($this->destination);
        $seen = InterTenantTransfer::query()->sole();
        $this->assertSame($transfer->id, $seen->id);
        $this->assertNull($seen->fromAsset);
        $this->assertNull($seen->loan);
        $this->assertNotSame('', $seen->item_description);

        $this->context->set($this->outsider);
        $this->assertSame(0, InterTenantTransfer::query()->count());
    }
}
