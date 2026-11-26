<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderPaymentStatus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Checkpoint 6.11d (penjaga statis, pola K23): setiap kunci teks LITERAL (string berkutip `'purchase_order.*'`,
 * `'purchase_order_payment.*'`, atau `'maintenance_record.*'`) di berkas klien tab Pembayaran dan di berkas yang disentuh 6.11d harus
 * ada di `lang/id/ui.php` sebagai TEKS (bukan hanya grup). Kunci dinamis (`purchase_order_payment.status.${status}`) dijaga dengan
 * daftar eksplisit dari enum server. Dipindai kode TANPA komentar; berkas test tidak dipindai. Kontrol positif: kunci fiktif dan grup
 * bukan teks terdeteksi, dan jumlah kunci yang ditemukan tidak boleh kecil (pemindai kosong = lulus palsu).
 */
class PurchaseOrderPaymentClientTextGuardTest extends TestCase
{
    private const EXTRA_FILES = [
        'resources/js/components/purchase-orders/po-table.tsx',
        'resources/js/components/purchase-orders/po-cancel-dialog.tsx',
        'resources/js/components/assets/maintenance-records/maintenance-history-tab.tsx',
        'resources/js/pages/purchase-orders/show.tsx',
    ];

    private const KEY_PATTERN = '/[\'"]((?:purchase_order_payment|purchase_order|maintenance_record)\.[a-z0-9_.]+)[\'"]/';

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $files = [];

        foreach (File::allFiles(base_path('resources/js/components/purchase-orders/payments')) as $file) {
            if (in_array($file->getExtension(), ['ts', 'tsx'], true) && ! str_contains($file->getFilename(), '.test.')) {
                $files[] = 'resources/js/components/purchase-orders/payments/'.$file->getFilename();
            }
        }

        sort($files);

        return [...$files, ...self::EXTRA_FILES];
    }

    private function withoutComments(string $code): string
    {
        $code = (string) preg_replace('#/\*.*?\*/#s', '', $code);

        return (string) preg_replace('#^\s*//.*$#m', '', $code);
    }

    /**
     * @return list<string>
     */
    private function keysIn(string $code): array
    {
        preg_match_all(self::KEY_PATTERN, $this->withoutComments($code), $matches);

        return array_values(array_unique($matches[1]));
    }

    private function isText(string $key): bool
    {
        return Lang::has('ui.'.$key) && is_string(__('ui.'.$key));
    }

    public function test_every_literal_text_key_of_the_payment_screens_exists_in_the_lang_file(): void
    {
        $missing = [];
        $all = [];

        foreach ($this->files() as $file) {
            $this->assertFileExists(base_path($file));

            foreach ($this->keysIn((string) file_get_contents(base_path($file))) as $key) {
                $all[$key] = true;

                if (! $this->isText($key)) {
                    $missing[$file][] = $key;
                }
            }
        }

        $this->assertGreaterThanOrEqual(60, count($all), 'Pemindai menemukan terlalu sedikit kunci (lulus palsu).');
        $this->assertSame([], $missing, 'Kunci teks klien yang tidak ada di lang/id/ui.php: '.json_encode($missing));
    }

    public function test_the_payments_directory_is_scanned_and_the_dynamic_status_keys_exist_for_every_enum_value(): void
    {
        $files = $this->files();
        $this->assertContains('resources/js/components/purchase-orders/payments/po-payments-panel.tsx', $files);
        $this->assertContains('resources/js/components/purchase-orders/payments/po-payment-record-dialog.tsx', $files);
        $this->assertContains('resources/js/components/purchase-orders/payments/po-payment-void-dialog.tsx', $files);

        foreach (PurchaseOrderPaymentStatus::cases() as $status) {
            $this->assertTrue($this->isText('purchase_order_payment.status.'.$status->value), $status->value);
        }

        $this->assertTrue($this->isText('purchase_order_payment.status.none'));
        $this->assertFalse($this->isText('purchase_order_payment.status.tidak_ada'));
        $this->assertSame('Pembayaran', __('ui.purchase_order.list.columns.payment'));
        $this->assertStringContainsString(':paid', __('ui.purchase_order.cancel.paid_note'));
    }

    public function test_the_amount_texts_match_the_money_input_which_reads_a_dot_as_thousands_and_a_comma_as_decimal(): void
    {
        $hint = mb_strtolower(__('ui.purchase_order_payment.record_dialog.amount_hint'));
        $invalid = mb_strtolower(__('ui.purchase_order_payment.errors.amount_invalid'));

        $this->assertStringContainsString('koma', $hint);
        $this->assertStringNotContainsString('titik untuk desimal', $hint);
        $this->assertStringNotContainsString('di belakang titik', $hint);
        $this->assertStringContainsString('koma', $invalid);
        $this->assertStringNotContainsString('di belakang titik', $invalid);
        $this->assertStringContainsString('1.500.000,50', $hint);
        $this->assertStringContainsString('Riwayat terbaru sudah ditampilkan', __('ui.purchase_order_payment.flash.stale_payments'));
    }

    public function test_the_scanner_recognises_a_fictional_key_a_ternary_branch_and_a_group_that_is_not_text(): void
    {
        $this->assertSame(['purchase_order_payment.tidak.ada'], $this->keysIn("const x = t('purchase_order_payment.tidak.ada');"));
        $this->assertSame(
            ['purchase_order_payment.panel.empty_can', 'purchase_order_payment.panel.empty'],
            $this->keysIn("t(\n    a ? 'purchase_order_payment.panel.empty_can' : 'purchase_order_payment.panel.empty',\n)"),
        );
        $this->assertSame([], $this->keysIn("// t('purchase_order_payment.dikomentari')\n/* t('maintenance_record.juga') */"));
        $this->assertFalse($this->isText('purchase_order_payment.tidak.ada'), 'Kunci fiktif harus terdeteksi hilang.');
        $this->assertFalse($this->isText('purchase_order_payment.panel'), 'Grup bukan teks.');
        $this->assertFalse($this->isText('maintenance_record.vendor'), 'Grup bukan teks.');
        $this->assertTrue($this->isText('maintenance_record.vendor.label'));
    }
}
