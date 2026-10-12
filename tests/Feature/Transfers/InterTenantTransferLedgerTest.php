<?php

namespace Tests\Feature\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantTransferException;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferCounter;
use App\Models\InterTenantTransferStep;
use App\Models\User;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * `InterTenantTransferLedger`, satu-satunya penulis Buku (ADR-0012 butir 6, 8, 9, 10;
 * G-153, G-160..G-162): induk + langkah berpasangan, status = langkah terakhir, nomor
 * per tenant asal per tahun (tahun pencatatan), jalur toleran pengembalian, backfill.
 */
class InterTenantTransferLedgerTest extends TestCase
{
    use BuildsInterTenantWorld, CapturesLogRecords, RefreshDatabase;

    private InterTenantTransferLedger $ledger;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
        $this->ledger = app(InterTenantTransferLedger::class);
        $this->user = User::factory()->create();
        $this->travelTo('2026-10-12 03:00:00');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function stepNames(InterTenantTransfer $transfer): array
    {
        return InterTenantTransferStep::query()->where('inter_tenant_transfer_id', $transfer->id)->get()
            ->sortBy(fn (InterTenantTransferStep $step): int => $step->step->pinjamRank())
            ->map(fn (InterTenantTransferStep $step): string => $step->step->value)
            ->values()->all();
    }

    private function open(?array $assetAttributes = null, ?string $loanDate = null): array
    {
        $asset = $this->assetInActiveTenant($assetAttributes ?? []);
        $borrower = $this->internalBorrower();
        $loan = $this->loanFor($asset, $borrower, false, $loanDate === null ? [] : ['loan_date' => $loanDate]);

        return [$asset, $loan, $borrower];
    }

    public function test_opening_a_loan_writes_the_row_and_two_steps_in_the_caller_transaction(): void
    {
        [$asset, $loan, $borrower] = $this->open();
        $this->ledger->prepare();

        $transfer = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        $this->assertNotNull($transfer);
        $this->assertSame(InterTenantTransferType::Pinjam, $transfer->type);
        $this->assertSame(InterTenantTransferStatus::Berjalan, $transfer->status);
        $this->assertSame($this->origin->id, $transfer->from_tenant_id);
        $this->assertSame($this->destination->id, $transfer->to_tenant_id);
        $this->assertSame($asset->id, $transfer->from_asset_id);
        $this->assertSame($asset->asset_number, $transfer->from_asset_number);
        $this->assertSame($loan->id, $transfer->asset_loan_id);
        $this->assertNull($transfer->to_room_text);
        $this->assertNull($transfer->backfilled_at);
        $this->assertSame('SY-BP-2026-0001', $transfer->transfer_number);
        $this->assertSame(['diajukan', 'berjalan'], $this->stepNames($transfer));
        $this->assertSame(
            "{$asset->location->room_number} · {$asset->location->name}",
            $transfer->from_room_text,
        );
    }

    public function test_the_stored_status_always_equals_the_last_step(): void
    {
        [$asset, $loan, $borrower] = $this->open();
        $this->ledger->prepare();

        $transfer = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));
        $last = fn (): InterTenantTransferStatus => InterTenantTransferStep::query()
            ->where('inter_tenant_transfer_id', $transfer->id)->get()
            ->sortByDesc(fn (InterTenantTransferStep $step): int => $step->step->pinjamRank())->first()->step;

        $this->assertSame($last(), $transfer->fresh()->status);

        $this->ledger->recordLoanReturned($asset, $loan, $borrower, $this->user);

        $this->assertSame(InterTenantTransferStatus::Selesai, $transfer->fresh()->status);
        $this->assertSame($last(), $transfer->fresh()->status);
    }

    public function test_a_non_internal_borrower_writes_nothing(): void
    {
        $asset = $this->assetInActiveTenant();
        $borrower = $this->plainBorrower();
        $loan = $this->loanFor($asset, $borrower);

        $this->assertNull(DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user)));
        $this->assertNull($this->ledger->recordLoanReturned($asset, $loan, $borrower, $this->user));
        $this->assertNull(DB::transaction(fn () => $this->ledger->ensureForOpenLoan($asset->id, $loan->id)));
        $this->assertSame(0, InterTenantTransfer::query()->count());
        $this->assertSame(0, InterTenantTransferCounter::query()->count());
    }

    public function test_numbers_run_in_sequence_per_origin_tenant_and_year(): void
    {
        $this->ledger->prepare();
        $numbers = [];

        for ($i = 0; $i < 2; $i++) {
            [$asset, $loan, $borrower] = $this->open();
            $numbers[] = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user))->transfer_number;
        }

        $this->assertSame(['SY-BP-2026-0001', 'SY-BP-2026-0002'], $numbers);

        // Tenant asal lain memulai urutannya sendiri.
        $this->context->set($this->destination);
        $this->ledger->prepare();
        $asset = $this->assetInActiveTenant();
        $borrower = $this->internalBorrower($this->origin);
        $loan = $this->loanFor($asset, $borrower);
        $other = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        $this->assertSame('JP-BP-2026-0001', $other->transfer_number);

        // Tahun baru memulai urutan baru.
        $this->context->set($this->origin);
        $this->travelTo('2027-01-05 03:00:00');
        $this->ledger->prepare();
        [$asset, $loan, $borrower] = $this->open();
        $next = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        $this->assertSame('SY-BP-2027-0001', $next->transfer_number);
    }

    public function test_the_number_year_comes_from_the_recording_date_in_wib_not_the_loan_date(): void
    {
        // 31 Des 2026 18:00 UTC = 1 Jan 2027 01:00 WIB; peminjaman dicatat mundur ke 2024.
        $this->travelTo('2026-12-31 18:00:00');
        [$asset, $loan, $borrower] = $this->open(null, '2024-05-01');
        $this->ledger->prepare();

        $transfer = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        $this->assertSame('SY-BP-2027-0001', $transfer->transfer_number);
    }

    public function test_item_description_is_the_item_name_with_the_name_note_when_present(): void
    {
        [$asset, $loan, $borrower] = $this->open(['name_note' => 'Lipat Biru']);
        $this->ledger->prepare();

        $with = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        $this->assertSame("{$asset->item->name} (Lipat Biru)", $with->item_description);

        [$asset, $loan, $borrower] = $this->open();
        $without = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        $this->assertSame($asset->item->name, $without->item_description);
    }

    public function test_steps_are_read_in_step_order_even_when_written_with_the_same_timestamp_in_reverse(): void
    {
        $transfer = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
        ]);
        $at = now();

        foreach ([InterTenantTransferStatus::Selesai, InterTenantTransferStatus::Dikembalikan, InterTenantTransferStatus::Berjalan, InterTenantTransferStatus::Diajukan] as $step) {
            InterTenantTransferStep::factory()->create(['inter_tenant_transfer_id' => $transfer->id, 'step' => $step, 'occurred_at' => $at]);
        }

        $this->assertSame(
            ['diajukan', 'berjalan', 'dikembalikan', 'selesai'],
            $transfer->steps()->get()->map(fn (InterTenantTransferStep $step): string => $step->step->value)->all(),
        );
    }

    public function test_the_literal_step_rank_sql_matches_the_enum_ranks(): void
    {
        foreach (InterTenantTransferStatus::cases() as $case) {
            $this->assertStringContainsString("when '{$case->value}' then {$case->sequenceRank()}", InterTenantTransfer::STEP_RANK_SQL);
        }
    }

    public function test_a_room_without_a_number_is_written_as_its_name_only(): void
    {
        [$asset, $loan, $borrower] = $this->open();
        DB::table('locations')->where('id', $asset->location_id)->update(['room_number' => null]);
        $this->ledger->prepare();

        $transfer = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset->fresh(), $loan, $borrower, $this->user));

        $this->assertSame($asset->fresh()->location->name, $transfer->from_room_text);
    }

    public function test_a_second_row_for_the_same_loan_is_mapped_not_a_server_error(): void
    {
        [$asset, $loan, $borrower] = $this->open();
        $this->ledger->prepare();
        DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        try {
            DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));
            $this->fail('Baris kedua untuk peminjaman yang sama harus ditolak.');
        } catch (InterTenantTransferException $e) {
            $this->assertSame(InterTenantTransferException::REASON_ALREADY_RECORDED, $e->reason);
            $this->assertTrue($e->report());
        }

        $this->assertSame(1, InterTenantTransfer::query()->count());
        $this->assertSame(1, InterTenantTransferCounter::query()->firstOrFail()->last_number);
    }

    public function test_returning_a_loan_with_a_row_appends_the_two_closing_steps(): void
    {
        [$asset, $loan, $borrower] = $this->open();
        $this->ledger->prepare();
        $transfer = DB::transaction(fn () => $this->ledger->recordLoanOpened($asset, $loan, $borrower, $this->user));

        $returned = $this->ledger->recordLoanReturned($asset, $loan, $borrower, $this->user);

        $this->assertSame($transfer->id, $returned->id);
        $this->assertSame(['diajukan', 'berjalan', 'dikembalikan', 'selesai'], $this->stepNames($transfer));
        $this->assertSame(1, InterTenantTransfer::query()->count());

        // Dipanggil lagi: tidak menambah apa pun.
        $this->ledger->recordLoanReturned($asset, $loan, $borrower, $this->user);
        $this->assertSame(4, InterTenantTransferStep::query()->count());
    }

    public function test_returning_a_loan_without_a_row_creates_a_complete_backfilled_row(): void
    {
        [$asset, $loan, $borrower] = $this->open();
        $this->ledger->prepare();

        $transfer = $this->ledger->recordLoanReturned($asset, $loan, $borrower, $this->user);

        $this->assertNotNull($transfer);
        $this->assertSame(InterTenantTransferStatus::Selesai, $transfer->status);
        $this->assertNotNull($transfer->backfilled_at);
        $this->assertSame(['diajukan', 'berjalan', 'dikembalikan', 'selesai'], $this->stepNames($transfer));
        $this->assertSame($loan->created_by, $transfer->created_by);
    }

    public function test_a_ledger_failure_never_fails_the_return_and_rolls_back_its_own_work(): void
    {
        $records = $this->captureLogRecords();
        [$asset, $loan] = $this->open();
        $this->ledger->prepare();
        // Peminjam menunjuk tenant aktif sendiri: penjaga model melempar di tengah penulisan.
        $selfBorrower = $this->internalBorrower($this->origin);

        $result = $this->ledger->recordLoanReturned($asset, $loan, $selfBorrower, $this->user);

        $this->assertNull($result);
        $this->assertSame(0, InterTenantTransfer::query()->count());
        $this->assertSame(0, InterTenantTransferCounter::query()->firstOrFail()->last_number);
        $this->assertTrue($records->hasWarningThatContains('Buku Perpindahan Antar Tenant gagal dicatat'));
    }

    public function test_backfill_creates_the_row_with_the_original_loan_time_and_actor_and_is_idempotent(): void
    {
        [$asset, $loan, $borrower] = $this->open(null, '2024-05-01');
        $this->ledger->prepare();

        $first = DB::transaction(fn () => $this->ledger->ensureForOpenLoan($asset->id, $loan->id));
        $again = DB::transaction(fn () => $this->ledger->ensureForOpenLoan($asset->id, $loan->id));

        $this->assertNotNull($first);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, InterTenantTransfer::query()->count());
        $this->assertSame(InterTenantTransferStatus::Berjalan, $first->status);
        $this->assertNotNull($first->backfilled_at);
        $this->assertSame('SY-BP-2026-0001', $first->transfer_number);
        $this->assertSame(['diajukan', 'berjalan'], $this->stepNames($first));
        $this->assertSame(
            [$loan->created_by, $loan->created_by],
            InterTenantTransferStep::query()->pluck('actor_id')->all(),
        );
        $this->assertTrue($first->steps->every(fn (InterTenantTransferStep $step): bool => $step->occurred_at->equalTo($loan->created_at)));
    }

    public function test_backfill_skips_a_loan_that_is_already_closed(): void
    {
        $asset = $this->assetInActiveTenant();
        $borrower = $this->internalBorrower();
        $loan = $this->loanFor($asset, $borrower, true);
        $stale = $loan->replicate();
        $stale->id = $loan->id;
        $stale->actual_return_date = null;
        $this->ledger->prepare();

        $this->assertNull(DB::transaction(fn () => $this->ledger->ensureForOpenLoan($asset->id, $stale->id)));
        $this->assertSame(0, InterTenantTransfer::query()->count());
    }
}
