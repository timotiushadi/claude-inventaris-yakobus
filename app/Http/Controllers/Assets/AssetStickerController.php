<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetStickerPrint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-C10 Cetak Stiker QR (`qr_sticker_print`), checkpoint 4.2c, FR-06.
 *
 * Menerima daftar aset lewat `?ids[]=` sehingga layar ini dapat dibuka dari
 * hasil finalisasi (SCR-C09) sekarang, dan dari Daftar Aset (4.4) serta Input
 * Massal (4.3) nanti. QR berisi nomor aset polos dan dibuat di peramban
 * (NFR-04). Ukuran stiker 3-5 cm atas keputusan pemilik proyek 26 September
 * 2026 (G-14; PRD menulis +-2x2 cm). Cetak ulang tidak diblokir, tetapi setiap
 * pencetakan dicatat (G-15). Wewenang: `asset.manage`, sama dengan matriks
 * SCR-C10 (Admin, Inventaris, Sarpras).
 */
class AssetStickerController extends Controller
{
    /** Paling banyak aset dalam satu cetak, sama dengan batas Input Massal (BR-157). */
    public const MAX_ASSETS = 100;

    /** @var list<int> Ukuran sisi stiker yang dapat dipilih, dalam cm. */
    public const SIZES = [3, 4, 5];

    public const DEFAULT_SIZE = 4;

    public function index(Request $request): Response
    {
        $ids = $this->ids($request->query('ids'));

        return Inertia::render('assets/stickers', [
            'assets' => $ids === [] ? [] : $this->stickers($ids),
            'sizes' => self::SIZES,
            'defaultSize' => self::DEFAULT_SIZE,
            'maxAssets' => self::MAX_ASSETS,
        ]);
    }

    /**
     * Catat pencetakan: satu baris riwayat per aset.
     */
    public function record(Request $request): JsonResponse
    {
        $data = $request->validate([
            'asset_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_ASSETS],
            'asset_ids.*' => ['required', 'string', 'distinct'],
            'size_cm' => ['required', 'integer', 'in:'.implode(',', self::SIZES)],
        ]);

        $ids = array_values($data['asset_ids']);
        $found = Asset::query()->whereKey($ids)->pluck('id')->all();
        abort_if(array_diff($ids, $found) !== [], 404);

        DB::transaction(function () use ($found, $data): void {
            foreach ($found as $assetId) {
                AssetStickerPrint::query()->create([
                    'asset_id' => $assetId,
                    'printed_by' => (string) Auth::id(),
                    'size_cm' => $data['size_cm'],
                ]);
            }
        });

        return response()->json(['recorded' => count($found)]);
    }

    /**
     * Id dari query string: buang yang bukan teks, ulangan, dan kelebihan
     * batas. Hasil yang tidak seluruhnya ditemukan di tenant aktif menjadi
     * 404 (baris tenant lain tidak boleh terbaca, ADR-0001).
     *
     * @return list<string>
     */
    protected function ids(mixed $raw): array
    {
        $ids = array_values(array_unique(array_filter(
            is_array($raw) ? $raw : [],
            fn (mixed $id): bool => is_string($id) && $id !== '',
        )));

        abort_if(count($ids) > self::MAX_ASSETS, 422);

        return $ids;
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    protected function stickers(array $ids): array
    {
        $assets = Asset::query()
            ->whereKey($ids)
            ->with(['item', 'division', 'location.parent'])
            ->get()
            ->keyBy('id');

        abort_unless($assets->count() === count($ids), 404);

        $prints = AssetStickerPrint::query()
            ->whereIn('asset_id', $ids)
            ->with('printer')
            ->latest('created_at')
            ->get()
            ->groupBy('asset_id');

        $rows = [];

        foreach ($ids as $id) {
            /** @var Asset $asset */
            $asset = $assets[$id];
            $history = $prints->get($id);
            $last = $history?->first();

            $rows[] = [
                'id' => $asset->id,
                'asset_number' => $asset->asset_number,
                'item_name' => $asset->item->name,
                'acquired' => $this->acquired($asset),
                'division' => $asset->division->name,
                'main_location' => $asset->location->parent?->name,
                'room' => trim("{$asset->location->room_number} {$asset->location->name}"),
                'print_count' => $history === null ? 0 : $history->count(),
                'last_printed_at' => $last?->created_at->toIso8601String(),
                'last_printed_by' => $last?->printer->name,
            ];
        }

        return $rows;
    }

    /**
     * Tanggal perolehan sebagaimana tercatat: lengkap (12/03/2024), bulan dan
     * tahun (03/2024), atau tahun saja (2024) -- PRD-03 mengizinkan tanggal
     * sebagian.
     */
    protected function acquired(Asset $asset): ?string
    {
        if ($asset->acquired_year === null) {
            return null;
        }

        if ($asset->acquired_month === null) {
            return (string) $asset->acquired_year;
        }

        if ($asset->acquired_day === null) {
            return sprintf('%02d/%04d', $asset->acquired_month, $asset->acquired_year);
        }

        return sprintf('%02d/%02d/%04d', $asset->acquired_day, $asset->acquired_month, $asset->acquired_year);
    }
}
