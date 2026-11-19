<?php

namespace Tests\Feature\Portal;

use App\Enums\VendorWorkPhotoKind;
use App\Http\Middleware\Portal\PortalResponseHeaders;
use App\Models\WorkSession;
use App\Support\VendorWork\VendorPhotoFiles;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsPortalWork;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;
use Throwable;

/**
 * Unggah, penyaji foto, transaksi, dan kegagalan penulis pekerjaan vendor lewat HTTP (checkpoint 6.8b langkah 4; katalog B8b-c, B9,
 * B10, B16, B18). Penulis SUNGGUHAN; kegagalan diperagakan dengan pemicu SQLite pada tabel tujuan (INSERT/UPDATE sungguhan gagal).
 */
class PortalWorkUploadTest extends TestCase
{
    use BuildsPortalWork, CapturesLogRecords, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
        config(['app.debug' => false]);
    }

    protected function tearDown(): void
    {
        ini_restore('zend.exception_ignore_args');
        ini_restore('zend.exception_string_param_max_len');
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /** JPEG sah yang besar (derau): lebih dari 2 KB. */
    private function noisyJpeg(): UploadedFile
    {
        $image = imagecreatetruecolor(120, 120);

        for ($x = 0; $x < 120; $x++) {
            for ($y = 0; $y < 120; $y++) {
                imagesetpixel($image, $x, $y, (int) imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
            }
        }

        ob_start();
        imagejpeg($image, null, 100);

        return UploadedFile::fake()->createWithContent('derau.jpg', (string) ob_get_clean());
    }

    /**
     * @return array{token: string, number: string, session: WorkSession}
     */
    private function startedWorld(): array
    {
        $w = $this->portalWorkWorld(1);
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $w['numbers'][0]);
        $this->portalSignIn($w['token']);

        return ['token' => $w['token'], 'number' => $w['numbers'][0], 'session' => $w['session']];
    }

    /**
     * B8b. JPEG SAH yang ditandai galat unggah INI/FORM_SIZE oleh PHP = 422 `photo_too_large`, berkas di disk 0, nol baris foto.
     * B8c. `max_kb` = 1 dan JPEG sah lebih besar = 422 `photo_too_large` SEBELUM encode ulang: berkas tidak tersimpan.
     */
    public function test_b8_oversized_photos_are_refused_before_anything_is_stored(): void
    {
        $world = $this->startedWorld();
        $path = "/portal/aset/{$world['number']}/foto";

        foreach ([UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE] as $error) {
            $source = $this->jpegUpload();
            $file = new UploadedFile($source->getPathname(), 'foto.jpg', 'image/jpeg', $error, true);
            $response = $this->browseUpload($path, ['kind' => 'before'], ['photo' => $file]);

            $this->assertSame(422, $response->getStatusCode(), "galat {$error}");
            $this->assertSame(['reason' => 'invalid', 'errors' => ['photo' => ['photo_too_large']]], $response->json());
        }

        config(['inventory.vendor_photo.max_kb' => 1]);
        $big = $this->noisyJpeg();
        $this->assertGreaterThan(1024, $big->getSize());
        $response = $this->browseUpload($path, ['kind' => 'before'], ['photo' => $big]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(['reason' => 'invalid', 'errors' => ['photo' => ['photo_too_large']]], $response->json());
        $this->assertSame(0, $this->storedPhotoFiles());
        $this->assertSame(0, DB::table('vendor_work_photos')->count());

        // Kontrol positif: dalam batas, foto tersimpan.
        config(['inventory.vendor_photo.max_kb' => 4096]);
        $ok = $this->browseUpload($path, ['kind' => 'before'], ['photo' => $this->noisyJpeg()]);
        $this->assertSame(201, $ok->getStatusCode());
        $this->assertSame(['result', 'photo'], array_keys($ok->json()));
        $this->assertSame(['id', 'kind'], array_keys($ok->json('photo')));
        $this->assertSame(1, $this->storedPhotoFiles());
    }

    /**
     * Validasi manual berurutan SEBELUM penulis: `kind`, larik berkas, tanpa berkas, `photo` bukan berkas.
     */
    public function test_photo_validation_order_and_codes(): void
    {
        $world = $this->startedWorld();
        $path = "/portal/aset/{$world['number']}/foto";
        $file = fn () => $this->jpegUpload();

        $cases = [
            'kind salah' => [['kind' => 'tengah'], ['photo' => $file()], ['kind' => ['invalid']]],
            'kind hilang' => [[], ['photo' => $file()], ['kind' => ['invalid']]],
            'kind larik' => [['kind' => ['before']], ['photo' => $file()], ['kind' => ['invalid']]],
            'berkas larik' => [['kind' => 'before'], ['photo' => [$file(), $file()]], ['photo' => ['invalid_type']]],
            'tanpa berkas' => [['kind' => 'before'], [], ['photo' => ['required']]],
            'photo teks' => [['kind' => 'before', 'photo' => 'teks'], [], ['photo' => ['invalid_type']]],
        ];

        foreach ($cases as $label => [$fields, $files, $errors]) {
            $response = $this->browseUpload($path, $fields, $files);
            $this->assertSame(422, $response->getStatusCode(), $label);
            $this->assertSame(['reason' => 'invalid', 'errors' => $errors], $response->json(), $label);
        }

        // Berkas yang bukan foto ditolak penulis (jenis dari isi berkas), tanpa menyimpan apa pun.
        $text = UploadedFile::fake()->createWithContent('foto.jpg', str_repeat('bukan gambar ', 20));
        $response = $this->browseUpload($path, ['kind' => 'before'], ['photo' => $text]);
        $this->assertSame(['reason' => 'invalid', 'errors' => ['photo' => ['photo_type']]], $response->json());
        $this->assertSame(0, $this->storedPhotoFiles());
    }

    /**
     * B16. HEIC (header `ftyp heic`) = 422 `photo_heic`; foto ke-11 = 409 `photo_limit`; tidak ada berkas yatim.
     */
    public function test_b16_heic_and_the_eleventh_photo_are_refused_without_orphan_files(): void
    {
        $world = $this->startedWorld();
        $path = "/portal/aset/{$world['number']}/foto";

        $heic = UploadedFile::fake()->createWithContent('foto.heic', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00heicmif1".str_repeat("\x00", 40));
        $response = $this->browseUpload($path, ['kind' => 'before'], ['photo' => $heic]);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(['reason' => 'invalid', 'errors' => ['photo' => ['photo_heic']]], $response->json());
        $this->assertSame(0, $this->storedPhotoFiles());

        $this->restoreTestTenant();

        for ($i = 0; $i < 10; $i++) {
            $this->addPhotoFor($world['session'], $world['number'], VendorWorkPhotoKind::Before);
        }

        $this->portalSignIn($world['token']);
        $eleventh = $this->portalPhoto($world['number']);

        $this->assertSame(409, $eleventh->getStatusCode());
        $this->assertSame(['reason' => 'photo_limit'], $eleventh->json());
        $this->assertSame(10, $this->storedPhotoFiles(), 'Tidak ada berkas yatim.');
        $this->assertSame(10, DB::table('vendor_work_photos')->count());
    }

    /**
     * B10 (M3). Foto sah disajikan `image/jpeg` inline dengan `nosniff`, `no-store, private`, dan CSP PERSIS kebijakan foto; jalur
     * baris kerja lain, id fiktif, jalur berkas yang dipalsukan di basis data, dan berkas hilang = 404 yang IDENTIK.
     */
    public function test_b10_the_photo_is_served_inline_under_a_sandbox_policy_and_every_failure_is_the_same_404(): void
    {
        $w = $this->portalWorkWorld(2);
        [$a, $b] = $w['numbers'];
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $a);
        $mine = $this->addPhotoFor($w['session'], $a, VendorWorkPhotoKind::Before);
        $this->startAsset($w['session'], $b);
        $other = $this->addPhotoFor($w['session'], $b, VendorWorkPhotoKind::Before);
        $forged = $this->addPhotoFor($w['session'], $a, VendorWorkPhotoKind::After);
        $missing = $this->addPhotoFor($w['session'], $a, VendorWorkPhotoKind::After);
        // Jalur palsu menunjuk berkas yang ADA tetapi milik baris kerja aset lain: hanya bentuk jalur yang menolaknya.
        DB::table('vendor_work_photos')->where('id', $forged->id)->update(['path' => (string) DB::table('vendor_work_photos')->where('id', $other->id)->value('path')]);
        Storage::disk(VendorPhotoFiles::disk())->delete((string) DB::table('vendor_work_photos')->where('id', $missing->id)->value('path'));
        $this->portalSignIn($w['token']);

        // Alamat foto di payload H04 menunjuk penyaji.
        $url = $this->portalProps($this->browseGet("/portal/aset/{$a}"))['photos']['before'][0]['url'];
        $this->assertSame("/portal/aset/{$a}/foto/{$mine->id}", $url);

        $ok = $this->browseGet($url);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame('image/jpeg', $ok->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $ok->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $ok->headers->get('X-Content-Type-Options'));
        $this->assertSame('no-store, private', $ok->headers->get('Cache-Control'));
        $this->assertSame(PortalResponseHeaders::PHOTO_POLICY, $ok->headers->get('Content-Security-Policy'));
        $this->assertSame("\xFF\xD8\xFF", substr($ok->streamedContent(), 0, 3));

        $uuid = '0198f1aa-0000-7000-8000-000000000000';
        $pages = [];

        foreach ([
            "/portal/aset/{$a}/foto/{$other->id}",
            "/portal/aset/{$a}/foto/{$uuid}",
            "/portal/aset/{$a}/foto/{$forged->id}",
            "/portal/aset/{$a}/foto/{$missing->id}",
            "/portal/aset/SY-999-999999-2026/foto/{$mine->id}",
            "/portal/aset/{$a}/foto/bukan-uuid",
        ] as $path) {
            $response = $this->browseGet($path);
            $this->assertSame(404, $response->getStatusCode(), $path);
            $page = $this->portalPage($response);
            $pages[] = json_encode([$page['component'], $page['props']]);
        }

        $this->assertCount(1, array_unique($pages), 'Semua kegagalan harus 404 yang sama.');
    }

    /**
     * B7 (foto, DA-6.8b-10). GET foto sesudah sesi ditutup petugas = 404 polos yang SAMA dengan penolakan foto lain (bukan H07, bukan 403);
     * sesi portal TIDAK dihapus: GET halaman berikutnya masih varian `closed_by_officer`, baru sesudah itu `reopen`.
     */
    public function test_b7_photo_get_after_the_session_ended_is_a_plain_404_and_keeps_the_portal_session(): void
    {
        $w = $this->portalWorkWorld(1);
        $number = $w['numbers'][0];
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $number);
        $photo = $this->addPhotoFor($w['session'], $number, VendorWorkPhotoKind::Before);
        $this->portalSignIn($w['token']);
        $url = "/portal/aset/{$number}/foto/{$photo->id}";
        $headers = ['Accept' => 'image/*'];

        $this->assertSame(200, $this->browseGet($url, $headers)->getStatusCode());
        $reference = $this->portalPage($this->browseGet("/portal/aset/{$number}/foto/0198f1aa-0000-7000-8000-000000000000", $headers));
        $before = $this->portalSessionData();

        $this->restoreTestTenant();
        $this->manager()->close($w['session'], $this->poUser('inventaris'), now());

        $ended = $this->browseGet($url, $headers);
        $this->assertSame(404, $ended->getStatusCode());
        $page = $this->portalPage($ended);
        $this->assertSame([$reference['component'], $reference['props']], [$page['component'], $page['props']], 'Sama dengan penolakan foto lain.');
        $this->assertSame($before, $this->portalSessionData(), 'Sesi portal tidak dihapus.');

        $next = $this->browseGet('/portal');
        $this->assertSame(403, $next->getStatusCode());
        $this->assertSame('closed_by_officer', $this->portalPage($next)['props']['variant']);
        $this->assertSame('reopen', $this->portalPage($this->browseGet('/portal'))['props']['variant']);
    }

    /**
     * Galat unggah sisi server PHP (`NO_TMP_DIR`, `CANT_WRITE`, `EXTENSION`) = 500 `server_error` dan dilaporkan sebagai ERROR yang
     * memuat KODE saja (bukan nama berkas); tidak ada baris atau berkas tertulis.
     */
    public function test_server_side_upload_errors_are_reported_with_the_code_only(): void
    {
        $world = $this->startedWorld();
        $path = "/portal/aset/{$world['number']}/foto";
        $handler = $this->captureLogRecords();

        foreach ([UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION] as $error) {
            $file = new UploadedFile($this->jpegUpload()->getPathname(), 'nama-rahasia.jpg', 'image/jpeg', $error, true);
            $response = $this->browseUpload($path, ['kind' => 'before'], ['photo' => $file]);

            $this->assertSame(500, $response->getStatusCode(), "galat {$error}");
            $this->assertSame(['reason' => 'server_error'], $response->json());
        }

        $messages = array_map(fn ($r): string => $r->message, array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Error'));
        $this->assertCount(3, $messages);
        $this->assertContains('Unggah foto portal gagal di server: kode '.UPLOAD_ERR_NO_TMP_DIR, $messages);
        $this->assertStringNotContainsString('nama-rahasia', json_encode(array_map(fn ($r) => $r->message.json_encode($r->context, JSON_PARTIAL_OUTPUT_ON_ERROR), $handler->getRecords())));
        $this->assertSame(0, DB::table('vendor_work_photos')->count());
        $this->assertSame(0, $this->storedPhotoFiles());
    }

    /**
     * B9. Kegagalan penulis SUNGGUHAN (pemicu SQLite): (a) deadlock = 409 `concurrency_retry`, nol baris, nol berkas, log WARNING
     * berkonteks hanya id (+ jenis/pesan pengecualian), (b) galat basis data lain = 500 `server_error`; di kedua kasus tidak ada
     * catatan log maupun jejak pengecualian yang memuat sidik sesi, token, atau cookie.
     */
    public function test_b9_real_writer_failures_never_leak_the_session_hash(): void
    {
        $world = $this->startedWorld();
        $hash = $this->hashOf($world['session']);
        $cookieValues = array_map(fn ($name): string => (string) $this->browserCookieValue($name), ['portal_session', 'portal_session_data', 'portal_xsrf']);

        // Jejak penuh dipaksa (CI memakai ignore_args=On, string_param_max_len=0).
        ini_set('zend.exception_ignore_args', '0');
        ini_set('zend.exception_string_param_max_len', '64');
        $handler = $this->captureLogRecords();

        DB::unprepared("CREATE TRIGGER fail_photo BEFORE INSERT ON vendor_work_photos BEGIN SELECT RAISE(ABORT, 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'); END;");
        $retry = $this->portalPhoto($world['number']);

        $this->assertSame(409, $retry->getStatusCode());
        $this->assertSame(['reason' => 'concurrency_retry'], $retry->json());
        $this->assertSame(0, DB::table('vendor_work_photos')->count());
        $this->assertSame(0, $this->storedPhotoFiles(), 'Berkas dibuang bila transaksi gagal.');
        $warnings = array_values(array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
        $this->assertCount(1, $warnings);
        $this->assertEqualsCanonicalizing(['action', 'work_session_id', 'purchase_order_id', 'exception', 'message'], array_keys($warnings[0]->context));

        DB::unprepared('DROP TRIGGER fail_photo');
        DB::unprepared("CREATE TRIGGER fail_photo BEFORE INSERT ON vendor_work_photos BEGIN SELECT RAISE(ABORT, 'galat basis data biasa'); END;");
        $broken = $this->portalPhoto($world['number']);

        $this->assertSame(500, $broken->getStatusCode());
        $this->assertSame(['reason' => 'server_error'], $broken->json());
        $this->assertSame(0, $this->storedPhotoFiles());
        $errors = array_values(array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Error'));
        $this->assertNotEmpty($errors, 'Galat tak terduga dilaporkan sebagai ERROR.');

        $dump = '';

        foreach ($handler->getRecords() as $record) {
            $dump .= $record->message.json_encode($record->context, JSON_PARTIAL_OUTPUT_ON_ERROR);

            for ($e = $record->context['exception'] ?? null; $e instanceof Throwable; $e = $e->getPrevious()) {
                $dump .= $e->getMessage().$e->getTraceAsString();
            }
        }

        $this->assertStringContainsString('#', $dump, 'Prasyarat: jejak ikut dicatat.');
        $this->assertStringContainsString('SensitiveParameterValue', $dump, 'Prasyarat: argumen rahasia disamarkan, bukan dibuang.');
        $this->assertStringNotContainsString($hash, $dump);
        $this->assertStringNotContainsString(explode('.', $world['token'], 2)[1], $dump);

        foreach ($cookieValues as $cookie) {
            $this->assertStringNotContainsString($cookie, $dump);
        }
    }

    /**
     * B18. Mulai/foto/selesai/kirim lewat HTTP: tepat SATU transaksi dibuka oleh permintaan, dan pernyataan pertama sesudahnya
     * menyentuh `assets` (Kirim: `work_sessions`). SAVEPOINT tidak terlihat `DB::listen`, jadi bukan klaim di sini.
     *
     * Ditulis ulang di 6.11a (P4, Q-G1 = A): satu-satunya aset PO sudah selesai, jadi Kirim LOLOS crosscheck dan memicu Selesai
     * oleh sistem sebagai transaksi KEDUA, terpisah dari Kirim. Maka Kirim = DUA transaksi: yang pertama dimulai di `work_sessions`
     * (Kirim, tidak berubah), yang kedua dimulai di `assets` (inti Lifecycle: aset eksklusif sebagai pernyataan pertama).
     * Langkah lain tetap satu transaksi. Asersi asli (jumlah BEGIN dan tabel pernyataan pertama) dipertahankan per transaksi.
     */
    public function test_b18_each_write_opens_exactly_one_transaction_that_starts_on_the_right_row(): void
    {
        $w = $this->portalWorkWorld(1);
        $number = $w['numbers'][0];
        $this->portalSignIn($w['token']);

        $steps = [
            'mulai' => [fn () => $this->portalStart($number), 'assets'],
            'foto sebelum' => [fn () => $this->portalPhoto($number, 'before'), 'assets'],
            'foto sesudah' => [fn () => $this->portalPhoto($number, 'after'), 'assets'],
            'selesai' => [fn () => $this->portalFinish($number), 'assets'],
            'kirim' => [fn () => $this->portalJsonPost('/portal/kirim'), ['work_sessions', 'assets']],
        ];

        $events = [];
        Event::listen(TransactionBeginning::class, function () use (&$events): void {
            $events[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$events): void {
            $events[] = $query->sql;
        });

        foreach ($steps as $label => [$send, $tables]) {
            $events = [];

            $response = $send();
            $this->assertContains($response->getStatusCode(), [200, 201], $label);

            $tables = (array) $tables;
            $begins = array_keys($events, 'BEGIN', true);
            $this->assertCount(count($tables), $begins, "{$label}: jumlah transaksi");

            foreach ($tables as $i => $table) {
                $this->assertStringContainsString("from \"{$table}\"", $events[$begins[$i] + 1] ?? '', "{$label}: pernyataan pertama sesudah BEGIN ke-".($i + 1));
            }
        }

        // Kirim yang lolos crosscheck memang menyelesaikan PO (transaksi kedua).
        $this->assertSame('selesai', DB::table('purchase_orders')->where('id', $w['order']->id)->value('status'));
    }
}
