<?php

namespace Tests\Feature\Users;

use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

/**
 * `PasswordPolicy::strongRule()` (jalur D, checkpoint D.2, G-356; katalog T27): aturan kuat produksi diekstrak
 * supaya `users:bootstrap-admin` dapat memakainya di lingkungan mana pun TANPA menggeser aturan produksi
 * (`rule()` di produksi) maupun teks syaratnya (`requirementLines()`).
 */
class StrongPasswordRuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * Pemeriksaan kata sandi bocor dipalsukan: `$body` kosong = tidak ada yang bocor.
     */
    private function fakePwned(string $body = ''): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response($body, 200)]);
    }

    private function passes(Password $rule, string $password): bool
    {
        return Validator::make(['password' => $password], ['password' => ['required', 'string', $rule]])->passes();
    }

    /**
     * Matriks batas kata sandi kuat; tiap baris gagal TEPAT pada satu syarat.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    private function matrix(): array
    {
        return [
            'lolos penuh (12 karakter)' => ['Abcdef1!ghij', true],
            '11 karakter' => ['Abcdef1!ghi', false],
            'tanpa huruf besar' => ['abcdef1!ghij', false],
            'tanpa huruf kecil' => ['ABCDEF1!GHIJ', false],
            'tanpa angka' => ['Abcdefg!hijk', false],
            'tanpa simbol' => ['Abcdef12ghij', false],
        ];
    }

    public function test_t27_the_production_rule_is_exactly_the_strong_rule(): void
    {
        $this->fakePwned();
        $this->app['env'] = 'production';

        $production = PasswordPolicy::rule();
        $this->assertInstanceOf(Password::class, $production);
        $this->assertEquals(PasswordPolicy::strongRule(), $production);

        foreach ($this->matrix() as $label => [$password, $expected]) {
            $this->assertSame($expected, $this->passes($production, $password), "rule() di produksi: {$label}");
            $this->assertSame($expected, $this->passes(PasswordPolicy::strongRule(), $password), "strongRule(): {$label}");
        }
    }

    public function test_t27b_the_strong_rule_rejects_a_leaked_password_and_asks_the_network_exactly_once(): void
    {
        $password = 'Abcdef1!ghij';
        $this->fakePwned(substr(strtoupper(sha1($password)), 5).":4\n");

        $this->assertFalse($this->passes(PasswordPolicy::strongRule(), $password));
        Http::assertSentCount(1);
    }

    public function test_t27c_the_strong_rule_does_not_depend_on_the_environment(): void
    {
        $this->fakePwned();

        foreach (['testing', 'local', 'staging', 'production'] as $environment) {
            $this->app['env'] = $environment;

            foreach ($this->matrix() as $label => [$password, $expected]) {
                $this->assertSame($expected, $this->passes(PasswordPolicy::strongRule(), $password), "{$environment}: {$label}");
            }
        }
    }

    public function test_t27d_outside_production_the_default_rule_stays_the_lenient_one(): void
    {
        $this->app['env'] = 'staging';

        $this->assertNull(PasswordPolicy::rule());
        $this->assertTrue($this->passes(Password::default(), 'abcdefgh'), 'Bawaan non-produksi: 8 karakter cukup.');
        $this->assertFalse($this->passes(Password::default(), 'abcdefg'));
    }

    public function test_t27e_the_requirement_lines_are_unchanged(): void
    {
        $this->app['env'] = 'production';
        $production = [
            ['key' => 'requirement_min_length', 'replacements' => ['min' => 12]],
            ['key' => 'requirement_mixed_case'],
            ['key' => 'requirement_letters_numbers'],
            ['key' => 'requirement_symbols'],
            ['key' => 'requirement_uncompromised'],
        ];

        $this->assertSame($production, PasswordPolicy::requirementLines());
        $this->assertSame($production, PasswordPolicy::strongRequirementLines());

        $this->app['env'] = 'staging';
        $this->assertSame([['key' => 'requirement_min_length', 'replacements' => ['min' => 8]]], PasswordPolicy::requirementLines());
        $this->assertSame($production, PasswordPolicy::strongRequirementLines(), 'Teks syarat kuat tidak bergantung pada lingkungan.');

        foreach ($production as $line) {
            $this->assertTrue(Lang::has('ui.password_change.'.$line['key']), "Kunci teks {$line['key']} harus ada di lang/id/ui.php.");
        }
    }

    public function test_a_network_failure_in_the_leak_check_does_not_block_a_strong_password(): void
    {
        // Menjaga asumsi G-356: framework menganggap kegagalan jaringan sebagai "tidak bocor" (`NotPwnedVerifier::search()`).
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 500)]);

        $this->assertTrue($this->passes(PasswordPolicy::strongRule(), 'Abcdef1!ghij'));
        Http::assertSentCount(1);
    }
}
