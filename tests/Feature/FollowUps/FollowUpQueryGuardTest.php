<?php

namespace Tests\Feature\FollowUps;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, K21 dan K22 (penjaga statis; rencana 6.10 §6, DA-6.10-19):
 *  - K21: filter `status` Tindak Lanjut punya SATU sumber, `FollowUpItemBuilder::open()/closed()`. Di seluruh `app/`, berkas yang
 *    menyebut `FollowUpItem` tidak boleh memuat `where*('status'` / `where*('follow_up_items.status'` kecuali builder itu. Batas: berkas
 *    yang tidak menyebut nama model tidak terjaring (jebakan: `where('status'` pada model lain di berkas yang menyebut FollowUpItem
 *    juga ditolak; tulis dengan scope model itu atau pisahkan berkas);
 *  - K22: kueri, payload, penghitung umur, daftar usulan menunggu, dan controller Tindak Lanjut dilarang memuat `lockForUpdate`,
 *    `sharedLock`, `DB::transaction`, `DB::table(`, `runWithout(`, `withoutGlobalScope` (baca-saja, tanpa kunci, lewat TenantScope).
 * Dipindai kode TANPA komentar. Fixture kontrol positif per pola; berkas yang dijaga wajib ada.
 */
class FollowUpQueryGuardTest extends TestCase
{
    private const BUILDER = 'Models/Builders/FollowUpItemBuilder.php';

    private const STATUS_WHERE = '/(?:->|::)\s*(?:[wW]here|orWhere|firstWhere)(?:In|Not|NotIn|Null|NotNull)?\(\s*\[?\s*[\'"](?:follow_up_items\.)?status[\'"]/';

    private const READERS = [
        'Support/FollowUps/FollowUpListQuery.php',
        'Support/FollowUps/FollowUpRowPayload.php',
        'Support/FollowUps/FollowUpAge.php',
        'Support/VendorProposals/PendingProposalListQuery.php',
        'Support/VendorProposals/PendingProposalRowPayload.php',
        'Http/Controllers/Maintenance/FollowUpController.php',
        'Http/Controllers/Maintenance/StatusProposalListController.php',
    ];

    private const READER_BANS = '/\b(?:lockForUpdate|sharedLock)\b|DB::transaction|DB::table\(|runWithout\(|withoutGlobalScope/';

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
     * @return array<string, string>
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

    private function statusViolation(string $code, bool $isBuilder): bool
    {
        return ! $isBuilder && preg_match('/\bFollowUpItem\b/', $code) === 1 && preg_match(self::STATUS_WHERE, $code) === 1;
    }

    public function test_k21_the_follow_up_status_filter_lives_only_in_the_builder_scopes(): void
    {
        $sources = $this->appSources();
        $violations = [];

        foreach ($sources as $name => $code) {
            if ($this->statusViolation($code, $name === self::BUILDER)) {
                $violations[] = $name;
            }
        }

        $this->assertArrayHasKey(self::BUILDER, $sources, 'Nama berkas builder terkunci di penjaga ini.');
        $this->assertSame(1, preg_match(self::STATUS_WHERE, $sources[self::BUILDER]), 'Kontrol positif: builder memuat where(status).');
        $this->assertSame([], $violations, 'Filter status Tindak Lanjut hanya lewat open()/closed(): '.json_encode($violations));
    }

    public function test_k21_the_pattern_recognises_each_forbidden_form(): void
    {
        foreach ([
            "FollowUpItem::query()->where('status', 'terbuka')->count();",
            "FollowUpItem::query()->whereIn('status', ['terbuka'])->get();",
            "FollowUpItem::query()->whereNot('status', 'ditutup')->get();",
            "FollowUpItem::query()->where('follow_up_items.status', 'terbuka')->get();",
            "FollowUpItem::query()->where(['status' => 'terbuka'])->get();",
            "FollowUpItem::query()->firstWhere('status', 'terbuka');",
            '$q = FollowUpItem::query(); $q->orWhere("status", "x");',
            // Jebakan: model lain di berkas yang menyebut FollowUpItem.
            "use App\\Models\\FollowUpItem; Asset::query()->where('status', 'x')->get();",
        ] as $code) {
            $this->assertTrue($this->statusViolation($code, false), $code);
        }

        foreach ([
            'FollowUpItem::query()->open()->count();',
            'FollowUpItem::query()->closed()->get();',
            "FollowUpItem::query()->where('asset_id', \$id)->count();",
            "PurchaseOrder::query()->where('status', 'terbit')->count();",
        ] as $code) {
            $this->assertFalse($this->statusViolation($code, false), $code);
        }

        $this->assertFalse($this->statusViolation("FollowUpItem::query()->where('status', 'terbuka');", true), 'Builder boleh.');
    }

    public function test_k22_the_read_only_follow_up_files_hold_no_lock_transaction_or_scope_bypass(): void
    {
        $sources = $this->appSources();
        $violations = [];

        foreach (self::READERS as $file) {
            $this->assertArrayHasKey($file, $sources, "Berkas pembaca {$file} hilang (nama terkunci).");

            if (preg_match(self::READER_BANS, $sources[$file], $m) === 1) {
                $violations[$file] = $m[0];
            }
        }

        $this->assertSame([], $violations, 'Berkas baca-saja tanpa kunci, transaksi, DB::table, atau pelepas scope: '.json_encode($violations));
    }

    public function test_k22_the_pattern_recognises_each_forbidden_form(): void
    {
        foreach ([
            'FollowUpItem::query()->lockForUpdate()->find($id);',
            'FollowUpItem::query()->sharedLock()->get();',
            'DB::transaction(fn () => 1);',
            "DB::table('follow_up_items')->get();",
            'TenantContext::runWithout(fn () => 1);',
            '$context->runWithout(fn () => 1);',
            'FollowUpItem::query()->withoutGlobalScopes()->get();',
            'FollowUpItem::query()->withoutGlobalScope(TenantScope::class)->get();',
        ] as $code) {
            $this->assertSame(1, preg_match(self::READER_BANS, $code), $code);
        }

        foreach ([
            'FollowUpItem::query()->open()->paginate(25);',
            'VendorStatusProposal::query()->pendingInTenant()->get();',
            '$closer->close($item, $user, $note);',
        ] as $code) {
            $this->assertSame(0, preg_match(self::READER_BANS, $code), $code);
        }
    }
}
