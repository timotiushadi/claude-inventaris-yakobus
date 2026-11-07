<?php

namespace Tests\Unit\WorkSessions;

use App\Support\WorkSessions\WorkSessionToken;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 6.7a, W4 -- bentuk, sidik, penguraian, dan pembatas kebocoran {@see WorkSessionToken} (ADR-0013 butir 4).
 * Test unit murni, tanpa database.
 */
class WorkSessionTokenTest extends TestCase
{
    public function test_w4_two_hundred_tokens_match_the_shape_and_are_unique(): void
    {
        $seen = [];

        for ($i = 0; $i < 200; $i++) {
            $text = WorkSessionToken::generate('SY')->reveal();
            $this->assertMatchesRegularExpression('/\ASY\.[A-Za-z0-9]{48}\z/', $text);
            $seen[$text] = true;
        }

        $this->assertCount(200, $seen);
    }

    public function test_w4_the_hash_is_sha256_lowercase_hex_of_the_secret_alone(): void
    {
        $token = WorkSessionToken::generate('JP');
        $secret = substr($token->reveal(), 3);

        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $token->hash());
        $this->assertSame(hash('sha256', $secret), $token->hash());
        $this->assertSame(WorkSessionToken::hashSecret($secret), $token->hash());
        $this->assertNotSame(hash('sha256', $token->reveal()), $token->hash(), 'Kode tenant tidak ikut di sidik.');
    }

    public function test_w4_parse_round_trips_a_generated_token(): void
    {
        $token = WorkSessionToken::generate('AG');
        $parsed = WorkSessionToken::parse($token->reveal());

        $this->assertNotNull($parsed);
        $this->assertSame('AG', $parsed['code']);
        $this->assertSame($token->hash(), WorkSessionToken::hashSecret($parsed['secret']));
        $this->assertSame($token->reveal(), $parsed['code'].'.'.$parsed['secret']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function malformed(): array
    {
        $secret = str_repeat('a', 48);

        return [
            'kode huruf kecil' => ['sy.'.$secret],
            'rahasia 47' => ['SY.'.str_repeat('a', 47)],
            'rahasia 49' => ['SY.'.str_repeat('a', 49)],
            'spasi di depan' => [' SY.'.$secret],
            'spasi di belakang' => ['SY.'.$secret.' '],
            'baris baru di belakang' => ['SY.'.$secret."\n"],
            'karakter plus' => ['SY.'.str_repeat('a', 47).'+'],
            'karakter garis miring' => ['SY.'.str_repeat('a', 47).'/'],
            'unicode' => ['SY.'.str_repeat('a', 47).'é'],
            'titik ganda' => ['SY..'.$secret],
            'dua titik' => ['SY.'.str_repeat('a', 24).'.'.str_repeat('a', 23)],
            'tanpa kode' => ['.'.$secret],
            'tanpa titik' => ['SY'.$secret],
            'kode angka' => ['S1.'.$secret],
            'kode terlalu panjang' => ['ABCDEFGHI.'.$secret],
            'kosong' => [''],
        ];
    }

    #[DataProvider('malformed')]
    public function test_w4_parse_rejects_malformed_text(string $raw): void
    {
        $this->assertNull(WorkSessionToken::parse($raw));
    }

    public function test_w4_a_lowercase_or_invalid_tenant_code_cannot_generate(): void
    {
        foreach (['sy', 'sY', 'S1', '', 'ABCDEFGHI', 'SY '] as $code) {
            try {
                WorkSessionToken::generate($code);
                $this->fail("generate('{$code}') seharusnya ditolak.");
            } catch (LogicException $e) {
                $this->assertStringContainsString('huruf besar', $e->getMessage());
            }
        }

        // Kontrol positif: panjang batas diterima.
        $this->assertNotNull(WorkSessionToken::parse(WorkSessionToken::generate('ABCDEFGH')->reveal()));
    }

    public function test_w4_the_secret_never_appears_in_dumps_json_or_casts(): void
    {
        $token = WorkSessionToken::generate('SY');
        $secret = substr($token->reveal(), 3);

        $this->assertStringNotContainsString($secret, var_export($token, true));
        $this->assertStringNotContainsString($secret, print_r($token, true));
        $this->assertStringNotContainsString($secret, json_encode($token, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($secret, json_encode((array) $token, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
        $this->assertStringNotContainsString($secret, (string) json_encode(get_object_vars($token)));

        ob_start();
        var_dump($token);
        $this->assertStringNotContainsString($secret, (string) ob_get_clean());

        // Kontrol positif: reveal() memang memuatnya (tes tidak lulus palsu karena rahasia kosong).
        $this->assertStringContainsString($secret, $token->reveal());
    }

    public function test_w4_serialization_throws(): void
    {
        $this->expectException(LogicException::class);
        serialize(WorkSessionToken::generate('SY'));
    }

    public function test_w4_hash_secret_accepts_only_exactly_48_alphanumeric_characters(): void
    {
        $this->assertSame(hash('sha256', str_repeat('a', 48)), WorkSessionToken::hashSecret(str_repeat('a', 48)));

        foreach ([str_repeat('a', 47), str_repeat('a', 49), str_repeat('a', 47).'-', str_repeat('a', 47)."\n", ''] as $bad) {
            try {
                WorkSessionToken::hashSecret($bad);
                $this->fail('Rahasia cacat harus ditolak: '.strlen($bad));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_w4_an_exception_trace_does_not_carry_the_secret(): void
    {
        $secret = str_repeat('Z', 47).'!';

        // php.ini produksi (dan CI) memakai zend.exception_ignore_args=On: trace tanpa
        // argumen sama sekali, sehingga asersi di bawah lulus palsu. Paksa argumen ikut
        // dicatat supaya #[SensitiveParameter] benar-benar yang menyensornya.
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            WorkSessionToken::hashSecret($secret);
            $this->fail('Rahasia yang cacat harus ditolak.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringNotContainsString($secret, $e->getTraceAsString());
            $this->assertStringNotContainsString($secret, $e->getMessage());
            $this->assertStringContainsString('SensitiveParameterValue', $e->getTraceAsString());
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }
}
