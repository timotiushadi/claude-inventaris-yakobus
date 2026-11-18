<?php

namespace Tests\Feature\FollowUps;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Checkpoint 6.10b, K23 (penjaga statis; menggantikan SX2 6.9c yang longgar): setiap kunci teks LITERAL yang dipanggil `t('...')` di
 * berkas klien layar Daftar Tindak Lanjut dan Usulan Status Vendor harus ada di `lang/id/ui.php` sebagai TEKS (bukan hanya grup).
 * Kunci dinamis (template string) tidak terjaring; berkas ini sengaja tidak memakainya (semua cabang ditulis literal). Dipindai kode
 * TANPA komentar; berkas test tidak dipindai. Kontrol positif: fixture berisi kunci fiktif harus terdeteksi, dan jumlah kunci yang
 * ditemukan tidak boleh kecil (pemindai kosong = lulus palsu).
 */
class FollowUpClientTextGuardTest extends TestCase
{
    private const DIRECTORIES = [
        'resources/js/components/follow-ups',
        'resources/js/components/status-proposals-list',
        'resources/js/pages/follow-ups',
        'resources/js/pages/status-proposals',
    ];

    private const KEY_PATTERN = '/\bt\(\s*\'([a-z0-9_.]+)\'/';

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

    /**
     * @return array<string, list<string>> berkas => kunci
     */
    private function clientKeys(): array
    {
        $found = [];

        foreach (self::DIRECTORIES as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                if (! in_array($file->getExtension(), ['ts', 'tsx'], true) || str_contains($file->getFilename(), '.test.')) {
                    continue;
                }

                $found[$directory.'/'.$file->getRelativePathname()] = $this->keysIn((string) file_get_contents($file->getPathname()));
            }
        }

        return $found;
    }

    private function isText(string $key): bool
    {
        return Lang::has('ui.'.$key) && is_string(__('ui.'.$key));
    }

    public function test_k23_every_literal_text_key_of_the_follow_up_and_pending_proposal_screens_exists_in_the_lang_file(): void
    {
        $missing = [];
        $all = [];

        foreach ($this->clientKeys() as $file => $keys) {
            foreach ($keys as $key) {
                $all[$key] = true;

                if (! $this->isText($key)) {
                    $missing[$file][] = $key;
                }
            }
        }

        $this->assertGreaterThanOrEqual(25, count($all), 'Pemindai menemukan terlalu sedikit kunci (lulus palsu).');
        $this->assertSame([], $missing, 'Kunci teks klien yang tidak ada di lang/id/ui.php: '.json_encode($missing));
    }

    public function test_k23_the_scanner_recognises_a_fictional_key_and_a_group_that_is_not_text(): void
    {
        $this->assertSame(['follow_up.tidak.ada'], $this->keysIn("const x = t('follow_up.tidak.ada');"));
        $this->assertSame(['follow_up.row.details_for'], $this->keysIn("t(\n    'follow_up.row.details_for',\n    { asset: a },\n)"));
        $this->assertSame([], $this->keysIn("// t('follow_up.dikomentari')\n/* t('follow_up.juga') */"));
        $this->assertFalse($this->isText('follow_up.tidak.ada'), 'Kunci fiktif harus terdeteksi hilang.');
        $this->assertFalse($this->isText('follow_up.row'), 'Grup bukan teks.');
        $this->assertTrue($this->isText('follow_up.row.unavailable_dispose'));
        $this->assertSame('Belum tersedia. Fitur Penghapusan Aset menyusul.', __('ui.follow_up.row.unavailable_dispose'));
        $this->assertSame('Belum tersedia. Fitur Penggantian Aset menyusul.', __('ui.follow_up.row.unavailable_replace'));
    }
}
