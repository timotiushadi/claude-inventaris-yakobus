<?php

namespace App\Support\Assets;

use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\User;
use App\Support\Assets\Loans\LoanTiming;
use App\Support\Authorization\AbilityResolver;
use App\Support\Loans\BorrowerSummary;

/**
 * Field aksi Pinjamkan/Kembalikan yang dikirim Detail Aset dan kartu scan
 * (checkpoint 5.4b), satu bentuk untuk keduanya; pasangan {@see AssetTransferPayload}.
 *
 * Larangan dibaca lewat {@see AssetLoanRecorder::blockingReason()} tanpa kunci: hanya
 * petunjuk, penolakan sebenarnya tetap dari pencatatan itu sendiri (S-01). Tidak ada
 * rumus larangan di klien. Peminjaman terbuka dibaca dari relasi `openLoan` (bukan dari
 * penanda `is_on_loan`), jadi dua keadaan macet (penanda menyala tanpa baris, atau baris
 * terbuka dengan penanda mati) tidak saling menutupi. Telepon dan alamat Peminjam
 * TIDAK pernah dikirim; hanya nama dan instansi.
 */
class AssetLoanPayload
{
    public function __construct(
        protected AssetLoanRecorder $recorder,
        protected AbilityResolver $abilities,
        protected LoanTiming $timing,
    ) {}

    /**
     * `current_loan` dikirim bagi pemegang `movement.view` ATAU `asset.loan.record`;
     * selain itu null. `lend_blocked_reason` hanya bila boleh meminjamkan tetapi terhalang;
     * `loan_options` hanya bila boleh meminjamkan, tidak terhalang, dan belum dipinjam.
     *
     * @return array{can_lend: bool, can_return: bool, current_loan: array<string, mixed>|null, lend_blocked_reason: string|null, loan_options: array{borrowers: array<int, array{id: string, name: string, institution: string, internal_tenant: array{code: string}|null}>}|null}
     */
    public function for(User $user, Asset $asset): array
    {
        $canLend = $user->can('recordLoan', $asset);
        // `asset.loan.record` sama dengan `$canLend` (AssetPolicy::recordLoan).
        $seesLoan = $canLend || $this->abilities->has($user, 'movement.view');

        $open = null;

        if ($seesLoan) {
            $asset->loadMissing(BorrowerSummary::with('openLoan.borrower'));
            $open = $asset->openLoan;
        }

        $reason = $canLend && $open === null ? $this->recorder->blockingReason($asset) : null;

        return [
            'can_lend' => $canLend,
            'can_return' => $canLend,
            'current_loan' => $open === null ? null : $this->current($open),
            'lend_blocked_reason' => $reason === null ? null : AssetLoanException::messageFor($reason),
            'loan_options' => $canLend && $open === null && $reason === null ? ['borrowers' => $this->borrowers()] : null,
        ];
    }

    /**
     * Seluruh peminjaman aset ini, terbaru di atas (bagian Riwayat Peminjaman, hanya bagi
     * pemegang `movement.view`; pemanggil yang menyaring).
     *
     * @return array<int, array<string, mixed>>
     */
    public function history(Asset $asset): array
    {
        return $asset->loans()
            ->with([...BorrowerSummary::with(), 'creator:id,name', 'returner:id,name'])
            ->get()
            ->map(function (AssetLoan $loan): array {
                $timing = $this->timing->evaluate($loan);

                return [
                    'id' => $loan->id,
                    'borrower' => $this->borrower($loan),
                    'loan_date' => $loan->loan_date->toDateString(),
                    'planned_return_date' => $loan->planned_return_date->toDateString(),
                    'actual_return_date' => $loan->actual_return_date?->toDateString(),
                    'note' => $loan->note,
                    'return_condition_note' => $loan->return_condition_note,
                    'returned_by_name' => $loan->returned_by_name,
                    'state' => $timing->state->value,
                    'days_overdue' => $timing->daysOverdue,
                    'creator' => $loan->creator->name,
                    'returner' => $loan->returner?->name,
                ];
            })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function current(AssetLoan $loan): array
    {
        $timing = $this->timing->evaluate($loan);

        return [
            'id' => $loan->id,
            'borrower' => $this->borrower($loan),
            'loan_date' => $loan->loan_date->toDateString(),
            'planned_return_date' => $loan->planned_return_date->toDateString(),
            'note' => $loan->note,
            'state' => $timing->state->value,
            'days_overdue' => $timing->daysOverdue,
            'days_remaining' => $timing->daysRemaining,
        ];
    }

    /**
     * @return array{name: string, institution: string, internal_tenant: array{code: string}|null}
     */
    protected function borrower(AssetLoan $loan): array
    {
        return BorrowerSummary::for($loan->borrower);
    }

    /**
     * Peminjam yang boleh dipilih: aktif dan belum dibuang di tenant konteks, predikat
     * setara {@see AssetLoanRecorder::assertBorrowerUsable()}, termasuk saringan tenant
     * sasaran Peminjam Internal (G-168 butir 1) lewat satu aturan {@see Borrower::scopeUsableAsLoanTarget()}.
     *
     * @return array<int, array{id: string, name: string, institution: string, internal_tenant: array{code: string}|null}>
     */
    protected function borrowers(): array
    {
        return Borrower::query()->active()->usableAsLoanTarget()->with('internalTenant:id,code')->orderBy('name')->get()
            ->map(fn (Borrower $borrower): array => ['id' => $borrower->id, ...BorrowerSummary::for($borrower)])
            ->values()->all();
    }
}
