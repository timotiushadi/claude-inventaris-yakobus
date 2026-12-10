<?php

namespace App\Support\VendorWork;

use App\Enums\VendorWorkPhotoKind;
use App\Exceptions\VendorWorkException;
use App\Http\Middleware\Portal\PortalResponseHeaders;
use App\Support\Files\PrivateDiskRule;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Berkas foto pekerjaan vendor (checkpoint 6.8a, ADR-0013 butir 14-19, Q-6.8-2, Q-6.8-3, G-325). Sepola
 * {@see PurchaseOrderFiles}: disk PRIVAT, kepemilikan tenant/PO/baris kerja terbaca dari jalur,
 * tidak pernah URL publik maupun `temporaryUrl` (penyajian lewat controller portal dengan pemeriksaan sesi, 6.8b).
 *
 * SEMUA foto di-encode ulang di server ({@see self::reencode()}): jenis dibaca dari ISI berkas (bukan nama atau tipe MIME
 * klien), HEIC/HEIF ditolak `photo_heic`, WebP beranimasi dan jenis lain `photo_type`, dimensi dicek SEBELUM decode
 * (`photo_pixels`, jaga memori GD), orientasi EXIF diterapkan, lalu ditulis ulang sebagai JPEG mutu 85 sehingga seluruh
 * metadata (EXIF/GPS) hilang. Tanpa Imagick/libheif dan tanpa job antrean (DA-6.8-3). Jalur:
 * `vendor-work/{tenant}/{po}/{item}/{uuid7}-{kind}.jpg`.
 */
class VendorPhotoFiles
{
    public const JPEG_QUALITY = 85;

    /**
     * Satu-satunya tempat nama disk dibaca. Disk publik (bernama `public` atau berkunci `visibility = public`) ditolak (DA-8).
     *
     * @throws LogicException bila konfigurasi menunjuk disk publik
     */
    public static function disk(): string
    {
        $disk = (string) config('inventory.vendor_photo_disk');

        if (PrivateDiskRule::declaredPublic($disk, config("filesystems.disks.{$disk}.visibility"))) {
            throw new LogicException("Disk [{$disk}] bersifat publik; foto pekerjaan vendor wajib di disk privat (DA-8).");
        }

        return $disk;
    }

    /**
     * Encode ulang unggahan menjadi berkas JPEG sementara (tanpa metadata) dan kembalikan jalurnya. PEMANGGIL WAJIB
     * menghapus berkas sementara itu. Gagal = {@see VendorWorkException} (`photo_type`, `photo_heic`, `photo_pixels`).
     *
     * @throws VendorWorkException
     */
    public function reencode(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        if ($path === false || ! is_file($path)) {
            throw VendorWorkException::photoType();
        }

        $kind = self::detectKind($path);

        if ($kind === 'heic') {
            throw VendorWorkException::photoHeic();
        }

        if ($kind === null) {
            throw VendorWorkException::photoType();
        }

        // Dimensi dibaca dari header SEBELUM decode: gambar bom (dimensi raksasa) tidak pernah masuk GD.
        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw VendorWorkException::photoType();
        }

        if ((int) config('inventory.vendor_photo.max_pixels') < $size[0] * $size[1]) {
            throw VendorWorkException::photoPixels();
        }

        $image = match ($kind) {
            'jpeg' => @imagecreatefromjpeg($path),
            'png' => @imagecreatefrompng($path),
            default => @imagecreatefromwebp($path),
        };

        if ($image === false) {
            throw VendorWorkException::photoType();
        }

        if ($kind === 'jpeg') {
            $image = $this->applyOrientation($image, $path);
        } else {
            $image = $this->flattenOnWhite($image);
        }

        $temp = tempnam(sys_get_temp_dir(), 'vwp');

        if ($temp === false) {
            throw new RuntimeException('Berkas sementara foto vendor gagal dibuat.');
        }

        if (! imagejpeg($image, $temp, self::JPEG_QUALITY)) {
            @unlink($temp);

            throw new RuntimeException('Foto vendor gagal ditulis ulang sebagai JPEG.');
        }

        return $temp;
    }

    /**
     * Simpan JPEG hasil {@see self::reencode()} ke disk privat. Disimpan SEBELUM transaksi; pemanggil membuangnya bila transaksi
     * menolak atau gagal.
     *
     * @return array{path: string, byte_size: int}
     */
    public function store(string $jpegPath, string $tenantId, string $orderId, string $itemId, VendorWorkPhotoKind $kind): array
    {
        $path = "vendor-work/{$tenantId}/{$orderId}/{$itemId}/".Str::uuid7().'-'.$kind->value.'.jpg';
        $stream = fopen($jpegPath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Berkas sementara foto vendor tidak terbaca.');
        }

        try {
            $written = Storage::disk(self::disk())->put($path, $stream);
        } finally {
            fclose($stream);
        }

        if (! $written) {
            throw new RuntimeException('Foto vendor gagal disimpan ke disk ['.self::disk().'].');
        }

        return ['path' => $path, 'byte_size' => (int) filesize($jpegPath)];
    }

    /**
     * Apakah jalur ini berbentuk jalur foto milik baris kerja itu (tenant, PO, dan baris kerja terbaca dari jalur)?
     */
    public static function belongsToItem(mixed $path, string $tenantId, string $orderId, string $itemId): bool
    {
        return is_string($path)
            && preg_match(
                '#^vendor-work/'.preg_quote($tenantId, '#').'/'.preg_quote($orderId, '#').'/'.preg_quote($itemId, '#').'/[0-9a-f-]{36}-(before|after)\.jpg\z#',
                $path,
            ) === 1;
    }

    /**
     * SATU-SATUNYA penyaji berkas foto (6.8b): JPEG ditampilkan `inline` dengan CSP {@see PortalResponseHeaders::PHOTO_POLICY} (satu-satunya
     * kebijakan yang dipertahankan middleware header portal), `nosniff`, dan tanpa cache. Pemanggil WAJIB sudah membuktikan kepemilikan
     * ({@see self::belongsToItem()}) dan keberadaan berkas; tidak pernah `temporaryUrl` atau URL publik.
     */
    public function response(string $path): StreamedResponse
    {
        return Storage::disk(self::disk())->response($path, 'foto.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => PortalResponseHeaders::PHOTO_POLICY,
        ], 'inline');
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

    /**
     * Jenis berkas dari ISI (bukan nama/ MIME klien): `jpeg`, `png`, `webp` (statis), `heic` (HEIC/HEIF), atau null (jenis lain,
     * termasuk WebP beranimasi).
     */
    public static function detectKind(string $path): ?string
    {
        $head = @file_get_contents($path, false, null, 0, 32);

        if ($head === false || strlen($head) < 12) {
            return null;
        }

        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpeg';
        }

        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }

        if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
            return self::webpIsAnimated($path, $head) ? null : 'webp';
        }

        if (substr($head, 4, 4) === 'ftyp') {
            $brand = strtolower(substr($head, 8, 4));

            return in_array($brand, ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'msf1', 'heif'], true) ? 'heic' : null;
        }

        return null;
    }

    /**
     * WebP beranimasi: flag animasi (bit 0x02) pada chunk VP8X, atau chunk ANIM/ANMF di dalam berkas.
     */
    private static function webpIsAnimated(string $path, string $head): bool
    {
        if (substr($head, 12, 4) === 'VP8X' && strlen($head) >= 21 && (ord($head[20]) & 0x02) === 0x02) {
            return true;
        }

        $body = @file_get_contents($path, false, null, 12, 4096);

        return $body !== false && (str_contains($body, 'ANIM') || str_contains($body, 'ANMF'));
    }

    /**
     * Terapkan Orientation EXIF (1-8) lalu kembalikan gambar yang sudah tegak.
     */
    private function applyOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path, 'IFD0');
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $image = $this->rotated($image, 180);
                break;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 5:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $image = $this->rotated($image, 90);
                break;
            case 6:
                $image = $this->rotated($image, -90);
                break;
            case 7:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $image = $this->rotated($image, -90);
                break;
            case 8:
                $image = $this->rotated($image, 90);
                break;
        }

        return $image;
    }

    private function rotated(\GdImage $image, int $degreesCounterClockwise): \GdImage
    {
        $rotated = imagerotate($image, $degreesCounterClockwise, 0);

        if ($rotated === false) {
            throw new RuntimeException('Foto vendor gagal diputar sesuai orientasi EXIF.');
        }

        return $rotated;
    }

    /**
     * PNG/WebP bertransparansi diratakan di atas putih (JPEG tidak punya alfa; tanpa ini latar menjadi hitam).
     */
    private function flattenOnWhite(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);

        if ($canvas === false) {
            throw new RuntimeException('Kanvas foto vendor gagal dibuat.');
        }

        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);

        return $canvas;
    }
}
