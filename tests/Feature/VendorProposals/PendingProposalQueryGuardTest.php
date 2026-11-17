<?php

namespace Tests\Feature\VendorProposals;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.9b-2, K18 (penjaga statis; ADR-0013 butir 18): "usulan menunggu" punya SATU sumber, dua scope di
 * `VendorStatusProposalBuilder` (`pendingForOrder()` untuk penolak otomatis dan angka payload; `pendingForAsset()` untuk `propose()` dan
 * petunjuk H04/H05). Dipindai kode TANPA komentar di seluruh `app/`:
 *  (a) `where(` pada kolom `decision` HANYA di builder;
 *  (b) `where('pending_asset_id'` HANYA di builder (model memakai kolom itu hanya sebagai kunci larik);
 *  (c) `pendingForOrder(`/`pendingForAsset(` yang bertemu `lockForUpdate`/`sharedLock` dalam satu pernyataan dilarang (bacaan biasa
 *      saja: kunci lewat kolom = gap lock, K16/M146);
 *  (d) badan kedua scope tidak memuat kunci;
 *  (e) tidak lulus kosong: pemakai nyata yang diwajibkan ada ({@see self::REQUIRED_USERS}).
 * Fixture kontrol positif untuk setiap pola. Batas: pemindaian teks; rantai dinamis tidak terjaring.
 */
class PendingProposalQueryGuardTest extends TestCase
{
    private const BUILDER = 'Models/Builders/VendorStatusProposalBuilder.php';

    /** `where` pada kolom keputusan (juga ber-prefiks tabel, `whereIn`, `whereNot`, `orWhere`, `firstWhere`, bentuk larik). */
    private const DECISION_WHERE = '/(?:->|::)\s*(?:[wW]here|orWhere|firstWhere)(?:In|Not|NotIn)?\(\s*\[?\s*[\'"](?:vendor_status_proposals\.)?decision[\'"]/';

    private const SLOT_WHERE = '/(?:->|::)\s*(?:[wW]here|orWhere|firstWhere)(?:In|Not|NotIn|Null|NotNull)?\(\s*\[?\s*[\'"](?:vendor_status_proposals\.)?pending_asset_id[\'"]/';

    /** Kunci dalam satu pernyataan dengan scope, dua arah. */
    private const SCOPE_LOCK = [
        '/(?:pending(?:ForOrder|ForAsset|InTenant)|decidedAs)\([^;]*?(?:lockForUpdate|sharedLock)\s*\(/s',
        '/(?:lockForUpdate|sharedLock)\s*\([^;]*?(?:pending(?:ForOrder|ForAsset|InTenant)|decidedAs)\(/s',
    ];

    /** `where` pada kolom baris kerja di tabel usulan: hanya lewat scope `forWorkItem()` (hitungan batas usulan per baris kerja). */
    private const WORK_ITEM_WHERE = '/VendorStatusProposal::query\(\)\s*->\s*where\(\s*[\'"](?:vendor_status_proposals\.)?vendor_work_item_id[\'"]/';

    /** Pemakai nyata yang diwajibkan (berkas => daftar scope). */
    private const REQUIRED_USERS = [
        'Support/VendorProposals/VendorProposalDecider.php' => ['pendingForOrder'],
        'Support/VendorProposals/StatusProposalScreenPayload.php' => ['pendingForOrder'],
        'Support/VendorWork/VendorWorkRecorder.php' => ['pendingForAsset', 'forWorkItem'],
        'Support/Portal/PortalProposalPayload.php' => ['pendingForAsset', 'forWorkItem'],
        'Support/Portal/PortalWorkItemPayload.php' => ['pendingForAsset', 'forWorkItem'],
        // 6.10a: filter asal Tindak Lanjut dan daftar baca-saja usulan menunggu (Q-E1 = B).
        'Support/FollowUps/FollowUpListQuery.php' => ['decidedAs'],
        'Support/VendorProposals/PendingProposalListQuery.php' => ['pendingInTenant'],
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
     * Pelanggaran K18 sebuah berkas.
     *
     * @return list<string>
     */
    private function violations(string $code, bool $isBuilder): array
    {
        $hits = [];

        if (! $isBuilder && preg_match(self::DECISION_WHERE, $code) === 1) {
            $hits[] = 'where-decision';
        }

        if (! $isBuilder && preg_match(self::SLOT_WHERE, $code) === 1) {
            $hits[] = 'where-pending-slot';
        }

        if (! $isBuilder && preg_match(self::WORK_ITEM_WHERE, $code) === 1) {
            $hits[] = 'where-work-item';
        }

        foreach (self::SCOPE_LOCK as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = 'scope-with-lock';
                break;
            }
        }

        return $hits;
    }

    /**
     * Badan metode scope (dari kurung kurawal buka sampai penutup metode).
     */
    private function scopeBody(string $code, string $scope): string
    {
        $this->assertSame(1, preg_match('/function\s+'.$scope.'\s*\([^)]*\)[^{]*\{(.*?)\n    \}/s', $code, $m), "Metode {$scope} tidak ditemukan di builder.");

        return $m[1];
    }

    public function test_k18_the_pending_queries_live_only_in_the_builder_scopes_and_are_never_combined_with_locks(): void
    {
        $sources = $this->appSources();
        $violations = [];

        foreach ($sources as $name => $code) {
            $hits = $this->violations($code, $name === self::BUILDER);

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertArrayHasKey(self::BUILDER, $sources, 'Nama berkas builder terkunci di penjaga ini.');
        // Kontrol positif: builder memang memuat kedua pola (kalau tidak, pemindaian tidak membuktikan apa pun).
        $this->assertSame(1, preg_match(self::DECISION_WHERE, $sources[self::BUILDER]), 'Kontrol positif: builder memuat where(decision).');
        $this->assertSame(1, preg_match(self::SLOT_WHERE, $sources[self::BUILDER]), 'Kontrol positif: builder memuat where(pending_asset_id).');
        $this->assertSame([], $violations, 'Usulan menunggu hanya dibaca lewat scope builder, tanpa kunci: '.json_encode($violations));
    }

    public function test_k18_the_scope_bodies_hold_no_lock_and_the_real_users_exist(): void
    {
        $sources = $this->appSources();
        $builder = $sources[self::BUILDER] ?? '';

        foreach (['pendingForOrder', 'pendingForAsset', 'pendingInTenant', 'decidedAs'] as $scope) {
            $body = $this->scopeBody($builder, $scope);
            $this->assertSame(0, preg_match('/lockForUpdate|sharedLock/', $body), "Badan {$scope} tidak boleh mengunci.");
            $this->assertStringContainsString('where(', $body, "Kontrol positif: badan {$scope} memang menyaring.");
        }

        foreach (self::REQUIRED_USERS as $file => $scopes) {
            $this->assertArrayHasKey($file, $sources, "Pemakai {$file} hilang.");

            foreach ($scopes as $scope) {
                $this->assertSame(1, preg_match('/->\s*'.$scope.'\s*\(/', $sources[$file]), "{$file} harus memakai {$scope}().");
            }
        }
    }

    public function test_k18_the_patterns_recognise_each_forbidden_form(): void
    {
        foreach ([
            'VendorStatusProposal::query()->where("decision", "menunggu")->count();',
            "\$q->where('decision', \$d)->get();",
            "VendorStatusProposal::query()->whereIn('decision', ['menunggu'])->get();",
            "VendorStatusProposal::query()->whereNot('decision', 'menunggu')->get();",
            "VendorStatusProposal::query()->where('vendor_status_proposals.decision', 'menunggu')->get();",
            "VendorStatusProposal::query()->firstWhere('decision', 'menunggu');",
            "VendorStatusProposal::query()->where(['decision' => 'menunggu'])->get();",
        ] as $code) {
            $this->assertSame(['where-decision'], $this->violations($code, false), $code);
        }

        foreach ([
            "VendorStatusProposal::query()->where('pending_asset_id', \$id)->exists();",
            'VendorStatusProposal::query()->whereNotNull("pending_asset_id")->get();',
            "VendorStatusProposal::query()->where('vendor_status_proposals.pending_asset_id', \$id)->first();",
            "VendorStatusProposal::query()->whereIn('pending_asset_id', \$ids)->get();",
        ] as $code) {
            $this->assertSame(['where-pending-slot'], $this->violations($code, false), $code);
        }

        foreach ([
            'VendorStatusProposal::query()->where("vendor_work_item_id", $item->id)->count();',
            'VendorStatusProposal::query()->where("vendor_status_proposals.vendor_work_item_id", $id)->count();',
        ] as $code) {
            $this->assertSame(['where-work-item'], $this->violations($code, false), $code);
        }

        foreach ([
            '$order->statusProposals()->pendingForOrder($id)->lockForUpdate()->get();',
            'VendorStatusProposal::query()->pendingInTenant()->lockForUpdate()->get();',
            'VendorStatusProposal::query()->decidedAs($d)->sharedLock()->get();',
            "VendorStatusProposal::query()\n    ->lockForUpdate()\n    ->pendingInTenant()\n    ->first();",
            'VendorStatusProposal::query()->pendingForOrder($id)->sharedLock()->get();',
            'VendorStatusProposal::query()->pendingForAsset($id)->lockForUpdate()->first();',
            "VendorStatusProposal::query()\n    ->lockForUpdate()\n    ->pendingForAsset(\$id)\n    ->first();",
        ] as $code) {
            $this->assertSame(['scope-with-lock'], $this->violations($code, false), $code);
        }

        // Builder boleh memuat where(decision)/where(slot); kunci tetap dilarang di mana pun.
        $this->assertSame([], $this->violations("return \$this->where('decision', 'menunggu');", true));
        $this->assertSame(['scope-with-lock'], $this->violations('$q->pendingForAsset($id)->lockForUpdate();', true));

        // Yang sah: scope tanpa kunci, kunci lewat kunci utama pada pernyataan terpisah, kolom lain.
        foreach ([
            'VendorStatusProposal::query()->pendingForOrder($id)->pluck("asset_id", "id");',
            'VendorStatusProposal::query()->pendingForAsset($id)->exists();',
            'VendorStatusProposal::query()->forWorkItem($id)->count();',
            'VendorWorkPhoto::query()->where("vendor_work_item_id", $id)->count();',
            '$ids = X::query()->pendingForOrder($o)->pluck("id"); $p = VendorStatusProposal::query()->lockForUpdate()->find($id);',
            "FollowUpItem::query()->where('status', 'terbuka')->count();",
            'VendorStatusProposal::query()->pendingInTenant()->get();',
            'FollowUpItem::query()->whereIn("vendor_status_proposal_id", VendorStatusProposal::query()->decidedAs($d)->select("id"))->get();',
        ] as $code) {
            $this->assertSame([], $this->violations($code, false), $code);
        }

        // Pembaca badan scope untuk scope 6.10a: fixture kontrol positif.
        $this->assertStringContainsString('lockForUpdate', $this->scopeBody("class B {\n    public function pendingInTenant(): static\n    {\n        return \$this->lockForUpdate();\n    }\n}", 'pendingInTenant'));
        $this->assertStringContainsString('sharedLock', $this->scopeBody("class B {\n    public function decidedAs(\$d): static\n    {\n        return \$this->sharedLock();\n    }\n}", 'decidedAs'));

        // Pembaca badan scope: fixture kontrol positif.
        $this->assertStringContainsString('lockForUpdate', $this->scopeBody("class B {\n    public function pendingForOrder(string \$o): static\n    {\n        return \$this->lockForUpdate();\n    }\n}", 'pendingForOrder'));
    }
}
