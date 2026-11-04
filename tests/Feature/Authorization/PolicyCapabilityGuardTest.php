<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CapabilityLiteralScanner;
use Tests\TestCase;

/**
 * @phpstan-import-type Finding from CapabilityLiteralScanner
 *
 * Penjaga statis kode kapabilitas yang ditulis literal di kode aplikasi (checkpoint 6.1, issue #202,
 * G-214; menutup utang Gate Fase 5 butir 2).
 *
 * Kapabilitas disambungkan lewat `Gate::after` (ADR-0003), jadi Policy memeriksa kodenya sendiri
 * lewat `AbilityResolver::has()`, yang memakai `in_array(..., strict: true)`: kode yang salah ketik
 * tidak melempar apa pun dan SELALU menolak. Tanpa penjaga ini kesalahan itu baru ketahuan saat
 * tombol hilang di produksi. Penjaga membandingkan setiap literal dengan tabel `permissions` yang
 * diisi `PermissionSeeder`, di PHP dengan kesamaan ketat (kolasi MySQL tidak peka huruf besar-kecil,
 * jadi JANGAN diganti dengan query `where('code', ...)->exists()`).
 *
 * Aturan: R1 semua literal berpola kode di app/Policies ada di tabel; R2 kode di Policy harus
 * literal; R3 literal pada `->has($x, '<lit>')` dan `allows/denies/check/authorize/can/cannot` di
 * seluruh app/ ada di tabel; T6 setiap method publik Policy memeriksa kapabilitas. Policy baru
 * otomatis ikut terpindai (rekursif, tanpa daftar berkas); kapabilitas baru wajib masuk
 * `PermissionSeeder` di PR yang sama.
 */
class PolicyCapabilityGuardTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = 'tests/Fixtures/Policies/CapabilityGuardFixturePolicy.php';

    /**
     * Literal yang berpola kode tetapi BUKAN kapabilitas (mis. kunci terjemahan bertitik di Policy).
     * Kosong dan harus tetap kosong kecuali ada alasan tertulis per butir.
     *
     * @return list<string>
     */
    private function nonCapabilityLiterals(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    private function permissionCodes(): array
    {
        $this->seed(PermissionSeeder::class);

        return array_values(array_map('strval', Permission::query()->pluck('code')->all()));
    }

    /**
     * @param  list<Finding>  $findings
     * @return list<Finding>
     */
    private function withoutAllowed(array $findings): array
    {
        return array_values(array_filter(
            $findings,
            fn (array $finding): bool => ! in_array($finding['code'], $this->nonCapabilityLiterals(), true),
        ));
    }

    private function lineContaining(string $relativePath, string $needle): int
    {
        foreach (file(base_path($relativePath)) ?: [] as $index => $text) {
            if (str_contains($text, $needle)) {
                return $index + 1;
            }
        }

        $this->fail("Teks [{$needle}] tidak ditemukan di {$relativePath}.");
    }

    private function fixtureLine(string $marker): int
    {
        foreach (file(base_path(self::FIXTURE)) ?: [] as $index => $text) {
            if (str_contains($text, "// penanda:{$marker}")) {
                return $index + 1;
            }
        }

        $this->fail("Penanda [{$marker}] tidak ditemukan di fixture.");
    }

    /**
     * @param  list<Finding>  $findings
     * @return list<string>
     */
    private function codesOf(array $findings): array
    {
        return array_values(array_unique(array_map(fn (array $finding): string => (string) $finding['code'], $findings)));
    }

    // =============================================================================
    // T1 -- app/Policies lulus pada keadaan sekarang (R1 + R2)
    // =============================================================================

    public function test_t1_every_capability_literal_in_app_policies_exists_in_the_permissions_table(): void
    {
        $codes = $this->permissionCodes();

        $scan = CapabilityLiteralScanner::scan(app_path('Policies'), base_path(), policyMode: true);
        $findings = $this->withoutAllowed($scan['findings']);

        $violations = CapabilityLiteralScanner::violations($findings, $codes);
        $this->assertSame([], $violations, "Pelanggaran kapabilitas Policy:\n".CapabilityLiteralScanner::message($violations));

        // Lulus palsu: pemindai tak menemukan apa pun. Batas bawah dan himpunan wajib menutupnya.
        $this->assertGreaterThanOrEqual(3, count($scan['files']));
        foreach (['AssetPolicy', 'InterTenantTransferPolicy', 'PartnerPolicy'] as $policy) {
            $this->assertContains("app/Policies/{$policy}.php", $scan['files']);
        }

        $this->assertGreaterThanOrEqual(14, $scan['calls']);

        $required = [
            'asset.view', 'asset.status.update-outside-audit', 'asset.manage', 'asset.child-item.manage', 'asset.move',
            'asset.loan.record', 'asset.grant.inter-tenant', 'asset.grant.sign', 'asset.grant.final.upload',
            'asset.bulk-draft', 'master.partner.manage',
        ];
        $this->assertSame([], array_values(array_diff($required, $this->codesOf($findings))), 'Kode Policy yang diharapkan tidak ditemukan pemindai.');

        // Dua literal pada satu baris tetap dua temuan; has() tanpa argumen bukan kapabilitas.
        // Nomor baris dicari lewat ISI berkas (tahan sisipan baris), bukan angka mati.
        $transferLine = $this->lineContaining('app/Policies/InterTenantTransferPolicy.php', "'asset.grant.sign'");
        $partnerLine = $this->lineContaining('app/Policies/PartnerPolicy.php', 'tenantContext->has()');
        $transfer = array_values(array_filter(
            $findings,
            fn (array $finding): bool => $finding['file'] === 'app/Policies/InterTenantTransferPolicy.php' && $finding['line'] === $transferLine,
        ));
        $this->assertSame(['asset.grant.inter-tenant', 'asset.grant.sign'], array_column($transfer, 'code'));

        $partnerLines = array_column(array_filter($findings, fn (array $finding): bool => $finding['file'] === 'app/Policies/PartnerPolicy.php'), 'line');
        $this->assertNotContains($partnerLine, $partnerLines);
    }

    // =============================================================================
    // T2 -- kontrol positif: fixture berisi pelanggaran yang HARUS ditemukan
    // =============================================================================

    public function test_t2_the_scanner_finds_exactly_the_planted_violations_in_the_fixture(): void
    {
        $codes = $this->permissionCodes();

        $scan = CapabilityLiteralScanner::scan(base_path('tests/Fixtures/Policies'), base_path(), policyMode: true);
        $this->assertSame([self::FIXTURE], $scan['files']);

        $violations = CapabilityLiteralScanner::violations($scan['findings'], $codes);

        $violation = fn (string $marker, ?string $code, string $kind): array => [
            'file' => self::FIXTURE, 'line' => $this->fixtureLine($marker), 'code' => $code, 'kind' => $kind,
        ];

        $expected = [
            $violation('f', 'asset.konstanta-salah', 'literal'),
            $violation('b', 'asset.vew', 'literal'),
            $violation('d', null, 'dynamic'),
            $violation('e', null, 'dynamic'),
            $violation('g', 'Asset.View', 'literal'),
            $violation('h', 'asset.loan_record', 'literal'),
            $violation('j', 'asset.bogus-method', 'literal'),
        ];
        usort($expected, fn (array $left, array $right): int => $left['line'] <=> $right['line']);

        $this->assertSame($expected, $violations);

        // Pemanggilan sah (a, c) ditemukan dan lolos; komentar (k) dan has() tanpa argumen (i) tidak ikut.
        $valid = array_values(array_filter($scan['findings'], fn (array $finding): bool => $finding['kind'] === 'literal' && in_array($finding['code'], $codes, true)));
        $this->assertSame(
            [$this->fixtureLine('a') => 'asset.view', $this->fixtureLine('c') => 'asset.manage'],
            array_column($valid, 'code', 'line'),
        );
        $this->assertNotContains('asset.bogus-comment', $this->codesOf($scan['findings']));
        $this->assertNotContains($this->fixtureLine('i'), array_column($scan['findings'], 'line'));
    }

    // =============================================================================
    // T3 -- Policy baru (di subfolder, tanpa didaftarkan) otomatis ikut terpindai
    // =============================================================================

    public function test_t3_a_new_policy_in_a_nested_folder_is_scanned_without_registering_it(): void
    {
        $codes = $this->permissionCodes();
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'capability-guard-'.bin2hex(random_bytes(4));
        mkdir($root.DIRECTORY_SEPARATOR.'Nested', 0777, true);

        try {
            file_put_contents(
                $root.DIRECTORY_SEPARATOR.'Nested'.DIRECTORY_SEPARATOR.'ProbePolicy.php',
                // Kutip ganda sengaja ditulis di berkas sementara: Pint mengubahnya di berkas repo.
                "<?php\n\nclass ProbePolicy\n{\n    public function cancel(\$user, \$abilityResolver): bool\n    {\n        return \$abilityResolver->has(\$user, 'zzz.probe-cancel')\n            && \$abilityResolver->has(\$actor, \"zzz.probe-revoke\");\n    }\n}\n",
            );

            $scan = CapabilityLiteralScanner::scan($root, $root, policyMode: true);
            $violations = CapabilityLiteralScanner::violations($scan['findings'], $codes);

            $this->assertSame(['Nested/ProbePolicy.php'], $scan['files']);
            $this->assertSame(
                "Nested/ProbePolicy.php:7 [zzz.probe-cancel] tidak ada di tabel permissions\nNested/ProbePolicy.php:8 [zzz.probe-revoke] tidak ada di tabel permissions",
                CapabilityLiteralScanner::message($violations),
            );
        } finally {
            unlink($root.DIRECTORY_SEPARATOR.'Nested'.DIRECTORY_SEPARATOR.'ProbePolicy.php');
            rmdir($root.DIRECTORY_SEPARATOR.'Nested');
            rmdir($root);
        }
    }

    // =============================================================================
    // T7 -- method bernama kata kunci semi-cadangan (`print`) tetap terpindai (6.6a)
    // =============================================================================

    public function test_t7_a_public_policy_method_named_like_a_reserved_word_is_still_checked_by_t6(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'capability-guard-'.bin2hex(random_bytes(4));
        mkdir($root, 0777, true);

        try {
            file_put_contents(
                $root.DIRECTORY_SEPARATOR.'ReservedPolicy.php',
                "<?php\n\nclass ReservedPolicy\n{\n    public function print(\$user): bool\n    {\n        return \$this->helper(\$user);\n    }\n\n    public function list(\$user, \$abilityResolver): bool\n    {\n        return \$abilityResolver->has(\$user, 'maintenance.view');\n    }\n}\n",
            );

            $scan = CapabilityLiteralScanner::scan($root, $root, policyMode: true);
            $byName = array_column($scan['methods'], 'has_capability_call', 'method');

            $this->assertSame(['print' => false, 'list' => true], $byName);
        } finally {
            unlink($root.DIRECTORY_SEPARATOR.'ReservedPolicy.php');
            rmdir($root);
        }
    }

    // =============================================================================
    // T4 -- format pesan
    // =============================================================================

    public function test_t4_the_failure_message_names_file_line_and_code_with_forward_slashes(): void
    {
        $scan = CapabilityLiteralScanner::scan(base_path('tests/Fixtures/Policies'), base_path(), policyMode: true);
        $message = CapabilityLiteralScanner::message(CapabilityLiteralScanner::violations($scan['findings'], $this->permissionCodes()));

        $this->assertStringContainsString(self::FIXTURE.':'.$this->fixtureLine('b').' [asset.vew] tidak ada di tabel permissions', $message);
        $this->assertStringContainsString(self::FIXTURE.':'.$this->fixtureLine('d').' kode kapabilitas tidak literal', $message);
        $this->assertStringNotContainsString('\\', $message);
        $this->assertCount(7, explode("\n", $message));
    }

    // =============================================================================
    // T5 -- literal kapabilitas di seluruh app/ (R3)
    // =============================================================================

    public function test_t5_every_capability_literal_checked_anywhere_in_app_exists_in_the_permissions_table(): void
    {
        $codes = $this->permissionCodes();

        $scan = CapabilityLiteralScanner::scan(app_path(), base_path(), policyMode: false);

        $violations = CapabilityLiteralScanner::violations($scan['findings'], $codes);
        $this->assertSame([], $violations, "Pelanggaran kapabilitas di app/:\n".CapabilityLiteralScanner::message($violations));

        $outsidePolicies = array_values(array_filter($scan['findings'], fn (array $finding): bool => ! str_starts_with($finding['file'], 'app/Policies/')));

        $this->assertGreaterThanOrEqual(42, count($outsidePolicies), 'Pemindaian app/ diam-diam kosong.');
        $this->assertSame([], array_filter($scan['findings'], fn (array $finding): bool => $finding['kind'] !== 'literal'), 'Argumen dinamis di luar Policy tidak boleh dilaporkan.');

        $used = $this->codesOf($outsidePolicies);
        foreach (['movement.view', 'master.other.manage', 'user-role.manage', 'asset.scan-qr'] as $required) {
            $this->assertContains($required, $used, "Tidak ada pemeriksaan literal [{$required}] yang ditemukan di app/.");
        }
    }

    // =============================================================================
    // T6 -- setiap method publik Policy memeriksa kapabilitasnya sendiri (ADR-0003)
    // =============================================================================

    public function test_t6_every_public_policy_method_checks_a_capability_itself(): void
    {
        $scan = CapabilityLiteralScanner::scan(app_path('Policies'), base_path(), policyMode: true);

        $public = array_values(array_filter($scan['methods'], fn (array $method): bool => $method['public'] && $method['method'] !== '__construct'));

        // Gate::after memutuskan Policy lebih dulu, jadi method tanpa pemeriksaan = terbuka bagi semua.
        $without = array_map(
            fn (array $method): string => "{$method['file']}:{$method['line']} {$method['method']}() tidak memeriksa kapabilitas",
            array_filter($public, fn (array $method): bool => ! $method['has_capability_call']),
        );
        $this->assertSame([], array_values($without), implode("\n", $without));

        $this->assertGreaterThanOrEqual(12, count($public), 'Pemindaian method Policy diam-diam kosong.');
        $names = array_column($public, 'method');
        foreach (['view', 'move', 'viewGrantDocument', 'receiveGrant', 'manage'] as $method) {
            $this->assertContains($method, $names);
        }
        $this->assertNotContains('isOriginGrant', $names, 'Method protected tidak boleh dihitung publik.');
    }
}
