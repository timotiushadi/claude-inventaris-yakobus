<?php

namespace Tests\Feature\VendorWork;

use App\Enums\VendorWorkPhotoKind;
use App\Exceptions\VendorWorkException;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\VendorWork\VendorPhotoFiles;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsVendorWork;
use Tests\Support\VendorWorkRecorderProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.8a, A11, A12, A13 (Selesai dua kali), A14, A20 (Selesai), dan urutan pernyataan kunci foto/Selesai --
 * {@see VendorWorkRecorder::addPhoto()} dan `finish()` dengan penulis SUNGGUHAN. Foto selalu lewat
 * penulis (bukan pabrik); hasil dibaca dari database; berkas dihitung di disk palsu.
 */
class VendorWorkFinishTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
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
     * @return array<string, mixed>
     */
    private function snapshot(PurchaseOrder $order, WorkSession $session): array
    {
        return [
            'order' => (array) $this->orderRow($order),
            'session' => (array) $this->sessionRow($session),
            'items' => DB::table('vendor_work_items')->get()->map(fn (object $row): array => (array) $row)->all(),
            'photos' => DB::table('vendor_work_photos')->count(),
            'files' => $this->storedPhotoFiles(),
            'po_events' => DB::table('purchase_order_status_events')->count(),
            'ws_events' => DB::table('work_session_events')->count(),
        ];
    }

    private function tempLeftovers(): int
    {
        return count(glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'vwp*') ?: []);
    }

    public function test_a11_finish_requires_at_least_one_photo_before_and_after(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($session, $assets[0]);
        $now = CarbonImmutable::parse('2026-10-15 05:00:00', 'UTC');

        $this->assertSame('photos_incomplete', $this->reasonOf(fn () => $this->finishAsset($session, $assets[0]))->reason, 'nol foto');
        $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::Before);
        $this->assertSame('photos_incomplete', $this->reasonOf(fn () => $this->finishAsset($session, $assets[0]))->reason, 'hanya sebelum');
        $this->assertNull($this->workItemRow($assets[0])->finished_at);

        // Hanya sesudah (aset lain) juga tidak cukup.
        $this->startAsset($session, $assets[1]);
        $this->addPhotoFor($session, $assets[1], VendorWorkPhotoKind::After);
        $this->assertSame('photos_incomplete', $this->reasonOf(fn () => $this->finishAsset($session, $assets[1]))->reason, 'hanya sesudah');

        $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::After);
        $this->finishAsset($session, $assets[0], ['work_note' => '  Selesai diganti  '], $now);

        $row = $this->workItemRow($assets[0]);
        $this->assertSame($session->id, $row->finished_work_session_id);
        $this->assertSame('2026-10-15 05:00:00', substr((string) $row->finished_at, 0, 19));
        $this->assertSame('Selesai diganti', $row->work_note);
        $this->assertSame(0, (int) $row->is_unrepairable);
        $this->assertNull($row->urgent_note);
        $this->assertNull($this->workItemRow($assets[1])->finished_at);
        $this->assertSame('dalam_pengerjaan', $this->orderRow($order)->status, 'Selesai tidak mengubah status PO (6.11).');
    }

    public function test_a12_the_urgent_flag_requires_a_note_and_a_note_requires_the_flag(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        foreach ($assets as $asset) {
            $this->readyToFinish($session, $asset);
        }
        $before = $this->snapshot($order, $session);
        $tooLong = str_repeat('a', 2001);

        foreach ([
            'centang tanpa catatan' => [['is_unrepairable' => true], ['urgent_note' => ['required']]],
            'centang catatan spasi' => [['is_unrepairable' => true, 'urgent_note' => "  \n "], ['urgent_note' => ['required']]],
            'catatan URGENT terlalu panjang' => [['is_unrepairable' => true, 'urgent_note' => $tooLong], ['urgent_note' => ['too_long']]],
            'catatan kerja terlalu panjang' => [['work_note' => $tooLong], ['work_note' => ['too_long']]],
            'dua-duanya' => [['work_note' => $tooLong, 'is_unrepairable' => true], ['work_note' => ['too_long'], 'urgent_note' => ['required']]],
        ] as $label => [$data, $errors]) {
            $e = $this->reasonOf(fn () => $this->finishAsset($session, $assets[0], $data));
            $this->assertSame(VendorWorkException::REASON_INVALID, $e->reason, $label);
            $this->assertEquals($errors, $e->errors, $label);
        }

        $this->assertSame($before, $this->snapshot($order, $session), 'Penolakan isian tidak menulis apa pun.');

        // Centang + catatan: tersimpan. Batas tepat 2000 karakter multibait lolos.
        $note = str_repeat('é', 2000);
        $this->finishAsset($session, $assets[0], ['is_unrepairable' => true, 'urgent_note' => $note, 'work_note' => '  ']);
        $row = $this->workItemRow($assets[0]);
        $this->assertSame(1, (int) $row->is_unrepairable);
        $this->assertSame($note, $row->urgent_note);
        $this->assertNull($row->work_note, 'Catatan kerja kosong disimpan NULL.');

        // Tanpa centang + catatan: urgent_note disimpan NULL.
        $this->finishAsset($session, $assets[1], ['is_unrepairable' => false, 'urgent_note' => 'Catatan nyasar']);
        $row = $this->workItemRow($assets[1]);
        $this->assertSame(0, (int) $row->is_unrepairable);
        $this->assertNull($row->urgent_note);

        // Isian kosong sama sekali sah.
        $this->finishAsset($session, $assets[2]);
        $this->assertNotNull($this->workItemRow($assets[2])->finished_at);
    }

    public function test_a13_finishing_twice_and_touching_a_finished_asset_is_refused_and_leaves_it_untouched(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->completeAsset($session, $assets[0], ['work_note' => 'Pertama']);
        $before = $this->snapshot($order, $session);

        $this->assertSame('already_finished', $this->reasonOf(fn () => $this->finishAsset($session, $assets[0], ['work_note' => 'Kedua']))->reason);
        $this->assertSame('already_finished', $this->reasonOf(fn () => $this->startAsset($session, $assets[0]))->reason);
        $this->assertSame('already_finished', $this->reasonOf(fn () => $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::After))->reason);

        $this->assertSame($before, $this->snapshot($order, $session), 'Tidak ada tulisan dan tidak ada berkas yatim.');
        $this->assertSame('Pertama', $this->workItemRow($assets[0])->work_note);
    }

    public function test_a14_the_photo_quota_is_per_kind_and_a_refused_upload_leaves_no_orphan_file(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        $this->startAsset($session, $assets[0]);

        for ($i = 0; $i < 10; $i++) {
            $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::Before);
        }

        $this->assertSame(10, $this->photoCount($assets[0], 'before'));
        $this->assertSame(10, $this->storedPhotoFiles());

        $this->assertSame('photo_limit', $this->reasonOf(fn () => $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::Before))->reason);
        $this->assertSame(10, $this->photoCount($assets[0], 'before'));
        $this->assertSame(10, $this->storedPhotoFiles(), 'Berkas yatim 0: berkas foto ke-11 dibuang di dalam pintu.');

        // Jenis lain punya kuota sendiri: 10 sesudah boleh, ke-11 ditolak.
        for ($i = 0; $i < 10; $i++) {
            $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::After);
        }

        $this->assertSame('photo_limit', $this->reasonOf(fn () => $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::After))->reason);
        $this->assertSame(20, $this->photoCount($assets[0]));
        $this->assertSame(20, $this->storedPhotoFiles());
        $this->assertSame(20, DB::table('vendor_work_photos')->where('work_session_id', $session->id)->count());
    }

    public function test_every_refused_photo_leaves_neither_a_stored_file_nor_a_temp_file(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $other = $this->vendorWorld(1);
        $this->startAsset($session, $assets[0]);
        $hash = $this->hashOf($session);
        $temps = $this->tempLeftovers();
        $before = $this->snapshot($order, $session);

        // Belum dimulai, di luar PO, bukan gambar, HEIC, bom piksel: tidak ada berkas tersisa.
        $this->assertSame('not_started', $this->reasonOf(fn () => $this->addPhotoFor($session, $assets[1]))->reason);
        $this->assertSame('not_in_po', $this->reasonOf(fn () => $this->addPhotoFor($session, $other['assets'][0]))->reason);
        $this->assertSame('photo_type', $this->reasonOf(fn () => $this->addPhotoFor($session, $assets[0], file: UploadedFile::fake()->createWithContent('a.jpg', 'bukan gambar sama sekali')))->reason);
        $this->assertSame('photo_heic', $this->reasonOf(fn () => $this->addPhotoFor($session, $assets[0], file: UploadedFile::fake()->createWithContent('a.jpg', pack('N', 24).'ftypheic'.str_repeat("\0", 40))))->reason);
        config(['inventory.vendor_photo.max_pixels' => 10]);
        $this->assertSame('photo_pixels', $this->reasonOf(fn () => $this->addPhotoFor($session, $assets[0]))->reason);
        config(['inventory.vendor_photo.max_pixels' => 16000000]);

        // Sesi berakhir sesudah berkas disimpan (token diterbitkan ulang): berkas dibuang di dalam pintu.
        $this->manager()->reissueLink($session, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->recorder()->addPhoto($session->id, $hash, $assets[0], VendorWorkPhotoKind::Before, $this->jpegUpload(), CarbonImmutable::now('UTC')))->reason);

        $this->assertSame(0, $this->storedPhotoFiles());
        $this->assertSame(0, DB::table('vendor_work_photos')->count());
        $this->assertSame($temps, $this->tempLeftovers(), 'Berkas sementara dibuang.');
        $this->assertSame($before['items'], $this->snapshot($order, $session)['items']);

        // Kontrol positif: sidik baru -> tersimpan, berkas ada, tidak ada berkas sementara.
        $this->addPhotoFor($session, $assets[0]);
        $this->assertSame(1, $this->storedPhotoFiles());
        $this->assertSame($temps, $this->tempLeftovers());
    }

    public function test_a11_a_stored_photo_row_matches_the_file_and_has_no_metadata(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        $this->startAsset($session, $assets[0]);

        $photo = $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::After, file: $this->jpegUpload(60, 30));

        $row = DB::table('vendor_work_photos')->where('id', $photo->id)->first();
        $item = $this->workItemRow($assets[0]);
        $this->assertSame($item->id, $row->vendor_work_item_id);
        $this->assertSame($session->id, $row->work_session_id);
        $this->assertSame('after', $row->kind);
        $this->assertTrue(VendorPhotoFiles::belongsToItem($row->path, $item->tenant_id, $item->purchase_order_id, $item->id));
        $disk = Storage::disk(VendorPhotoFiles::disk());
        $this->assertSame($disk->size($row->path), (int) $row->byte_size);
        $info = getimagesizefromstring($disk->get($row->path));
        $this->assertSame([60, 30, 'image/jpeg'], [$info[0], $info[1], $info['mime']]);
    }

    public function test_a20_a_continuing_session_finishes_what_the_earlier_session_started(): void
    {
        ['order' => $order, 'session' => $first, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($first, $assets[0]);
        $this->addPhotoFor($first, $assets[0], VendorWorkPhotoKind::Before);
        $this->manager()->close($first, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $second = $this->openSession($order, $this->poUser('inventaris'), 'SPK/001')->session;
        $this->assertNull($this->sessionRow($second)->first_work_at);

        // Sesi 1 sudah tertutup: tidak dapat menulis lagi.
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->addPhotoFor($first, $assets[0], VendorWorkPhotoKind::After))->reason);

        $this->addPhotoFor($second, $assets[0], VendorWorkPhotoKind::After);
        $this->finishAsset($second, $assets[0]);

        $row = $this->workItemRow($assets[0]);
        $this->assertSame($first->id, $row->started_work_session_id);
        $this->assertSame($second->id, $row->finished_work_session_id);
        $this->assertSame(['before' => $first->id, 'after' => $second->id], DB::table('vendor_work_photos')->where('vendor_work_item_id', $row->id)->orderByDesc('kind')->pluck('work_session_id', 'kind')->all(), 'before oleh sesi 1, after oleh sesi 2');
        $this->assertNull($this->sessionRow($second)->first_work_at, 'Foto dan Selesai tidak mengisi first_work_at (DA-13-3).');
    }

    public function test_the_lock_order_of_photo_and_finish_is_asset_order_row_work_item_then_session_last(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        $this->startAsset($session, $assets[1]);
        $this->addPhotoFor($session, $assets[1], VendorWorkPhotoKind::Before);
        $this->addPhotoFor($session, $assets[1], VendorWorkPhotoKind::After);
        $log = [];
        DB::listen(function (QueryExecuted $query) use (&$log): void {
            if (preg_match('/^select \* from "(assets|purchase_orders|purchase_order_items|vendor_work_items|work_sessions)" where "\1"\."id" = \? and "\1"\."tenant_id" = \? limit 1$/', $query->sql, $match) === 1) {
                $log[] = $match[1];
            }
        });
        // Entri pertama = bacaan sesi TANPA kunci di luar transaksi (id PO); sisanya urutan kunci, SATU aset/baris saja.
        $expected = ['work_sessions', 'assets', 'purchase_orders', 'purchase_order_items', 'vendor_work_items', 'work_sessions'];

        $this->addPhotoFor($session, $assets[1], VendorWorkPhotoKind::Before);
        $this->assertSame($expected, $log);

        $log = [];
        $this->finishAsset($session, $assets[1]);
        $this->assertSame($expected, $log);
    }

    public function test_the_presented_hash_never_appears_in_exception_traces_even_with_arguments_enabled(): void
    {
        // CI memakai php.ini produksi: argumen diabaikan DAN panjang string argumen 0 ("..."); keduanya dipaksa ke nilai bawaan PHP
        // supaya kontrol positif dan pemeriksaan awalan sidik tidak vakum.
        $previous = ini_set('zend.exception_ignore_args', '0');
        $previousLength = ini_set('zend.exception_string_param_max_len', '15');

        try {
            ['session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
            $this->startAsset($session, $assets[0]);
            $wrong = str_repeat('deadbeef', 8);
            $recorder = $this->recorder();
            $now = CarbonImmutable::now('UTC');
            $traces = [];

            foreach ([
                'start' => fn () => $recorder->start($session->id, $wrong, $assets[1], $now),
                'addPhoto' => fn () => $recorder->addPhoto($session->id, $wrong, $assets[0], VendorWorkPhotoKind::Before, $this->jpegUpload(), $now),
                'finish' => fn () => $recorder->finish($session->id, $wrong, $assets[0], [], $now),
            ] as $door => $call) {
                $e = $this->reasonOf($call);
                $this->assertSame('session_ended', $e->reason, $door);
                $traces[$door] = $e->getTraceAsString();
                // Kontrol positif: argumen non-rahasia (id sesi) MEMANG tampil di jejak, jadi ketiadaan sidik bukan karena argumen dibuang.
                $this->assertStringContainsString(substr($session->id, 0, 12), $traces[$door], $door);
                // getTraceAsString() memotong teks ke 15 karakter: periksa awalannya DAN argumen mentah di getTrace().
                $this->assertStringNotContainsString(substr($wrong, 0, 12), $traces[$door], $door);

                foreach ($e->getTrace() as $frame) {
                    foreach ($frame['args'] ?? [] as $argument) {
                        $this->assertNotSame($wrong, $argument, $door.' '.($frame['function'] ?? ''));
                    }
                }
            }

            // Frame pribadi (startLocked/lockTarget) memang ada di jejak: itulah yang dijaga #[SensitiveParameter].
            $this->assertStringContainsString('startLocked', $traces['start']);
            $this->assertStringContainsString('lockTarget', $traces['addPhoto']);
            $this->assertStringContainsString('lockTarget', $traces['finish']);
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
            ini_set('zend.exception_string_param_max_len', (string) $previousLength);
        }
    }

    public function test_a_session_of_another_order_than_the_locked_one_is_refused_by_photo_and_finish_without_rows_or_files(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        ['order' => $otherOrder, 'assets' => $otherAssets] = $this->vendorWorld(1);
        $this->readyToFinish($session, $assets[0]);
        // PO lain: aset dimulai lewat sesinya sendiri supaya baris kerja ada.
        $otherSession = WorkSession::query()->where('purchase_order_id', $otherOrder->id)->firstOrFail();
        $this->startAsset($otherSession, $otherAssets[0]);
        $probe = app(VendorWorkRecorderProbe::class);
        // Bacaan awal dipaksa menunjuk PO lain; sesi sendiri sah, tokennya benar, status PO mengizinkan.
        $probe->forceOrderId = $otherOrder->id;
        $rows = DB::table('vendor_work_photos')->count();
        $files = $this->storedPhotoFiles();
        $items = DB::table('vendor_work_items')->get()->map(fn (object $row): array => (array) $row)->all();
        $now = CarbonImmutable::now('UTC');

        $photo = $this->reasonOf(fn () => $probe->addPhoto($session->id, $this->hashOf($session), $otherAssets[0], VendorWorkPhotoKind::Before, $this->jpegUpload(), $now));
        $finish = $this->reasonOf(fn () => $probe->finish($session->id, $this->hashOf($session), $otherAssets[0], [], $now));

        $this->assertSame('session_ended', $photo->reason);
        $this->assertSame('session_ended', $finish->reason);
        $this->assertSame($rows, DB::table('vendor_work_photos')->count());
        $this->assertSame($files, $this->storedPhotoFiles(), 'Nol berkas baru.');
        $this->assertSame($items, DB::table('vendor_work_items')->get()->map(fn (object $row): array => (array) $row)->all());

        // Kontrol positif: tanpa paksaan, sesi menyelesaikan asetnya sendiri.
        $probe->forceOrderId = null;
        $probe->finish($session->id, $this->hashOf($session), $assets[0], [], $now);
        $this->assertNotNull($this->workItemRow($assets[0])->finished_at);
    }

    public function test_finish_rejects_loosely_typed_input_per_field_instead_of_casting(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        $this->readyToFinish($session, $assets[0]);
        $before = $this->snapshot($order, $session);

        foreach ([
            'is_unrepairable "1"' => [['is_unrepairable' => '1', 'urgent_note' => 'x'], ['is_unrepairable' => ['invalid_type']]],
            'is_unrepairable 1' => [['is_unrepairable' => 1, 'urgent_note' => 'x'], ['is_unrepairable' => ['invalid_type']]],
            'is_unrepairable "false"' => [['is_unrepairable' => 'false'], ['is_unrepairable' => ['invalid_type']]],
            'work_note array' => [['work_note' => ['a']], ['work_note' => ['invalid_type']]],
            'urgent_note angka' => [['is_unrepairable' => true, 'urgent_note' => 123], ['urgent_note' => ['invalid_type']]],
            'work_note true' => [['work_note' => true], ['work_note' => ['invalid_type']]],
        ] as $label => [$data, $errors]) {
            $e = $this->reasonOf(fn () => $this->finishAsset($session, $assets[0], $data));
            $this->assertSame(VendorWorkException::REASON_INVALID, $e->reason, $label);
            $this->assertEquals($errors, $e->errors, $label);
        }

        $this->assertSame($before, $this->snapshot($order, $session));

        // Kontrol positif: null dan bool asli sah.
        $this->finishAsset($session, $assets[0], ['work_note' => null, 'is_unrepairable' => false, 'urgent_note' => null]);
        $this->assertNotNull($this->workItemRow($assets[0])->finished_at);
    }
}
