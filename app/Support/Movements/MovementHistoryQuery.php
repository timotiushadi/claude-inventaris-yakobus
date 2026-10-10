<?php

namespace App\Support\Movements;

use App\Enums\AssetTransferKind;
use App\Models\AssetTransfer;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * Pembacaan Riwayat Pemindahan (SCR-F01, checkpoint 5.1b): terbaru di atas
 * (pemecah seri `id`), 25 per halaman, disaring rentang tanggal WIB. Baris dibaca
 * lewat `TenantScope` (ADR-0001), jadi riwayat tenant lain tidak pernah ikut.
 * Ruangan asal/tujuan dan Alasan yang kelak dibuang tetap terbaca (relasi
 * `withTrashed`, G-73).
 *
 * Rentang tanggal adalah hari kalender WIB (`from`/`to`, Y-m-d, batas
 * termasuk), BUKAN Periode Stock Opname. Batasnya diubah ke UTC karena
 * `created_at` tersimpan UTC: 23.30 WIB tanggal 9 masuk filter tanggal 9,
 * sedangkan 00.30 WIB tanggal 10 (masih tanggal 9 UTC) tidak.
 *
 * Filter `kind` (Bentuk: permanen/massal, checkpoint 5.3, G-117) menyaring kolom `kind`. Tidak ada
 * saringan atau tautan per `transfer_batch_id`: pemindahan satu kali massal tampil sebagai baris biasa.
 */
class MovementHistoryQuery
{
    public const PER_PAGE = 25;

    /**
     * Aturan validasi query string. Nilai tak valid diabaikan oleh pemanggil.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'kind' => ['nullable', Rule::enum(AssetTransferKind::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     * @return LengthAwarePaginator<int, AssetTransfer>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = AssetTransfer::query()
            ->with([
                // Kolom aset dan Ruangan asal ikut dimuat untuk petunjuk koreksi
                // (`AssetMover::correctionBlockingReason()`); `asset.transfers` dibatasi satu
                // baris per aset, memakai urutan relasi yang sama dengan penulis, jadi itulah
                // pemindahan "terbaru" tanpa kueri per baris.
                'asset:id,tenant_id,asset_number,master_item_id,master_status_id,location_id,is_on_loan',
                'asset.item:id,name',
                'asset.status:id,mengunci_transaksi',
                'asset.transfers' => fn ($relation) => $relation->select(['id', 'asset_id', 'created_at'])->limit(1),
                'fromLocation:id,tenant_id,parent_id,level,is_active,deleted_at,room_number,name',
                'fromLocation.parent:id,code',
                'cancellation:id,cancels_transfer_id,created_at',
                'cancelledTransfer:id,created_at',
                'toLocation:id,room_number,name',
                'reason:id,name',
                'creator:id,name',
            ])
            ->latest('created_at')
            ->latest('id');

        if (filled($filters['from'] ?? null)) {
            $query->where('created_at', '>=', FiscalCalendar::parseDate($filters['from'])->startOfDay()->utc());
        }

        if (filled($filters['to'] ?? null)) {
            $query->where('created_at', '<=', FiscalCalendar::parseDate($filters['to'])->endOfDay()->utc());
        }

        if (filled($filters['kind'] ?? null)) {
            $query->where('kind', $filters['kind']);
        }

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }
}
