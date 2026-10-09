<?php

namespace App\Support\Movements;

use App\Models\AssetTransfer;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Pagination\LengthAwarePaginator;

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
                'asset:id,asset_number,master_item_id',
                'asset.item:id,name',
                'fromLocation:id,room_number,name',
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

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }
}
