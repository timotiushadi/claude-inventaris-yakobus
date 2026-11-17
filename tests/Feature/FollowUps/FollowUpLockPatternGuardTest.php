<?php

namespace Tests\Feature\FollowUps;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, K20 (penjaga statis; rencana 6.10 §6, DA-6.10-2): di `app/Support/FollowUps` penutup hanya boleh mengunci baris
 * Tindak Lanjut lewat KUNCI UTAMA:
 *  (a) DILARANG `where*(...)` bertemu `lockForUpdate`/`sharedLock` dalam satu pernyataan (kunci lewat kolom = gap lock);
 *  (b) tiap `lockForUpdate()` WAJIB langsung diikuti `->find(` / `->findOrFail(`;
 *  (c) DILARANG `Asset::`, `VendorStatusProposal::`, `PurchaseOrder::` bersama kunci dalam satu pernyataan (penutup tidak mengunci aset,
 *      usulan, atau PO);
 *  (d) `FollowUpItem::unlocking(` hanya di `FollowUpCloser.php`.
 * Dipindai kode TANPA komentar, per pernyataan (dipisah `;`). Fixture kontrol positif per pola, dan penutup nyata wajib memuat kunci
 * yang sah (kalau tidak, pemindaian tidak membuktikan apa pun). Batas: pemindaian teks; rantai dinamis tidak terjaring.
 */
class FollowUpLockPatternGuardTest extends TestCase
{
    private const CLOSER = 'Support/FollowUps/FollowUpCloser.php';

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
     * @return array<string, string> jalur relatif terhadap app/Support/FollowUps => kode tanpa komentar
     */
    private function sources(): array
    {
        $sources = [];

        foreach (File::allFiles(app_path('Support/FollowUps')) as $file) {
            if ($file->getExtension() === 'php') {
                $sources['Support/FollowUps/'.str_replace('\\', '/', $file->getRelativePathname())] = $this->withoutComments((string) file_get_contents($file->getPathname()));
            }
        }

        return $sources;
    }

    /**
     * @return list<string>
     */
    private function violations(string $code, bool $isCloser): array
    {
        $hits = [];

        foreach (explode(';', $code) as $statement) {
            if (preg_match('/lockForUpdate|sharedLock/', $statement) !== 1) {
                continue;
            }

            if (preg_match('/->\s*(?:[wW]here|orWhere|firstWhere)\w*\s*\(/', $statement) === 1) {
                $hits[] = 'where-with-lock';
            }

            if (preg_match('/\b(?:Asset|VendorStatusProposal|PurchaseOrder)::/', $statement) === 1) {
                $hits[] = 'foreign-model-lock';
            }
        }

        $locks = preg_match_all('/lockForUpdate\s*\(\s*\)/', $code);
        $primary = preg_match_all('/lockForUpdate\s*\(\s*\)\s*->\s*find(?:OrFail)?\s*\(/', $code);

        if ($locks !== $primary) {
            $hits[] = 'lock-not-by-primary-key';
        }

        if (! $isCloser && preg_match('/\bFollowUpItem::unlocking\s*\(/', $code) === 1) {
            $hits[] = 'unlocking-outside-closer';
        }

        return array_values(array_unique($hits));
    }

    public function test_k20_the_follow_up_directory_locks_only_the_follow_up_row_by_primary_key(): void
    {
        $sources = $this->sources();
        $violations = [];

        foreach ($sources as $name => $code) {
            $hits = $this->violations($code, $name === self::CLOSER);

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertArrayHasKey(self::CLOSER, $sources, 'Nama berkas penutup terkunci di penjaga ini.');
        $this->assertSame(1, preg_match('/FollowUpItem::query\(\)\s*->\s*lockForUpdate\(\)\s*->\s*findOrFail\(/', $sources[self::CLOSER]), 'Kontrol positif: penutup memang mengunci lewat kunci utama.');
        $this->assertSame(1, preg_match('/\bFollowUpItem::unlocking\s*\(/', $sources[self::CLOSER]), 'Kontrol positif: penutup memang membuka kolom penutupan.');
        $this->assertSame([], $violations, 'Penutup hanya mengunci baris Tindak Lanjut lewat kunci utama: '.json_encode($violations));
    }

    public function test_k20_the_patterns_recognise_each_forbidden_form(): void
    {
        foreach ([
            'FollowUpItem::query()->where("vendor_status_proposal_id", $p)->lockForUpdate()->find($id);' => 'where-with-lock',
            'FollowUpItem::query()->lockForUpdate()->whereKey($id)->first();' => 'where-with-lock',
            'FollowUpItem::query()->lockForUpdate()->orWhere("a", 1)->find($id);' => 'where-with-lock',
            'FollowUpItem::query()->sharedLock()->whereIn("id", $ids)->get();' => 'where-with-lock',
            'Asset::query()->lockForUpdate()->find($id);' => 'foreign-model-lock',
            'VendorStatusProposal::query()->lockForUpdate()->findOrFail($id);' => 'foreign-model-lock',
            'PurchaseOrder::query()->sharedLock()->find($id);' => 'foreign-model-lock',
            'FollowUpItem::query()->lockForUpdate()->first();' => 'lock-not-by-primary-key',
            'FollowUpItem::query()->lockForUpdate()->get();' => 'lock-not-by-primary-key',
            'FollowUpItem::unlocking(["status"], fn () => 1);' => 'unlocking-outside-closer',
        ] as $code => $expected) {
            $this->assertContains($expected, $this->violations($code, false), $code);
        }

        // Yang sah: kunci utama; pembacaan tanpa kunci; unlocking di penutup.
        foreach ([
            'FollowUpItem::query()->lockForUpdate()->findOrFail($id);',
            'FollowUpItem::query()->lockForUpdate()->find($id);',
            'Asset::query()->where("id", $x)->exists(); FollowUpItem::query()->lockForUpdate()->findOrFail($id);',
            'FollowUpItem::query()->where("asset_id", $a)->count();',
        ] as $code) {
            $this->assertSame([], $this->violations($code, false), $code);
        }

        $this->assertSame([], $this->violations('FollowUpItem::unlocking(["status"], fn () => 1);', true));
    }
}
