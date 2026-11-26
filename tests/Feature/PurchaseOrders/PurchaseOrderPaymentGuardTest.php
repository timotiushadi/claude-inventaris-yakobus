<?php

namespace Tests\Feature\PurchaseOrders;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.11c, penjaga statis K28 sampai K31 (pola K24 sampai K27: kode TANPA komentar, kontrol positif dari fixture
 * `tests/Fixtures/PaymentGuards/*.txt` untuk SETIAP bentuk terlarang, kontrol negatif `clean.txt`):
 *  - K28: baris `purchase_order_payments` hanya dibuat oleh `PurchaseOrderPaymentRecorder`; menulis lewat relasi (`payments()`, `voidedBy()`,
 *    `voids()`) dilarang di semua berkas; tabel tidak disentuh `DB::table()`;
 *  - K29: aritmetika uang di kode PO tanpa float, `round`, `number_format`, `SUM` SQL, atau `bc*`; literal status pembayaran hanya di enum;
 *    `evaluate(`/`evaluateEntries(` hanya dipanggil dari berkas terdaftar; `paidTotal(` hanya pada entri dari pemuat tunggal `entriesFor(`
 *    (relasi `->payments` dan `get()` langsung atas model pembayaran dilarang di luar pemuat);
 *  - K30: direktori penulis pembayaran hanya mengunci lewat kunci utama (`lockForUpdate()->findOrFail(`), kunci pertama = PO, tanpa
 *    `sharedLock`, tanpa kunci aset, dan hook model tanpa kunci apa pun;
 *  - K31: `storePayment(` hanya dipanggil penulis.
 * BATAS: pemindaian hanya `app/`; nama kolom/tabel dinamis dan `saveQuietly`/`DB::table()` lewat variabel ditutup lewat review.
 */
class PurchaseOrderPaymentGuardTest extends TestCase
{
    private const RECORDER = 'Support/PurchaseOrders/Payments/PurchaseOrderPaymentRecorder.php';

    private const STATE = 'Support/PurchaseOrders/Payments/PurchaseOrderPaymentState.php';

    private const PAYLOAD = 'Support/PurchaseOrders/Payments/PurchaseOrderPaymentPayload.php';

    private const MODEL = 'Models/PurchaseOrderPayment.php';

    private const ENUM = 'Enums/PurchaseOrderPaymentStatus.php';

    private const FILES = 'Support/PurchaseOrders/PurchaseOrderFiles.php';

    /** Berkas yang boleh memanggil `evaluate(`/`evaluateEntries(` (6.11d: SATU payload, dipakai tab Detail PO, header G06, dan Daftar PO). */
    private const EVALUATE_CALLERS = [self::STATE, self::PAYLOAD];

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

    /**
     * @return list<string> baris fixture (tanpa baris komentar)
     */
    private function fixtureLines(string $name): array
    {
        $lines = file(base_path('tests/Fixtures/PaymentGuards/'.$name.'.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertNotFalse($lines);

        return array_values(array_filter($lines, fn (string $line): bool => ! str_starts_with($line, '//')));
    }

    /**
     * @return list<string>
     */
    private function writerHits(string $code, bool $classContext): array
    {
        $hits = [];
        $checks = [
            'static-create' => '/PurchaseOrderPayment::(?:create|forceCreate|make|insert|firstOrCreate|updateOrCreate|upsert)\s*\(/',
            'query-create' => '/PurchaseOrderPayment::query\(\)\s*->\s*(?:create|forceCreate|make|insert|firstOrCreate|updateOrCreate|upsert)\s*\(/',
            'new-instance' => '/new\s+PurchaseOrderPayment\b/',
            'relation-write' => '/->\s*(?:payments|voidedBy|voids)\s*\(\s*\)\s*->\s*(?:create|createMany|save|saveMany|update|delete|insert|forceCreate|firstOrCreate|updateOrCreate|associate|dissociate|make|increment|decrement)\s*\(/',
            'raw-table' => '/DB::table\(\s*[\'"]purchase_order_payments/',
        ];

        if ($classContext) {
            $checks['fill-or-replicate'] = '/->\s*(?:replicate|forceFill)\s*\(/';
        }

        foreach ($checks as $label => $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = $label;
            }
        }

        return $hits;
    }

    /**
     * @return list<string>
     */
    private function moneyHits(string $code): array
    {
        $hits = [];
        $checks = [
            'float-cast' => '/\(\s*float\s*\)/',
            'floatval' => '/\bfloatval\s*\(/',
            'round' => '/(?<![A-Za-z0-9_])round\s*\(/',
            'number_format' => '/\bnumber_format\s*\(/',
            'sum-method' => '/->\s*sum\s*\(/',
            'withSum' => '/\bwithSum\s*\(/',
            'selectRaw-sum' => '/selectRaw\(\s*[\'"]\s*sum/i',
            'sql-SUM' => '/\bSUM\s*\(/',
            'bc-math' => '/\bbc(?:add|sub|mul|div|comp|mod|pow)\s*\(/',
            'array-sum' => '/\barray_sum\s*\(/',
            'floor' => '/(?<![A-Za-z0-9_])floor\s*\(/',
            'ceil' => '/(?<![A-Za-z0-9_])ceil\s*\(/',
            'raw-sql-sum' => '/(?:DB::raw|selectRaw|havingRaw|orderByRaw|whereRaw|DB::select|DB::statement)\s*\([^;]*?\bsum\s*\(/is',
        ];

        foreach ($checks as $label => $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = $label;
            }
        }

        return $hits;
    }

    /**
     * @return list<string>
     */
    private function statusLiteralHits(string $code): array
    {
        return preg_match('/[\'"](?:lunas|dibayar_sebagian|belum_dibayar)[\'"]/', $code) === 1 ? ['status-literal'] : [];
    }

    /**
     * @return list<string>
     */
    private function evaluateCallHits(string $code): array
    {
        return preg_match('/PurchaseOrderPaymentState::(?:evaluate|evaluateEntries)\s*\(/', $code) === 1 ? ['evaluate-call'] : [];
    }

    /**
     * @return list<string>
     */
    private function paidTotalHits(string $code): array
    {
        $hits = [];

        if (preg_match('/->\s*payments\b/', $code) === 1) {
            $hits[] = 'payments-relation';
        }

        if (preg_match('/PurchaseOrderPayment::query\(\)(?:(?!;).)*?->\s*(?:get|pluck|cursor|lazy)\s*\(/s', $code) === 1 || preg_match('/PurchaseOrderPayment::all\s*\(/', $code) === 1) {
            $hits[] = 'direct-read';
        }

        // Pemuat sah: satu per layar (6.11d, D5): penulis `entriesFor`, tab `displayEntriesFor`, Daftar PO `entriesForOrders`.
        if (preg_match('/\b(?:paidTotal|evaluateEntries)\s*\(/', $code) === 1 && preg_match('/PurchaseOrderPaymentState::(?:entriesFor|displayEntriesFor|entriesForOrders)\s*\(/', $code) !== 1) {
            $hits[] = 'paid-total-without-loader';
        }

        return $hits;
    }

    /**
     * @return list<string>
     */
    private function lockHits(string $code): array
    {
        $hits = [];

        if (preg_match('/->\s*where\s*\([^;]*?\)\s*->\s*lockForUpdate/s', $code) === 1) {
            $hits[] = 'where-lock';
        }

        if (preg_match('/\bsharedLock\s*\(|lockForShare\s*\(/', $code) === 1) {
            $hits[] = 'shared-lock';
        }

        if (preg_match('/lockForUpdate\(\)(?!\s*->\s*find(?:OrFail)?\()/', $code) === 1) {
            $hits[] = 'lock-without-find';
        }

        if (preg_match('/\w+::\s*lockForUpdate\s*\(/', $code) === 1) {
            $hits[] = 'static-lock';
        }

        if (preg_match('/DB::table\([^)]*\)(?:(?!;).)*?->\s*lockForUpdate/s', $code) === 1) {
            $hits[] = 'raw-table-lock';
        }

        if (preg_match_all('/(\w+)::query\(\)\s*->\s*lockForUpdate/', $code, $matches) > 0 && array_diff($matches[1], ['PurchaseOrder', 'PurchaseOrderPayment']) !== []) {
            $hits[] = 'foreign-lock';
        }

        return $hits;
    }

    public function test_k28_only_the_recorder_creates_payment_rows_and_no_file_writes_through_the_relations(): void
    {
        $sources = $this->appSources();
        $this->assertArrayHasKey(self::RECORDER, $sources);
        $this->assertArrayHasKey(self::MODEL, $sources);
        $violations = [];

        foreach ($sources as $name => $code) {
            $hits = $this->writerHits($code, str_contains($code, 'PurchaseOrderPayment'));

            if ($name === self::RECORDER) {
                // Pencipta resmi: hanya bentuk `::create(`; menulis lewat relasi atau tabel mentah tetap terlarang.
                $hits = array_values(array_diff($hits, ['static-create']));
            }

            if ($name === self::MODEL) {
                $hits = array_values(array_diff($hits, ['raw-table']));
            }

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertSame(2, preg_match_all('/PurchaseOrderPayment::create\s*\(/', $sources[self::RECORDER]), 'Kontrol positif: penulis membuat baris pembayaran dan pembatalan lewat create().');
        $this->assertSame([], $violations, 'Hanya PurchaseOrderPaymentRecorder membuat baris pembayaran: '.json_encode($violations));
    }

    public function test_k28_the_patterns_flag_every_forbidden_form_and_spare_clean_code(): void
    {
        foreach ($this->fixtureLines('writer-violations') as $line) {
            $this->assertNotSame([], $this->writerHits($line, true), $line);
        }

        foreach ($this->fixtureLines('clean') as $line) {
            $this->assertSame([], $this->writerHits($line, true), $line);
        }

        $this->assertSame([], $this->writerHits($this->withoutComments("<?php\n// PurchaseOrderPayment::create(\$x);\n"), true), 'Komentar diabaikan.');
    }

    public function test_k29_money_code_uses_no_float_rounding_sql_sum_or_bc_math(): void
    {
        $sources = $this->appSources();
        $scope = array_filter(array_keys($sources), fn (string $name): bool => str_starts_with($name, 'Support/PurchaseOrders/')
            || in_array($name, ['Http/Controllers/PurchaseOrders/PurchaseOrderPaymentController.php', self::MODEL, 'Exceptions/PurchaseOrderPaymentException.php', self::ENUM], true));
        $this->assertContains(self::STATE, $scope);
        $this->assertContains('Support/PurchaseOrders/PurchaseOrderRules.php', $scope);
        $violations = [];

        foreach ($scope as $name) {
            $hits = $this->moneyHits($sources[$name]);

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertSame([], $violations, 'Aritmetika uang tanpa float, round, number_format, SUM, atau bc*: '.json_encode($violations));
    }

    public function test_k29_status_literals_live_only_in_the_enum_and_evaluate_is_called_only_from_registered_files(): void
    {
        $sources = $this->appSources();
        $this->assertSame(3, preg_match_all('/[\'"](?:lunas|dibayar_sebagian|belum_dibayar)[\'"]/', $sources[self::ENUM]), 'Kontrol positif: enum memuat tiga literal.');
        $literals = [];
        $callers = [];

        foreach ($sources as $name => $code) {
            if ($name !== self::ENUM && $this->statusLiteralHits($code) !== []) {
                $literals[] = $name;
            }

            if ($this->evaluateCallHits($code) !== [] && ! in_array($name, self::EVALUATE_CALLERS, true)) {
                $callers[] = $name;
            }
        }

        $this->assertSame([], $literals, 'Literal status pembayaran hanya di enum: '.json_encode($literals));
        $this->assertSame([], $callers, 'evaluate() hanya dipanggil dari berkas terdaftar (6.11d mendaftarkan payload): '.json_encode($callers));
    }

    public function test_k29_paid_total_only_receives_entries_from_the_single_loader(): void
    {
        $sources = $this->appSources();
        $violations = [];
        $callers = [];

        foreach ($sources as $name => $code) {
            if ($name === self::STATE) {
                continue;
            }

            $hits = $this->paidTotalHits($code);

            if ($hits !== []) {
                $violations[$name] = $hits;
            }

            if (preg_match('/::\s*(?:paidTotal|evaluateEntries)\s*\(/', $code) === 1) {
                $callers[] = $name;
            }
        }

        $this->assertContains(self::RECORDER, $callers, 'Kontrol positif: penulis memanggil paidTotal() atas entri dari pemuat.');
        $this->assertContains(self::PAYLOAD, $callers, 'Kontrol positif (6.11d): payload layar memanggil rumus atas entri dari pemuat.');
        $this->assertSame(1, preg_match('/PurchaseOrderPaymentState::displayEntriesFor\s*\(/', $sources[self::PAYLOAD]), 'Payload tab memuat lewat displayEntriesFor.');
        $this->assertSame(1, preg_match('/PurchaseOrderPaymentState::entriesForOrders\s*\(/', $sources[self::PAYLOAD]), 'Payload Daftar PO memuat lewat entriesForOrders.');
        $this->assertSame([], $violations, 'Entri pembayaran hanya dimuat lewat PurchaseOrderPaymentState::entriesFor(): '.json_encode($violations));
    }

    public function test_k29_the_patterns_flag_every_forbidden_form_and_spare_clean_code(): void
    {
        foreach ($this->fixtureLines('money-violations') as $line) {
            $this->assertNotSame([], [...$this->moneyHits($line), ...$this->statusLiteralHits($line), ...$this->evaluateCallHits($line)], $line);
        }

        $this->assertContains('array-sum', $this->moneyHits('$t = array_sum($a);'));
        $this->assertContains('floor', $this->moneyHits('$t = floor($a);'));
        $this->assertContains('ceil', $this->moneyHits('$t = ceil($a);'));
        $this->assertContains('raw-sql-sum', $this->moneyHits("\$t = DB::table('x')->select(DB::raw('sum(amount) as t'))->value('t');"));
        $this->assertContains('raw-sql-sum', $this->moneyHits("\$q->orderByRaw('Sum(amount)');"));
        $this->assertSame([], $this->moneyHits('$t = PurchaseOrderRules::sumTotals($a); $f = floor_plan($b);'), 'sumTotals dan nama mirip tidak dituduh.');

        foreach ($this->fixtureLines('paid-total-violations') as $line) {
            $this->assertNotSame([], $this->paidTotalHits($line), $line);
        }

        foreach ($this->fixtureLines('clean') as $line) {
            $this->assertSame([], [...$this->moneyHits($line), ...$this->statusLiteralHits($line), ...$this->evaluateCallHits($line), ...$this->paidTotalHits($line)], $line);
        }
    }

    public function test_k30_the_payment_writers_lock_only_by_primary_key_and_the_order_first(): void
    {
        $sources = $this->appSources();
        $directory = array_filter(array_keys($sources), fn (string $name): bool => str_starts_with($name, 'Support/PurchaseOrders/Payments/'));
        $this->assertContains(self::RECORDER, $directory);
        $violations = [];

        foreach ($directory as $name) {
            $hits = $this->lockHits($sources[$name]);

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertSame([], $violations, 'Hanya kunci utama atas PO atau baris pembayaran: '.json_encode($violations));
        $this->assertSame(0, preg_match('/lockForUpdate|sharedLock|lockForShare/', $sources[self::MODEL]), 'Hook model tidak mengunci apa pun.');

        $recorder = $sources[self::RECORDER];
        $this->assertSame(1, preg_match('/(\w+)::query\(\)\s*->\s*lockForUpdate/', $recorder, $first));
        $this->assertSame('PurchaseOrder', $first[1], 'Kunci pertama di penulis = PO.');
        $this->assertSame(2, preg_match_all('/PurchaseOrder::query\(\)->lockForUpdate\(\)->findOrFail\(/', $recorder), 'record() dan void() sama-sama mengunci PO lebih dulu.');
        $this->assertSame(1, preg_match_all('/PurchaseOrderPayment::query\(\)->lockForUpdate\(\)->findOrFail\(/', $recorder), 'Baris asal pembatalan dikunci lewat kunci utama.');

        // Di badan void(), kunci PO mendahului kunci baris asal (PY20 tetap bukti utama urutan pernyataan).
        $start = strpos($recorder, 'public function void(');
        $end = strpos($recorder, 'public static function normalizePaidOn');
        $this->assertNotFalse($start, 'Badan void() harus ditemukan.');
        $this->assertNotFalse($end, 'Akhir badan void() harus ditemukan.');
        $body = substr($recorder, $start, $end - $start);
        $orderLock = strpos($body, 'PurchaseOrder::query()->lockForUpdate()');
        $originLock = strpos($body, 'PurchaseOrderPayment::query()->lockForUpdate()');
        $this->assertNotFalse($orderLock, 'void() mengunci PO.');
        $this->assertNotFalse($originLock, 'void() mengunci baris asal.');
        $this->assertLessThan($originLock, $orderLock);
    }

    public function test_k30_the_patterns_flag_every_forbidden_lock_form_and_spare_clean_code(): void
    {
        foreach ($this->fixtureLines('lock-violations') as $line) {
            $this->assertNotSame([], $this->lockHits($line), $line);
        }

        // Dua bentuk baru dituduh oleh pola KHUSUSNYA (bukan kebetulan oleh pola lain).
        $this->assertContains('static-lock', $this->lockHits('$row = Asset::lockForUpdate()->find($id);'));
        $this->assertContains('raw-table-lock', $this->lockHits("\$row = DB::table('assets')->lockForUpdate()->find(\$id);"));
        $this->assertNotContains('static-lock', $this->lockHits('$o = PurchaseOrder::query()->lockForUpdate()->findOrFail($id);'));

        foreach ($this->fixtureLines('clean') as $line) {
            $this->assertSame([], $this->lockHits($line), $line);
        }
    }

    public function test_k31_the_invoice_is_stored_only_from_the_recorder(): void
    {
        $sources = $this->appSources();
        $callers = [];

        foreach ($sources as $name => $code) {
            if (preg_match('/->\s*storePayment\s*\(/', $code) === 1) {
                $callers[] = $name;
            }
        }

        $this->assertSame(1, preg_match('/function\s+storePayment\s*\(/', $sources[self::FILES]), 'Kontrol positif: PurchaseOrderFiles mendefinisikannya.');
        $this->assertSame([self::RECORDER], $callers, 'Hanya penulis pembayaran menyimpan invoice: '.json_encode($callers));
        $this->assertSame(1, preg_match('/->\s*storePayment\s*\(/', '$this->files -> storePayment ($f, $t, $o);'));
    }
}
