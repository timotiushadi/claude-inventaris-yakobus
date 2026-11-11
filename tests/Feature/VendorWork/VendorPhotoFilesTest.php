<?php

namespace Tests\Feature\VendorWork;

use App\Enums\VendorWorkPhotoKind;
use App\Exceptions\VendorWorkException;
use App\Support\Scan\ScanCodeResolver;
use App\Support\VendorWork\VendorPhotoFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/**
 * Checkpoint 6.8a, A15 sampai A17 -- {@see VendorPhotoFiles}: encode ulang JPEG tanpa metadata (GPS dibuang, orientasi EXIF
 * diterapkan, KONTROL POSITIF atas fixture yang memang memuat GPS dan Orientation), jenis dari ISI berkas (nama dan MIME klien
 * menipu), HEIC/HEIF -> `photo_heic`, WebP beranimasi dan jenis lain -> `photo_type`, batas piksel dicek dari header SEBELUM decode
 * (batas tepat lewat konfigurasi), serta disk publik ditolak. Juga pengenal pola murni {@see ScanCodeResolver::classify()}.
 */
class VendorPhotoFilesTest extends TestCase
{
    private function files(): VendorPhotoFiles
    {
        return new VendorPhotoFiles;
    }

    private function upload(string $bytes, string $name = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function jpegBytes(int $width = 40, int $height = 20): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    /**
     * JPEG dengan APP1 Exif buatan: Orientation = 6 dan GPS (GPSLatitudeRef 'N', GPSLatitude 6/12/30) -- dirakit di test.
     */
    private function exifJpeg(int $orientation = 6, int $width = 40, int $height = 20): string
    {
        $ifd0 = pack('v', 2).pack('vvVv', 0x0112, 3, 1, $orientation).pack('v', 0).pack('vvVV', 0x8825, 4, 1, 38).pack('V', 0);
        $gps = pack('v', 2).pack('vvV', 1, 2, 2)."N\0\0\0".pack('vvVV', 2, 5, 3, 68).pack('V', 0)
            .pack('VV', 6, 1).pack('VV', 12, 1).pack('VV', 30, 1);
        $tiff = 'II'.pack('v', 42).pack('V', 8).$ifd0.$gps;
        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\0\0".$tiff;
        $jpeg = $this->jpegBytes($width, $height);

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    private function pngIhdr(int $width, int $height): string
    {
        $ihdr = pack('NN', $width, $height)."\x08\x02\x00\x00\x00";
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', $ihdr).$chunk('IEND', '');
    }

    private function reasonOf(callable $action): VendorWorkException
    {
        try {
            $action();
        } catch (VendorWorkException $e) {
            return $e;
        }

        $this->fail('VendorWorkException seharusnya dilempar.');
    }

    /**
     * @return array{0: int, 1: int, 2: string} lebar, tinggi, jenis
     */
    private function outputInfo(string $path): array
    {
        $info = getimagesize($path);

        return [$info[0], $info[1], $info['mime']];
    }

    public function test_a15_gps_and_orientation_are_removed_and_the_orientation_is_applied(): void
    {
        $bytes = $this->exifJpeg(6, 40, 20);
        $input = tempnam(sys_get_temp_dir(), 'in');
        file_put_contents($input, $bytes);

        // KONTROL POSITIF: fixture memang memuat GPS dan Orientation. Tanpa ini, fixture tanpa EXIF lulus palsu.
        $exif = exif_read_data($input, null, true);
        $this->assertSame(6, $exif['IFD0']['Orientation']);
        $this->assertSame('N', $exif['GPS']['GPSLatitudeRef']);
        $this->assertStringContainsString('Exif', $bytes);

        $out = $this->files()->reencode($this->upload($bytes));

        try {
            [$width, $height, $mime] = $this->outputInfo($out);
            $this->assertSame('image/jpeg', $mime);
            $this->assertSame([20, 40], [$width, $height], 'Orientation 6 menukar lebar dan tinggi.');
            $result = file_get_contents($out);
            $this->assertStringNotContainsString('Exif', $result);
            $this->assertFalse(str_contains($result, "\xFF\xE1"), 'Tanpa segmen APP1.');
            $readBack = @exif_read_data($out, null, true);
            $this->assertArrayNotHasKey('GPS', is_array($readBack) ? $readBack : []);
            $this->assertArrayNotHasKey('Orientation', is_array($readBack) ? ($readBack['IFD0'] ?? []) : []);
        } finally {
            @unlink($out);
            @unlink($input);
        }
    }

    public function test_a15_each_exif_orientation_gives_an_upright_size(): void
    {
        // 2 dan 4 (cermin) dan 1 mempertahankan ukuran; 5-8 menukar.
        foreach ([1 => [40, 20], 2 => [40, 20], 3 => [40, 20], 4 => [40, 20], 5 => [20, 40], 6 => [20, 40], 7 => [20, 40], 8 => [20, 40]] as $orientation => $expected) {
            $out = $this->files()->reencode($this->upload($this->exifJpeg($orientation, 40, 20)));

            try {
                $this->assertSame($expected, array_slice($this->outputInfo($out), 0, 2), "Orientation {$orientation}");
            } finally {
                @unlink($out);
            }
        }
    }

    public function test_a16_png_and_webp_become_jpeg_with_a_white_background_for_transparency(): void
    {
        $png = imagecreatetruecolor(30, 10);
        imagealphablending($png, false);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, (int) imagecolorallocatealpha($png, 0, 0, 0, 127));
        ob_start();
        imagepng($png);
        $pngBytes = (string) ob_get_clean();

        $webp = imagecreatetruecolor(24, 12);
        ob_start();
        imagewebp($webp);
        $webpBytes = (string) ob_get_clean();

        // Nama dan MIME klien menipu (.pdf): jenis dibaca dari ISI.
        foreach ([[$pngBytes, 'x.pdf', 30, 10], [$webpBytes, 'x.txt', 24, 12]] as [$bytes, $name, $width, $height]) {
            $out = $this->files()->reencode($this->upload($bytes, $name));

            try {
                $this->assertSame([$width, $height, 'image/jpeg'], $this->outputInfo($out));
            } finally {
                @unlink($out);
            }
        }

        // Transparansi diratakan di atas putih (bukan hitam).
        $out = $this->files()->reencode($this->upload($pngBytes));

        try {
            $pixel = imagecolorat(imagecreatefromjpeg($out), 5, 5);
            $this->assertGreaterThan(240, ($pixel >> 16) & 0xFF);
            $this->assertGreaterThan(240, ($pixel >> 8) & 0xFF);
            $this->assertGreaterThan(240, $pixel & 0xFF);
        } finally {
            @unlink($out);
        }
    }

    public function test_a16_other_types_are_refused_by_content_regardless_of_name(): void
    {
        $gif = imagecreatetruecolor(5, 5);
        ob_start();
        imagegif($gif);
        $gifBytes = (string) ob_get_clean();
        // WebP beranimasi: header RIFF + VP8X dengan flag animasi + chunk ANIM.
        $animated = 'RIFF'.pack('V', 30).'WEBP'.'VP8X'.pack('V', 10)."\x02\x00\x00\x00".pack('v', 9).pack('v', 0).pack('v', 9).pack('v', 0).'ANIM'.pack('V', 6).str_repeat("\0", 6);

        foreach ([
            'GIF bernama .jpg' => [$gifBytes, 'a.jpg'],
            'PDF bernama .jpg' => ["%PDF-1.4\n%fake\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", 'a.jpg'],
            'teks bernama .jpg' => [str_repeat('halo dunia ', 10), 'a.jpg'],
            'WebP beranimasi' => [$animated, 'a.webp'],
            'berkas kosong' => ['', 'a.jpg'],
            'JPEG terpotong' => [substr($this->jpegBytes(), 0, 30), 'a.jpg'],
        ] as $label => [$bytes, $name]) {
            $e = $this->reasonOf(fn () => $this->files()->reencode($this->upload($bytes, $name)));
            $this->assertSame(VendorWorkException::REASON_PHOTO_TYPE, $e->reason, $label);
        }
    }

    public function test_a16_heic_and_heif_are_refused_with_their_own_reason(): void
    {
        foreach (['heic', 'heix', 'mif1', 'heif'] as $brand) {
            $bytes = pack('N', 24).'ftyp'.$brand.str_repeat("\0", 40);
            $e = $this->reasonOf(fn () => $this->files()->reencode($this->upload($bytes, 'IMG_0001.jpg')));
            $this->assertSame(VendorWorkException::REASON_PHOTO_HEIC, $e->reason, $brand);
        }

        // AVIF memakai kotak ftyp yang sama tetapi bukan HEIC: jenis tidak didukung.
        $avif = pack('N', 24).'ftypavif'.str_repeat("\0", 40);
        $this->assertSame(VendorWorkException::REASON_PHOTO_TYPE, $this->reasonOf(fn () => $this->files()->reencode($this->upload($avif)))->reason);
    }

    public function test_a16_the_pixel_limit_is_read_from_the_header_before_decoding(): void
    {
        // PNG yang HANYA berisi header 5000x5000 (25 MP) dan tanpa data piksel: ditolak karena dimensi, bukan karena gagal decode.
        $e = $this->reasonOf(fn () => $this->files()->reencode($this->upload($this->pngIhdr(5000, 5000), 'bom.png')));
        $this->assertSame(VendorWorkException::REASON_PHOTO_PIXELS, $e->reason);

        // Batas tepat lewat konfigurasi: 100 piksel boleh, 110 tidak.
        config(['inventory.vendor_photo.max_pixels' => 100]);
        $ok = $this->files()->reencode($this->upload($this->jpegBytes(10, 10)));
        @unlink($ok);
        $this->assertSame(VendorWorkException::REASON_PHOTO_PIXELS, $this->reasonOf(fn () => $this->files()->reencode($this->upload($this->jpegBytes(11, 10))))->reason);
        $this->assertSame(VendorWorkException::REASON_PHOTO_PIXELS, $this->reasonOf(fn () => $this->files()->reencode($this->upload($this->jpegBytes(10, 11))))->reason);
    }

    public function test_a17_a_public_disk_is_refused_before_anything_is_written(): void
    {
        Storage::fake('public');
        config(['inventory.vendor_photo_disk' => 'public']);

        try {
            VendorPhotoFiles::disk();
            $this->fail('Disk publik harus ditolak.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('publik', $e->getMessage());
        }

        $temp = $this->files()->reencode($this->upload($this->jpegBytes()));

        try {
            $this->files()->store($temp, 't', 'p', 'i', VendorWorkPhotoKind::Before);
            $this->fail('store() harus menolak disk publik.');
        } catch (LogicException) {
            $this->assertSame([], Storage::disk('public')->allFiles());
        } finally {
            @unlink($temp);
        }

        // Disk privat yang diberi visibility publik juga ditolak.
        config(['inventory.vendor_photo_disk' => 'terbuka', 'filesystems.disks.terbuka' => ['driver' => 'local', 'root' => storage_path('app/uji-terbuka'), 'visibility' => 'public']]);
        $this->expectException(LogicException::class);
        VendorPhotoFiles::disk();
    }

    public function test_the_stored_path_carries_tenant_order_and_item_and_is_recognised_only_for_them(): void
    {
        Storage::fake(VendorPhotoFiles::disk());
        $temp = $this->files()->reencode($this->upload($this->jpegBytes()));

        try {
            $stored = $this->files()->store($temp, 'tenant-1', 'po-1', 'item-1', VendorWorkPhotoKind::After);
        } finally {
            @unlink($temp);
        }

        $this->assertTrue(Storage::disk(VendorPhotoFiles::disk())->exists($stored['path']));
        $this->assertSame((int) filesize(Storage::disk(VendorPhotoFiles::disk())->path($stored['path'])), $stored['byte_size']);
        $this->assertMatchesRegularExpression('#^vendor-work/tenant-1/po-1/item-1/[0-9a-f-]{36}-after\.jpg$#', $stored['path']);
        $this->assertTrue(VendorPhotoFiles::belongsToItem($stored['path'], 'tenant-1', 'po-1', 'item-1'));
        $this->assertFalse(VendorPhotoFiles::belongsToItem($stored['path'], 'tenant-2', 'po-1', 'item-1'));
        $this->assertFalse(VendorPhotoFiles::belongsToItem($stored['path'], 'tenant-1', 'po-2', 'item-1'));
        $this->assertFalse(VendorPhotoFiles::belongsToItem($stored['path'], 'tenant-1', 'po-1', 'item-2'));
        $this->assertFalse(VendorPhotoFiles::belongsToItem('vendor-work/tenant-1/po-1/item-1/../x-after.jpg', 'tenant-1', 'po-1', 'item-1'));
        $this->assertFalse(VendorPhotoFiles::belongsToItem(null, 'tenant-1', 'po-1', 'item-1'));
    }

    public function test_classify_is_a_pure_pattern_recogniser_with_the_same_normalisation_as_resolve(): void
    {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $uuid = '0198f2a4-7b1c-7d3e-8a5b-123456789abc';

        foreach ([
            ['sy-123-000045-2026', ScanCodeResolver::CLASS_ASSET_NUMBER, 'SY-123-000045-2026'],
            ["  SY\u{2011}123\u{2013}000045-2026\u{200B} ", ScanCodeResolver::CLASS_ASSET_NUMBER, 'SY-123-000045-2026'],
            ["\u{00A0}SY-123-000045-2026\n", ScanCodeResolver::CLASS_ASSET_NUMBER, 'SY-123-000045-2026'],
            ["https://contoh.test/qr/ruangan/{$uuid}", ScanCodeResolver::CLASS_ROOM, $uuid],
            ['http://lain.test/qr/ruangan/'.strtoupper($uuid).'/', ScanCodeResolver::CLASS_ROOM, $uuid],
            ['https://contoh.test/qr/ruangan/bukan-uuid', ScanCodeResolver::CLASS_UNRECOGNIZED, null],
            ["ftp://contoh.test/qr/ruangan/{$uuid}", ScanCodeResolver::CLASS_UNRECOGNIZED, null],
            ['teks acak', ScanCodeResolver::CLASS_UNRECOGNIZED, null],
            ['SY-123-45-2026', ScanCodeResolver::CLASS_UNRECOGNIZED, null],
            ['', ScanCodeResolver::CLASS_UNRECOGNIZED, null],
        ] as [$code, $kind, $value]) {
            $this->assertSame(['kind' => $kind, 'value' => $value], ScanCodeResolver::classify($code), json_encode($code));
        }

        $this->assertSame(0, $queries, 'classify() tidak pernah menyentuh database.');
    }
}
