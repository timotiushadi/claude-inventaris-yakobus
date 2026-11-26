<?php

namespace Tests\Feature\PurchaseOrders;

use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Checkpoint 6.11b (penjaga statis, pola K23): setiap kunci teks LITERAL (string berkutip `'purchase_order.*'` atau
 * `'status_proposal.*'`, juga yang berada di cabang ternary) di berkas klien baru 6.11b harus ada di `lang/id/ui.php` sebagai TEKS
 * (bukan hanya grup). Kunci dinamis berpola `crosscheck.state.${row.state}` dijaga dengan daftar eksplisit di bawah (semua nilai
 * `CrosscheckAssetState`). Dipindai kode TANPA komentar; berkas test tidak dipindai. Kontrol positif: kunci fiktif dan grup bukan
 * teks harus terdeteksi, dan jumlah kunci yang ditemukan tidak boleh kecil (pemindai kosong = lulus palsu).
 */
class PurchaseOrderClosingClientTextGuardTest extends TestCase
{
    private const FILES = [
        'resources/js/components/purchase-orders/po-complete-dialog.tsx',
        'resources/js/components/purchase-orders/po-confirmation-issue-dialog.tsx',
        'resources/js/components/purchase-orders/po-confirmation-close-dialog.tsx',
        'resources/js/components/purchase-orders/crosscheck/po-crosscheck-panel.tsx',
        'resources/js/components/purchase-orders/confirmation-sheet.tsx',
        'resources/js/components/purchase-orders/po-documents-panel.tsx',
        'resources/js/components/purchase-orders/po-header-actions.tsx',
        'resources/js/components/purchase-orders/status-proposals/status-proposal-row.tsx',
        'resources/js/components/follow-ups/follow-up-row-parts.tsx',
        'resources/js/pages/purchase-orders/confirmation-print.tsx',
    ];

    private const KEY_PATTERN = '/[\'"]((?:purchase_order|status_proposal)\.[a-z0-9_.]+)[\'"]/';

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

    public function test_every_literal_text_key_of_the_closing_screens_exists_in_the_lang_file(): void
    {
        $missing = [];
        $all = [];

        foreach (self::FILES as $file) {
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

    public function test_the_dynamic_state_keys_and_the_new_proposal_labels_exist(): void
    {
        foreach (['finished', 'in_progress', 'not_started'] as $state) {
            $this->assertTrue($this->isText('purchase_order.crosscheck.state.'.$state), $state);
        }

        $this->assertFalse($this->isText('purchase_order.crosscheck.state.unknown'));
        $this->assertSame('Penutup PO: :name', __('ui.status_proposal.row.closer'));
        $this->assertSame('Catatan: :note', __('ui.status_proposal.row.closing_note'));
        $this->assertSame('Ditolak otomatis: PO ditutup', __('ui.status_proposal.auto_rejected.po_ditutup'));
        $this->assertNotSame('Pembatal PO: :name', __('ui.status_proposal.row.closer'));
    }

    public function test_the_scanner_recognises_a_fictional_key_a_ternary_branch_and_a_group_that_is_not_text(): void
    {
        $this->assertSame(['purchase_order.tidak.ada'], $this->keysIn("const x = t('purchase_order.tidak.ada');"));
        $this->assertSame(
            ['status_proposal.row.closer', 'status_proposal.row.canceller'],
            $this->keysIn("t(\n    a ? 'status_proposal.row.closer' : 'status_proposal.row.canceller',\n)"),
        );
        $this->assertSame([], $this->keysIn("// t('purchase_order.dikomentari')\n/* t('purchase_order.juga') */"));
        $this->assertFalse($this->isText('purchase_order.tidak.ada'), 'Kunci fiktif harus terdeteksi hilang.');
        $this->assertFalse($this->isText('purchase_order.confirmation'), 'Grup bukan teks.');
        $this->assertTrue($this->isText('purchase_order.confirmation.issue.trigger'));
    }
}
