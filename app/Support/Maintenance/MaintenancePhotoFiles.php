<?php

namespace App\Support\Maintenance;

use App\Support\Transfers\GrantDocumentFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Foto sebelum dan sesudah catatan pemeliharaan internal (K7, BR-49), checkpoint 6.3a. Sepola
 * {@see GrantDocumentFiles}: disk PRIVAT, jalur
 * `maintenances/{tenant_id}/{asset_id}/{uuid}-{before|after}.{ext}` sehingga kepemilikan tenant dan aset
 * terbaca dari jalur. Berkas disimpan SEBELUM transaksi dan dibuang bila transaksi gagal
 * ({@see MaintenanceRecorder::record()}).
 *
 * Nama disk dibaca HANYA dari `config('inventory.maintenance_photo_disk')` ({@see self::disk()}):
 * penyimpanan eksternal kelak cukup mengganti konfigurasi. Tidak pernah URL publik; penyajian
 * lewat controller dengan pemeriksaan tenant dan `asset.view`. Foto ini TIDAK mengubah foto utama
 * aset (BR-49).
 */
class MaintenancePhotoFiles
{
    public const KINDS = ['before', 'after'];

    /**
     * Satu-satunya tempat nama disk dibaca.
     */
    public static function disk(): string
    {
        return (string) config('inventory.maintenance_photo_disk');
    }

    /**
     * Aturan validasi satu unggahan foto untuk FormRequest.
     *
     * @return list<string>
     */
    public static function uploadRules(): array
    {
        return [
            'nullable',
            'file',
            'mimes:'.implode(',', self::extensions()),
            'max:'.(int) config('inventory.maintenance_photo.max_kb'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function extensions(): array
    {
        return array_values((array) config('inventory.maintenance_photo.extensions'));
    }

    /**
     * @param  string  $kind  salah satu {@see self::KINDS}
     */
    public function store(UploadedFile $file, string $tenantId, string $assetId, string $kind): string
    {
        // Ekstensi dari isi berkas lebih dulu (guessExtension), baru nama dari klien.
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');

        $path = $file->storeAs("maintenances/{$tenantId}/{$assetId}", Str::uuid7().'-'.$kind.'.'.$extension, self::disk());

        // Kegagalan tulis tidak boleh ditelan menjadi jalur kosong: pencatat membuang foto yang sudah tersimpan.
        if ($path === false || $path === '') {
            throw new RuntimeException("Foto pemeliharaan [{$kind}] gagal disimpan ke disk [".self::disk().'].');
        }

        return $path;
    }

    /**
     * Apakah jalur ini berbentuk jalur foto milik tenant dan aset itu (kepemilikan terbaca dari jalur).
     */
    public static function belongsToAsset(mixed $path, string $tenantId, string $assetId): bool
    {
        return is_string($path)
            && preg_match(
                '#^maintenances/'.preg_quote($tenantId, '#').'/'.preg_quote($assetId, '#').'/[0-9a-f-]{36}-(before|after)\.('.implode('|', array_map('preg_quote', self::extensions())).')$#i',
                $path,
            ) === 1;
    }

    public function exists(string $path): bool
    {
        return Storage::disk(self::disk())->exists($path);
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::disk())->delete($path);
        }
    }
}
