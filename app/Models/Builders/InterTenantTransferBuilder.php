<?php

namespace App\Models\Builders;

use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantTransferException;
use App\Models\AssetLoan;
use App\Models\InterTenantTransfer;
use App\Support\Transfers\TransferLedgerState;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder Buku Perpindahan Antar Tenant (BR-20, ADR-0012 butir 6, checkpoint 5.5a).
 * Pola {@see AssetLoanBuilder}: perubahan massal melewati event model, jadi
 * `update`, `increment*`, `decrement*`, `touch`, `upsert`, `delete`, dan
 * `forceDelete` ditolak SELURUHNYA. Satu-satunya pengecualian: `update` yang
 * dijalankan simpan instans model ({@see InterTenantTransfer::isPerformingUpdate()})
 * dengan setiap kolomnya (selain `updated_at`) sedang dibuka
 * {@see InterTenantTransfer::unlocking()}; penjaga utamanya di event `updating`.
 * Celah yang sama dengan `AssetLoanBuilder` (listener `updating`/`updated` yang
 * memanggil `update([])`) ditutup lewat review: tidak ada listener seperti itu.
 *
 * Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`/`withoutEvents`;
 * itu ditutup lewat review kode, bukan database.
 *
 * @template TModel of InterTenantTransfer
 *
 * @extends Builder<TModel>
 */
class InterTenantTransferBuilder extends Builder
{
    /**
     * Baris Pinjam yang "Tertahan" (G-157): Buku dan peminjaman tidak cocok. Bentuk
     * kueri dari rumus tunggal {@see TransferLedgerState}; kembarannya per baris:
     * {@see TransferLedgerState::isHeld()}. Peminjaman dibaca TANPA scope tenant
     * (sisi tujuan tidak melihat `asset_loans`) hanya untuk memutuskan boolean ini.
     * Keterlambatan BUKAN Tertahan. Hanya-baca.
     */
    public function held(): static
    {
        $loanOpen = fn (bool $open) => AssetLoan::query()->withoutGlobalScopes()
            ->whereColumn('asset_loans.id', $this->getModel()->qualifyColumn('asset_loan_id'))
            ->when($open, fn ($q) => $q->whereNull('actual_return_date'), fn ($q) => $q->whereNotNull('actual_return_date'))
            ->toBase();

        $this->where(function (Builder $held) use ($loanOpen): void {
            // Pinjam: Buku dan peminjaman tidak cocok.
            $held->where(function (Builder $loan) use ($loanOpen): void {
                $loan->where($this->getModel()->qualifyColumn('type'), InterTenantTransferType::Pinjam->value)
                    ->where(function (Builder $mismatch) use ($loanOpen): void {
                        $mismatch->where(function (Builder $closed) use ($loanOpen): void {
                            $closed->whereIn($this->getModel()->qualifyColumn('status'), self::values(TransferLedgerState::EXPECTS_OPEN_LOAN))
                                ->whereExists($loanOpen(false));
                        })->orWhere(function (Builder $open) use ($loanOpen): void {
                            $open->whereIn($this->getModel()->qualifyColumn('status'), self::values(TransferLedgerState::EXPECTS_CLOSED_LOAN))
                                ->whereExists($loanOpen(true));
                        });
                    });
            })
                // Hibah (C37): Ditutup di Asal + draf penerima terbuka + belum Selesai.
                ->orWhere(function (Builder $grant): void {
                    $grant->where($this->getModel()->qualifyColumn('type'), InterTenantTransferType::Hibah->value)
                        ->whereIn($this->getModel()->qualifyColumn('status'), self::values(TransferLedgerState::GRANT_EXPECTS_FINALIZATION))
                        ->whereNotNull($this->getModel()->qualifyColumn('to_draft_id'));
                });
        });

        return $this;
    }

    /**
     * Hibah yang masih "Dalam Proses Hibah Antar Tenant": bukan `selesai` dan bukan `dibatalkan`.
     * Bentuk kueri dari rumus tunggal {@see TransferLedgerState::inGrantProcess()}; padanan
     * kolom turunan `open_grant_asset_id`. Hanya-baca.
     */
    public function inGrantProcess(): static
    {
        $this->where($this->getModel()->qualifyColumn('type'), InterTenantTransferType::Hibah->value)
            ->whereNotIn($this->getModel()->qualifyColumn('status'), self::values(TransferLedgerState::GRANT_FINISHED));

        return $this;
    }

    /**
     * @param  list<\BackedEnum>  $cases
     * @return list<string|int>
     */
    private static function values(array $cases): array
    {
        return array_map(fn (\BackedEnum $case): string|int => $case->value, $cases);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! InterTenantTransfer::isPerformingUpdate()) {
            throw InterTenantTransferException::bulkWriteRejected();
        }

        foreach (array_keys($values) as $column) {
            if ($column !== 'updated_at' && ! InterTenantTransfer::isUnlocked((string) $column)) {
                throw InterTenantTransferException::bulkWriteRejected();
            }
        }

        return parent::update($values);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }

    public function delete(): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }

    public function forceDelete(): never
    {
        throw InterTenantTransferException::bulkWriteRejected();
    }
}
