<?php

namespace Tests\Feature\PurchaseOrders;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.11a, penjaga statis K24 sampai K27 (pola K10/K14/K17: kode TANPA komentar, kontrol positif per pola, nama berkas
 * terkunci):
 *  - K24: `completeAfterSubmission(` didefinisikan hanya di Lifecycle dan DIPANGGIL (`->`) hanya oleh `PurchaseOrderCompletion`;
 *    `afterSubmission(` didefinisikan hanya di `PurchaseOrderCompletion` dan dipanggil hanya oleh `PortalSubmitController`;
 *  - K25: tulisan ke keempat kolom Konfirmasi (`->kolom =`, kunci larik `'kolom' =>`) di `app/` hanya di Lifecycle dan model.
 *    BATAS: pemindaian hanya `app/`; factory di `database/` (fixture `confirmationIssued()`) dan migrasi di luar cakupan;
 *    penulisan lewat nama kolom dinamis tidak terjaring dan ditutup lewat review;
 *  - K26: `VendorWorkCrosscheck::passes(` dipanggil tepat sekali di Lifecycle (satu definisi "lolos crosscheck"); literal
 *    `'matches_po'` hanya di `VendorWorkCrosscheck` (dan `WorkSessionSubmitResult` bila kelak menyebutnya);
 *  - K27: `storeConfirmation(` didefinisikan di `PurchaseOrderFiles` dan dipanggil hanya dari Lifecycle.
 */
class PurchaseOrderCompletionGuardTest extends TestCase
{
    private const LIFECYCLE = 'Support/PurchaseOrders/PurchaseOrderLifecycle.php';

    private const COMPLETION = 'Support/PurchaseOrders/PurchaseOrderCompletion.php';

    private const PORTAL_SUBMIT = 'Http/Controllers/Portal/PortalSubmitController.php';

    private const FILES = 'Support/PurchaseOrders/PurchaseOrderFiles.php';

    private const MODEL = 'Models/PurchaseOrder.php';

    private const CROSSCHECK = 'Support/VendorWork/VendorWorkCrosscheck.php';

    private const SUBMIT_RESULT = 'Support/WorkSessions/WorkSessionSubmitResult.php';

    private const COLUMN = 'confirmation_(?:issued_at|issued_by|me_name|scan_path)';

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
     * @return list<string>
     */
    private function writesToConfirmationColumns(string $code): array
    {
        $hits = [];

        if (preg_match('/->\s*'.self::COLUMN.'\s*=(?!=)/', $code) === 1) {
            $hits[] = 'property-assignment';
        }

        if (preg_match('/[\'"]'.self::COLUMN.'[\'"]\s*=>/', $code) === 1) {
            $hits[] = 'array-key';
        }

        return $hits;
    }

    public function test_k24_only_the_completion_class_calls_the_system_completion_and_only_the_portal_controller_calls_it(): void
    {
        $sources = $this->appSources();
        $this->assertArrayHasKey(self::LIFECYCLE, $sources);
        $this->assertArrayHasKey(self::COMPLETION, $sources);
        $this->assertArrayHasKey(self::PORTAL_SUBMIT, $sources);
        $violations = [];

        foreach ($sources as $name => $code) {
            $hits = [];

            if ($name !== self::COMPLETION && preg_match('/->\s*completeAfterSubmission\s*\(/', $code) === 1) {
                $hits[] = 'calls-complete-after-submission';
            }

            if ($name !== self::LIFECYCLE && preg_match('/function\s+completeAfterSubmission\s*\(/', $code) === 1) {
                $hits[] = 'defines-complete-after-submission';
            }

            if ($name !== self::PORTAL_SUBMIT && preg_match('/->\s*afterSubmission\s*\(/', $code) === 1) {
                $hits[] = 'calls-after-submission';
            }

            if ($name !== self::COMPLETION && preg_match('/function\s+afterSubmission\s*\(/', $code) === 1) {
                $hits[] = 'defines-after-submission';
            }

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        // Kontrol positif: pemanggil dan pendefinisi sungguhan memang cocok dengan pola.
        $this->assertSame(1, preg_match('/->\s*completeAfterSubmission\s*\(/', $sources[self::COMPLETION]));
        $this->assertSame(1, preg_match('/function\s+completeAfterSubmission\s*\(/', $sources[self::LIFECYCLE]));
        $this->assertSame(1, preg_match('/->\s*afterSubmission\s*\(/', $sources[self::PORTAL_SUBMIT]));
        $this->assertSame(1, preg_match('/function\s+afterSubmission\s*\(/', $sources[self::COMPLETION]));
        $this->assertSame([], $violations, 'Hanya PurchaseOrderCompletion memanggil Selesai-oleh-sistem, hanya PortalSubmitController memanggil PurchaseOrderCompletion: '.json_encode($violations));
    }

    public function test_k24_the_patterns_recognise_each_forbidden_form(): void
    {
        foreach (['$lifecycle->completeAfterSubmission($o, $s);', '$this->lifecycle -> completeAfterSubmission ($o, $s);'] as $code) {
            $this->assertSame(1, preg_match('/->\s*completeAfterSubmission\s*\(/', $code), $code);
        }

        foreach (['$completion->afterSubmission($r, $o);', '$c->afterSubmission ($r, $o);'] as $code) {
            $this->assertSame(1, preg_match('/->\s*afterSubmission\s*\(/', $code), $code);
        }

        $this->assertSame(0, preg_match('/->\s*completeAfterSubmission\s*\(/', '$x->complete($o); $x->completeAfter($o);'), 'Panggilan lain tidak dituduh.');
        $this->assertSame(0, preg_match('/->\s*completeAfterSubmission\s*\(/', $this->withoutComments("<?php\n// \$x->completeAfterSubmission(\$o);\n")), 'Komentar diabaikan.');
    }

    public function test_k25_only_the_lifecycle_and_the_model_write_the_confirmation_columns(): void
    {
        $sources = $this->appSources();
        $this->assertArrayHasKey(self::LIFECYCLE, $sources);
        $this->assertArrayHasKey(self::MODEL, $sources);
        $violations = [];

        foreach ($sources as $name => $code) {
            if (in_array($name, [self::LIFECYCLE, self::MODEL], true)) {
                continue;
            }

            $hits = $this->writesToConfirmationColumns($code);

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertContains('property-assignment', $this->writesToConfirmationColumns($sources[self::LIFECYCLE]), 'Kontrol positif: Lifecycle memang menulis kolom Konfirmasi.');
        $this->assertSame([], $violations, 'Kolom Konfirmasi hanya ditulis Lifecycle (dan dijaga model): '.json_encode($violations));
    }

    public function test_k25_the_patterns_recognise_each_write_form_and_ignore_reads(): void
    {
        foreach ([
            '$order->confirmation_issued_at = now();',
            '$order -> confirmation_me_name = "x";',
            '$order->confirmation_scan_path = $path;',
            '$order->confirmation_issued_by = $user->id;',
            "\$order->forceFill(['confirmation_scan_path' => \$p])->save();",
            "PurchaseOrder::query()->update([\"confirmation_me_name\" => 'x']);",
            "\$order->fill(['confirmation_issued_at' => now()]);",
        ] as $code) {
            $this->assertNotSame([], $this->writesToConfirmationColumns($code), $code);
        }

        foreach ([
            '$at = $order->confirmation_issued_at;',
            'if ($order->confirmation_scan_path === null) {}',
            "\$v = PurchaseOrder::query()->value('confirmation_me_name');",
            'if ($order->confirmation_issued_by == $user->id) {}',
            'const CONFIRMATION_COLUMNS = ["confirmation_me_name"];',
        ] as $code) {
            $this->assertSame([], $this->writesToConfirmationColumns($code), $code);
        }
    }

    public function test_k26_the_crosscheck_verdict_is_called_once_in_the_lifecycle_and_matches_po_lives_in_the_crosscheck(): void
    {
        $sources = $this->appSources();
        $this->assertArrayHasKey(self::CROSSCHECK, $sources);
        $this->assertArrayHasKey(self::SUBMIT_RESULT, $sources);
        $this->assertSame(1, substr_count($sources[self::LIFECYCLE], 'VendorWorkCrosscheck::passes('), 'Lifecycle memanggil penilai lolos-crosscheck tepat sekali.');
        $violations = [];

        foreach ($sources as $name => $code) {
            if (! in_array($name, [self::CROSSCHECK, self::SUBMIT_RESULT], true) && preg_match('/[\'"]matches_po[\'"]/', $code) === 1) {
                $violations[] = $name;
            }
        }

        $this->assertSame(1, preg_match('/[\'"]matches_po[\'"]/', $sources[self::CROSSCHECK]), 'Kontrol positif: crosscheck memang menghitung matches_po.');
        $this->assertSame([], $violations, "Literal 'matches_po' hanya di VendorWorkCrosscheck: ".json_encode($violations));
    }

    public function test_k27_the_confirmation_upload_is_stored_only_from_the_lifecycle(): void
    {
        $sources = $this->appSources();
        $this->assertArrayHasKey(self::FILES, $sources);
        $callers = [];

        foreach ($sources as $name => $code) {
            if (preg_match('/->\s*storeConfirmation\s*\(/', $code) === 1) {
                $callers[] = $name;
            }
        }

        $this->assertSame(1, preg_match('/function\s+storeConfirmation\s*\(/', $sources[self::FILES]), 'Kontrol positif: PurchaseOrderFiles mendefinisikannya.');
        $this->assertSame([self::LIFECYCLE], $callers, 'Hanya Lifecycle (closeWithUpload) menyimpan scan Konfirmasi: '.json_encode($callers));
        $this->assertSame(1, preg_match('/->\s*storeConfirmation\s*\(/', '$this->files -> storeConfirmation ($f, $t, $o);'));
    }
}
