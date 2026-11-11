<?php

namespace Tests\Feature\WorkSessions;

use Tests\TestCase;

/**
 * Checkpoint 6.7a (W23, penjaga statis; ADR-0013 butir 18, pelajaran M14c/M63) -- `where('purchase_order_id' ...)` atau
 * `where('open_purchase_order_id' ...)` yang bertemu `lockForUpdate()`/`sharedLock()` dalam satu pernyataan memasang
 * kunci rentang (gap lock) di indeks `ws_po_created_idx` / `ws_open_po_unique`, dan dua penulis untuk PO BERBEDA saling
 * menunggu atau deadlock. Penulis sesi wajib mencari id TANPA kunci lalu mengunci lewat kunci utama. Dipindai: seluruh
 * `app/Support/WorkSessions/*.php` dan `PurchaseOrderLifecycle.php` (yang memanggil penutup sesi). Penulis vendor 6.8 (`app/Support/VendorWork`) ikut dipindai sejak 6.8a (K8); penulis vendor lain di luar direktori yang dipindai WAJIB ditambahkan ke `sources()`. Pola mencakup `where`/`whereIn`/`firstWhere`/larik, kolom ber-prefiks tabel, dan rantai relasi `workSessions()`. Batas: rantai yang dipecah ke
 * variabel antara tidak terjaring; kunci urutan (sesi paling akhir) dibuktikan M110/M116, bukan penjaga ini.
 */
class WorkSessionLockPatternGuardTest extends TestCase
{
    private const COLUMN = '(?:work_sessions\.)?(?:open_)?purchase_order_id';

    /** where, whereIn, firstWhere, dengan kolom sebagai string atau elemen pertama array. */
    private const WHERE = '[wW]here(?:In)?\(\s*\[?\s*';

    /** where(kolom) lalu kunci, dan kunci lalu where(kolom), dalam satu pernyataan (sampai `;`). */
    public const FORBIDDEN_PATTERNS = [
        '/'.self::WHERE.'[\'"]'.self::COLUMN.'[\'"][^;]*?(?:lockForUpdate|sharedLock)\s*\(/s',
        '/(?:lockForUpdate|sharedLock)\s*\([^;]*?'.self::WHERE.'[\'"]'.self::COLUMN.'[\'"]/s',
        // Relasi `workSessions()` memasang where(purchase_order_id) sendiri: kunci pada rantai relasi = gap lock yang sama.
        '/workSessions\(\)[^;]*?(?:lockForUpdate|sharedLock)\s*\(/s',
    ];

    /**
     * @return array<string, string> nama berkas => kode tanpa komentar
     */
    private function sources(): array
    {
        $files = [...glob(app_path('Support/WorkSessions/*.php')), ...glob(app_path('Support/Portal/*.php')), ...glob(app_path('Support/VendorWork/*.php')), ...glob(app_path('Http/Middleware/Portal/*.php')), app_path('Support/PurchaseOrders/PurchaseOrderLifecycle.php')];
        $sources = [];

        foreach ($files as $file) {
            $sources[basename($file)] = $this->withoutComments((string) file_get_contents($file));
        }

        return $sources;
    }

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

    private function violates(string $code): bool
    {
        foreach (self::FORBIDDEN_PATTERNS as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                return true;
            }
        }

        return false;
    }

    public function test_no_work_session_writer_locks_a_row_through_a_purchase_order_column(): void
    {
        $sources = $this->sources();
        $this->assertArrayHasKey('WorkSessionManager.php', $sources, 'Pemindaian diam-diam kosong.');
        $this->assertArrayHasKey('PurchaseOrderLifecycle.php', $sources);
        $this->assertArrayHasKey('VendorWorkRecorder.php', $sources, 'Penulis vendor ikut dipindai (K8).');

        $violations = array_keys(array_filter($sources, fn (string $code): bool => $this->violates($code)));

        $this->assertSame([], $violations, 'Kunci lewat where(purchase_order_id|open_purchase_order_id) memasang gap lock (M14c/M63): cari id tanpa kunci, kunci lewat kunci utama. Berkas: '.implode(', ', $violations));
    }

    public function test_the_patterns_recognise_the_forbidden_chains_and_accept_the_allowed_ones(): void
    {
        $forbiddenA = "WorkSession::query()\n    ->where('open_purchase_order_id', \$id)\n    ->lockForUpdate()->first();";
        $forbiddenB = "WorkSession::query()->lockForUpdate()->where('purchase_order_id', \$id)->get();";
        $forbiddenC = "WorkSession::query()->where('purchase_order_id', \$id)->sharedLock()->first();";
        $allowedRead = "\$id = WorkSession::query()->where('open_purchase_order_id', \$orderId)->value('id');";
        $allowedLock = 'WorkSession::query()->lockForUpdate()->find($id);';
        $forbiddenIn = 'WorkSession::query()->whereIn("purchase_order_id", $ids)->lockForUpdate()->get();';
        $forbiddenArray = 'WorkSession::query()->where(["open_purchase_order_id" => $id])->lockForUpdate()->get();';
        $forbiddenQualified = 'WorkSession::query()->where("work_sessions.purchase_order_id", $id)->lockForUpdate()->get();';
        $forbiddenFirst = 'WorkSession::query()->firstWhere("open_purchase_order_id", $id);';
        $forbiddenRelation = '$order->workSessions()->lockForUpdate()->get();';
        $forbiddenRelationShared = '$order->workSessions()->sharedLock()->first();';

        $this->assertTrue($this->violates($forbiddenA));
        $this->assertTrue($this->violates($forbiddenB));
        $this->assertTrue($this->violates($forbiddenC));
        $this->assertTrue($this->violates($forbiddenIn));
        $this->assertTrue($this->violates($forbiddenArray));
        $this->assertTrue($this->violates($forbiddenQualified));
        $this->assertTrue($this->violates($forbiddenRelation));
        $this->assertTrue($this->violates($forbiddenRelationShared));
        // firstWhere sendiri tanpa kunci hanya bacaan: diizinkan.
        $this->assertFalse($this->violates($forbiddenFirst));
        $this->assertTrue($this->violates($forbiddenFirst.' $x->lockForUpdate();') === false, 'Pernyataan terpisah tidak tergabung.');
        $this->assertTrue($this->violates('WorkSession::query()->firstWhere("open_purchase_order_id", $id)->lockForUpdate();'));
        $this->assertFalse($this->violates($allowedRead));
        $this->assertFalse($this->violates($allowedLock));
        $this->assertFalse($this->violates($allowedRead."\n".$allowedLock), 'Pernyataan terpisah (;) tidak boleh tergabung.');
    }
}
