<?php

namespace App\Models\Builders;

use App\Enums\VendorStatusProposalDecision;
use App\Exceptions\VendorProposalException;
use App\Models\VendorStatusProposal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder usulan status vendor (ADR-0013 butir 18, checkpoint 6.9a). Perubahan massal melewati event model, jadi penjaganya
 * diulang di sini (pola {@see VendorWorkItemBuilder}): `update` hanya lolos bila berasal dari simpan instans model
 * ({@see VendorStatusProposal::isPerformingUpdate()}) dengan setiap kolom (selain `updated_at`) sedang dibuka
 * {@see VendorStatusProposal::unlocking()}; `increment*`, `decrement*`, `touch`, `upsert`, `delete`, dan `forceDelete` ditolak
 * seluruhnya, juga lewat relasi. Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`; itu ditutup lewat review dan
 * penjaga statis penulis tunggal.
 *
 * @template TModel of VendorStatusProposal
 *
 * @extends Builder<TModel>
 */
class VendorStatusProposalBuilder extends Builder
{
    /**
     * Usulan MENUNGGU milik satu PO (K18, 6.9b-2): SATU sumber "usulan menunggu per PO" untuk penolak otomatis (6.9b-1) dan angka
     * "N usulan menunggu" payload Detail PO. Bacaan biasa; DILARANG digabung dengan kunci (K16/K18, gap lock pada indeks PO).
     */
    public function pendingForOrder(string $orderId): static
    {
        return $this->where('purchase_order_id', $orderId)
            ->where('decision', VendorStatusProposalDecision::Menunggu->value);
    }

    /**
     * Semua usulan (apa pun keputusannya) milik satu baris kerja (K18): satu sumber hitungan batas usulan per baris kerja. Bacaan biasa.
     */
    public function forWorkItem(string $itemId): static
    {
        return $this->where('vendor_work_item_id', $itemId);
    }

    /**
     * Usulan MENUNGGU satu aset lewat slot UNIQUE `pending_asset_id` (K18): satu sumber untuk `propose()` dan petunjuk H04/H05.
     * Bacaan biasa; HANYA dipanggil sesudah aset terkunci (penulis) atau sebagai petunjuk (payload).
     */
    public function pendingForAsset(string $assetId): static
    {
        return $this->where('pending_asset_id', $assetId);
    }

    /**
     * Usulan dengan keputusan tertentu (K18, DA-6.10-19): satu sumber filter asal Tindak Lanjut (`disetujui`/`ditolak`). Bacaan biasa.
     */
    public function decidedAs(VendorStatusProposalDecision $decision): static
    {
        return $this->where('decision', $decision->value);
    }

    /**
     * Usulan MENUNGGU di tenant aktif (TenantScope model), urutan `created_at` naik lalu `id` naik (Q-E1 = B, halaman 7.5 daftar
     * baca-saja). Bacaan biasa tanpa kunci; DILARANG digabung dengan kunci (K18). Jangan menambah `orderBy` lain: urutan sudah tertanam.
     */
    public function pendingInTenant(): static
    {
        $this->where('decision', VendorStatusProposalDecision::Menunggu->value);
        $this->orderBy('created_at')->orderBy('id');

        return $this;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! VendorStatusProposal::isPerformingUpdate()) {
            throw VendorProposalException::bulkWriteRejected();
        }

        foreach (array_keys($values) as $column) {
            if ($column !== 'updated_at' && ! VendorStatusProposal::isUnlocked((string) $column)) {
                throw VendorProposalException::bulkWriteRejected();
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
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    public function delete(): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    public function forceDelete(): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }
}
