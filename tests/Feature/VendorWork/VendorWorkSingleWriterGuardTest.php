<?php

namespace Tests\Feature\VendorWork;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.8a (penjaga statis K7, K8 sisi pekerjaan vendor, K9, K10; ADR-0013 butir 18, G-325):
 *  - K7: `VendorWorkRecorder` SATU-SATUNYA penulis `vendor_work_items` dan `vendor_work_photos` di `app/` (pembuatan model,
 *    `DB::table`, `VendorWorkItem::unlocking`, relasi `photos()->create`, dan pada berkas yang menyebut `VendorWork*`: ubah/hapus
 *    langsung dan `saveQuietly`/`withoutEvents`). Dipindai kode TANPA komentar. Pabrik di `database/factories` dan dunia uji
 *    di `tests/` memang di luar `app/`.
 *  - K8: setiap `lockForUpdate`/`sharedLock` di `app/Support/VendorWork` WAJIB langsung diikuti `find`/`findOrFail` (kunci utama);
 *    kunci lewat `where(...)` adalah kunci rentang/gap (M14c/M63). Perluasan `WorkSessionLockPatternGuardTest` ke direktori ini
 *    ada di berkas itu.
 *  - K9: tanpa `dispatch(`, `Bus::`, `temporaryUrl(`, `Storage::url(` di `app/Support/VendorWork` (tanpa antrean, DA-6.8-3; foto
 *    tidak pernah URL publik atau sementara).
 *  - K10: `markInProgressByWorkSession` hanya didefinisikan di `PurchaseOrderLifecycle` dan hanya dipanggil `VendorWorkRecorder`.
 * Batas: pemindaian teks; rantai dinamis (nama kelas dari variabel) tidak terjaring dan ditutup lewat review.
 */
class VendorWorkSingleWriterGuardTest extends TestCase
{
    /** Satu-satunya penulis, dikenali lewat jalur relatif LENGKAP (bukan basename). */
    private const RECORDER = 'Support/VendorWork/VendorWorkRecorder.php';

    private const LIFECYCLE = 'Support/PurchaseOrders/PurchaseOrderLifecycle.php';

    private const MODEL_WRITES = [
        '/\bnew\s+(?:\\\\?[A-Za-z_]\w*\\\\)*VendorWork(?:Item|Photo)\b/',
        '/\bVendorWork(?:Item|Photo)::(?:create|forceCreate|insert|insertGetId|upsert|firstOrCreate|updateOrCreate)\s*\(/',
        '/DB::table\(\s*[\'"]vendor_work_(?:items|photos)[\'"]/',
        '/\bVendorWorkItem::unlocking\s*\(/',
        '/\bphotos\(\)\s*->\s*(?:create|forceCreate|createMany|createQuietly|save|saveMany|firstOrCreate|updateOrCreate)\s*\(/',
        '/\bvendorWorkItem\(\)\s*->\s*(?:create|forceCreate|createMany|createQuietly|save|saveMany|firstOrCreate|updateOrCreate)\s*\(/',
    ];

    private const MENTIONING_WRITES = [
        '/->(?:update|insert|insertGetId|create|createMany|createQuietly|forceCreate|saveQuietly|deleteQuietly|delete|forceDelete)\s*\(/',
        '/\bwithoutEvents\s*\(/',
    ];

    private const KICKED_OFF_WORK = [
        '/\bdispatch\s*\(/',
        '/\bBus::/',
        '/->temporaryUrl\s*\(/',
        '/\bStorage::url\s*\(/',
    ];

    private function withoutComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    /**
     * @return list<string> pola yang dilanggar
     */
    private function writeViolations(string $code): array
    {
        $hits = [];

        foreach (self::MODEL_WRITES as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = $pattern;
            }
        }

        if (preg_match('/\bVendorWork(?:Item|Photo)\b/', $code) === 1) {
            foreach (self::MENTIONING_WRITES as $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $hits[] = $pattern;
                }
            }
        }

        return $hits;
    }

    /**
     * `lockForUpdate`/`sharedLock` yang TIDAK langsung diikuti `find`/`findOrFail`: kunci lewat kolom (kunci rentang).
     */
    private function rangeLockViolation(string $code): bool
    {
        return preg_match('/(?:lockForUpdate|sharedLock)\s*\(\s*\)(?!\s*->\s*(?:find|findOrFail)\s*\()/', $code) === 1;
    }

    /**
     * @return array<string, string> jalur relatif => kode tanpa komentar
     */
    private function appSources(): array
    {
        $sources = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() === 'php') {
                $sources[str_replace('\\', '/', $file->getRelativePathname())] = $this->withoutComments((string) file_get_contents($file->getPathname()));
            }
        }

        return $sources;
    }

    public function test_k7_only_the_vendor_work_recorder_writes_the_vendor_work_tables(): void
    {
        $sources = $this->appSources();
        $violations = [];

        foreach ($sources as $name => $code) {
            if ($name === self::RECORDER) {
                continue;
            }

            $hits = $this->writeViolations($code);

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertArrayHasKey(self::RECORDER, $sources, 'Pemindaian diam-diam melewatkan penulis.');
        $this->assertArrayHasKey('Models/VendorWorkItem.php', $sources);
        $this->assertArrayHasKey('Models/VendorWorkPhoto.php', $sources);
        $this->assertSame([], $violations, 'Hanya VendorWorkRecorder yang boleh menulis vendor_work_items/vendor_work_photos: '.json_encode($violations));
    }

    public function test_k7_the_recorder_itself_does_write_so_the_scan_is_not_vacuous(): void
    {
        $this->assertNotSame([], $this->writeViolations($this->appSources()[self::RECORDER]), 'Penulis resmi harus terdeteksi oleh pola yang sama (kontrol positif).');
    }

    public function test_k7_the_patterns_recognise_each_forbidden_form(): void
    {
        foreach ([
            'new VendorWorkItem([]);',
            'new VendorWorkPhoto([]);',
            'new \App\Models\VendorWorkItem([]);',
            'return new App\Models\VendorWorkPhoto();',
            'VendorWorkItem::create([]);',
            'VendorWorkPhoto::forceCreate([]);',
            'VendorWorkItem::insert([]);',
            "DB::table('vendor_work_items')->insert([]);",
            'DB::table("vendor_work_photos")->delete();',
            'VendorWorkItem::unlocking(["finished_at"], fn () => 1);',
            '$item->photos()->create([]);',
            '$row->vendorWorkItem()->create([]);',
            '$q = VendorWorkItem::query(); $q->update([]);',
            '$x = VendorWorkItem::query()->first(); $x->saveQuietly();',
            '$x = VendorWorkPhoto::query()->first(); $x->delete();',
            'VendorWorkItem::withoutEvents(fn () => 1);',
        ] as $code) {
            $this->assertNotSame([], $this->writeViolations($code), $code);
        }

        foreach ([
            '$s = VendorWorkItem::query()->find($id);',
            '$other->update([]);',
            "DB::table('assets')->insert([]);",
            '$item->photos()->count();',
        ] as $code) {
            $this->assertSame([], $this->writeViolations($code), $code);
        }
    }

    public function test_k8_vendor_work_locks_only_through_the_primary_key(): void
    {
        $locking = 0;
        $violations = [];

        foreach (glob(app_path('Support/VendorWork/*.php')) as $file) {
            $code = $this->withoutComments((string) file_get_contents($file));
            $locking += preg_match_all('/lockForUpdate|sharedLock/', $code);

            if ($this->rangeLockViolation($code)) {
                $violations[] = basename($file);
            }
        }

        $this->assertGreaterThan(0, $locking, 'Pemindaian diam-diam kosong: penulis vendor harus mengunci.');
        $this->assertSame([], $violations, 'Kunci vendor harus lewat kunci utama (find/findOrFail), bukan kolom: '.implode(', ', $violations));
    }

    public function test_k8_the_range_lock_pattern_recognises_forbidden_and_accepts_allowed_chains(): void
    {
        $this->assertTrue($this->rangeLockViolation("VendorWorkItem::query()->where('purchase_order_item_id', \$id)->lockForUpdate()->first();"));
        $this->assertTrue($this->rangeLockViolation('WorkSession::query()->lockForUpdate()->where("x", 1)->get();'));
        $this->assertTrue($this->rangeLockViolation('PurchaseOrderItem::query()->whereKey($id)->sharedLock()->first();'));
        $this->assertTrue($this->rangeLockViolation('Asset::query()->lockForUpdate()->get();'));
        $this->assertFalse($this->rangeLockViolation('Asset::query()->lockForUpdate()->find($id);'));
        $this->assertFalse($this->rangeLockViolation("WorkSession::query()->lockForUpdate()\n    ->findOrFail(\$id);"));
        $this->assertFalse($this->rangeLockViolation('$x = VendorWorkItem::query()->where("a", 1)->value("id");'));
    }

    public function test_k9_no_queue_dispatch_or_temporary_or_public_urls_in_vendor_work(): void
    {
        $scanned = 0;
        $violations = [];

        foreach (glob(app_path('Support/VendorWork/*.php')) as $file) {
            $scanned++;
            $code = $this->withoutComments((string) file_get_contents($file));

            foreach (self::KICKED_OFF_WORK as $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $violations[basename($file)][] = $pattern;
                }
            }
        }

        $this->assertGreaterThan(0, $scanned);
        $this->assertSame([], $violations);

        foreach (['dispatch(new Job);', 'Bus::chain([]);', '$disk->temporaryUrl($p, now());', 'Storage::url($p);'] as $code) {
            $hit = false;

            foreach (self::KICKED_OFF_WORK as $pattern) {
                $hit = $hit || preg_match($pattern, $code) === 1;
            }

            $this->assertTrue($hit, $code);
        }
    }

    public function test_k10_the_in_progress_door_is_defined_in_the_lifecycle_and_called_only_by_the_recorder(): void
    {
        $definitions = [];
        $callers = [];

        foreach ($this->appSources() as $name => $code) {
            if (preg_match('/function\s+markInProgressByWorkSession\s*\(/', $code) === 1) {
                $definitions[] = $name;
            }

            if (preg_match('/(?:->|::)\s*markInProgressByWorkSession\s*\(/', $code) === 1) {
                $callers[] = $name;
            }
        }

        $this->assertSame([self::LIFECYCLE], $definitions);
        $this->assertSame([self::RECORDER], $callers);
        $this->assertSame(1, preg_match('/(?:->|::)\s*markInProgressByWorkSession\s*\(/', '$this->lifecycle->markInProgressByWorkSession($o, $s);'), 'Kontrol positif pola pemanggil.');
        $this->assertSame(1, preg_match('/function\s+markInProgressByWorkSession\s*\(/', 'public function markInProgressByWorkSession(PurchaseOrder $o)'), 'Kontrol positif pola definisi.');
    }
}
