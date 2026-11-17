<?php

namespace Tests\Feature\WorkSessions;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.7a (W23, penjaga statis; ADR-0013 butir 18, pelajaran M14c/M63) -- `where('purchase_order_id' ...)` atau
 * `where('open_purchase_order_id' ...)` yang bertemu `lockForUpdate()`/`sharedLock()` dalam satu pernyataan memasang
 * kunci rentang (gap lock) di indeks `ws_po_created_idx` / `ws_open_po_unique`, dan dua penulis untuk PO BERBEDA saling
 * menunggu atau deadlock. Penulis sesi wajib mencari id TANPA kunci lalu mengunci lewat kunci utama. Dipindai: seluruh
 * `app/Support/WorkSessions/*.php` dan `PurchaseOrderLifecycle.php` (yang memanggil penutup sesi). Penulis vendor 6.8 (`app/Support/VendorWork`) ikut dipindai sejak 6.8a (K8); penulis vendor lain di luar direktori yang dipindai WAJIB ditambahkan ke `sources()`. Pola mencakup `where`/`whereIn`/`firstWhere`/larik, kolom ber-prefiks tabel, dan rantai relasi `workSessions()`. Batas: rantai yang dipecah ke
 * variabel antara tidak terjaring; kunci urutan (sesi paling akhir) dibuktikan M110/M116, bukan penjaga ini.
 *
 * Checkpoint 6.9a (K16): direktori pemutus usulan status vendor (`app/Support/VendorProposals`, pemutus = `VendorProposalDecider`) dipindai
 * terpisah dengan kolom `asset_id` / `pending_asset_id` / `purchase_order_id` / `vendor_work_item_id` (pola sama: dilarang `where(kolom)` yang
 * bertemu kunci dalam satu pernyataan; pemutus mengunci aset dan usulan lewat KUNCI UTAMA, `find`). Direktori itu baru ada saat pemutus ditulis
 * (tahap 2 6.9a); sampai saat itu hanya pengenalan pola yang diuji, dan `VendorProposalSingleWriterGuardTest` (K14) menjaga namanya.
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
        // K16+ (6.9b-2): relasi `PurchaseOrder::statusProposals()` memasang where(purchase_order_id) sendiri: kunci pada rantai relasi = gap lock yang sama.
        '/statusProposals\(\)[^;]*?(?:lockForUpdate|sharedLock)\s*\(/s',
    ];

    /** Kolom usulan status vendor (K16, 6.9a): aset, slot usulan menunggu, PO, baris kerja; boleh ber-prefiks tabel. */
    private const PROPOSAL_COLUMN = '(?:(?:assets|vendor_status_proposals|follow_up_items|purchase_order_items|vendor_work_items)\.)?(?:pending_asset_id|asset_id|purchase_order_id|vendor_work_item_id)';

    /** Direktori pemutus usulan, relatif terhadap `app/`. */
    public const PROPOSAL_DIRECTORY = 'Support/VendorProposals';

    /**
     * @return list<string>
     */
    private function proposalPatterns(): array
    {
        return [
            '/'.self::WHERE.'[\'"]'.self::PROPOSAL_COLUMN.'[\'"][^;]*?(?:lockForUpdate|sharedLock)\s*\(/s',
            '/(?:lockForUpdate|sharedLock)\s*\([^;]*?'.self::WHERE.'[\'"]'.self::PROPOSAL_COLUMN.'[\'"]/s',
            // K16+ (6.9b-2): rantai relasi `statusProposals()`.
            '/statusProposals\(\)[^;]*?(?:lockForUpdate|sharedLock)\s*\(/s',
        ];
    }

    private function violatesProposalRules(string $code): bool
    {
        foreach ($this->proposalPatterns() as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                return true;
            }
        }

        return $this->rangeLockViolation($code);
    }

    /**
     * `lockForUpdate`/`sharedLock` yang TIDAK langsung diikuti `find`/`findOrFail` (kunci lewat kolom = kunci rentang); aturan yang
     * sama dengan `VendorWorkSingleWriterGuardTest` (K8), diterapkan ke direktori pemutus usulan.
     */
    private function rangeLockViolation(string $code): bool
    {
        return preg_match('/(?:lockForUpdate|sharedLock)\s*\(\s*\)(?!\s*->\s*(?:find|findOrFail)\s*\()/', $code) === 1;
    }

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
        $forbiddenProposalsRelation = '$order->statusProposals()->lockForUpdate()->get();';
        $forbiddenProposalsRelationShared = '$order->statusProposals()->where("decision", "menunggu")->sharedLock()->get();';
        $allowedProposalsRelation = '$n = $order->statusProposals()->count();';
        $this->assertTrue($this->violates($forbiddenProposalsRelation));
        $this->assertTrue($this->violates($forbiddenProposalsRelationShared));
        $this->assertFalse($this->violates($allowedProposalsRelation));
        $this->assertTrue($this->violatesProposalRules($forbiddenProposalsRelation));
        $this->assertTrue($this->violatesProposalRules($forbiddenProposalsRelationShared));
        $this->assertFalse($this->violatesProposalRules($allowedProposalsRelation));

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

    public function test_k16_no_vendor_proposal_decider_locks_a_row_through_an_asset_slot_order_or_work_item_column(): void
    {
        $violations = [];
        $locking = 0;
        $files = glob(app_path(self::PROPOSAL_DIRECTORY.'/*.php')) ?: [];

        foreach ($files as $file) {
            $code = $this->withoutComments((string) file_get_contents($file));
            $locking += preg_match_all('/lockForUpdate|sharedLock/', $code);

            if ($this->violatesProposalRules($code)) {
                $violations[] = basename($file);
            }
        }

        $this->assertContains('VendorProposalDecider.php', array_map('basename', $files), 'Pemindaian diam-diam kosong: pemutus harus ada di direktori yang dipindai.');
        $this->assertGreaterThan(0, $locking, 'Pemindaian diam-diam kosong: pemutus harus mengunci.');
        $this->assertSame([], $violations, 'Pemutus mengunci aset lalu usulan lewat kunci utama (find), bukan where(asset_id|pending_asset_id|purchase_order_id|vendor_work_item_id): '.implode(', ', $violations));
    }

    /**
     * K16++ (6.9b-2, MINOR-1): relasi `statusProposals()` yang bertemu kunci dalam satu pernyataan dilarang di SELURUH `app/`,
     * bukan hanya direktori yang dipindai di atas.
     */
    public function test_k16_no_file_in_app_locks_through_the_status_proposals_relation(): void
    {
        $pattern = '/statusProposals\(\)[^;]*?(?:lockForUpdate|sharedLock)\s*\(/s';
        $violations = [];
        $scanned = 0;

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $scanned++;

            if (preg_match($pattern, $this->withoutComments((string) file_get_contents($file->getPathname()))) === 1) {
                $violations[] = str_replace(chr(92), '/', $file->getRelativePathname());
            }
        }

        $this->assertGreaterThan(100, $scanned, 'Pemindaian diam-diam kosong.');
        $this->assertSame([], $violations, 'Kunci lewat relasi statusProposals() memasang gap lock: '.implode(', ', $violations));
        $this->assertSame(1, preg_match($pattern, '$o->statusProposals()->where("x", 1)->lockForUpdate()->get();'), 'Kontrol positif.');
        $this->assertSame(0, preg_match($pattern, '$n = $o->statusProposals()->count(); $x->lockForUpdate();'), 'Pernyataan terpisah tidak tergabung.');
    }

    public function test_k16_the_proposal_patterns_recognise_the_forbidden_chains_and_accept_the_allowed_ones(): void
    {
        $forbidden = [
            "VendorStatusProposal::query()\n    ->where('asset_id', \$id)\n    ->lockForUpdate()->first();",
            "VendorStatusProposal::query()->lockForUpdate()->where('pending_asset_id', \$id)->get();",
            "VendorStatusProposal::query()->where('pending_asset_id', \$id)->sharedLock()->first();",
            'VendorStatusProposal::query()->whereIn("purchase_order_id", $ids)->lockForUpdate()->get();',
            'VendorStatusProposal::query()->where(["vendor_work_item_id" => $id])->lockForUpdate()->get();',
            'VendorStatusProposal::query()->where("vendor_status_proposals.asset_id", $id)->lockForUpdate()->get();',
            'FollowUpItem::query()->where("follow_up_items.asset_id", $id)->sharedLock()->first();',
            "Asset::query()->where('id', 1)->lockForUpdate()->first(); VendorStatusProposal::query()->where('asset_id', \$a)->lockForUpdate()->first();",
        ];
        $forbidden[] = 'VendorStatusProposal::query()->lockForUpdate()->get();';
        $forbidden[] = 'Asset::query()->sharedLock()->first();';
        $forbidden[] = 'VendorStatusProposal::query()->whereKey($id)->lockForUpdate()->first();';
        $allowed = [
            'VendorStatusProposal::query()->lockForUpdate()
    ->findOrFail($id);',
            "\$id = VendorStatusProposal::query()->where('pending_asset_id', \$assetId)->value('id');",
            'VendorStatusProposal::query()->lockForUpdate()->find($id);',
            'Asset::query()->lockForUpdate()->findOrFail($id);',
            "\$x = VendorStatusProposal::query()->where('asset_id', 1)->first();\n\$y = VendorStatusProposal::query()->lockForUpdate()->find(\$id);",
        ];

        foreach ($forbidden as $code) {
            $this->assertTrue($this->violatesProposalRules($code), $code);
        }

        foreach ($allowed as $code) {
            $this->assertFalse($this->violatesProposalRules($code), $code);
        }
    }
}
