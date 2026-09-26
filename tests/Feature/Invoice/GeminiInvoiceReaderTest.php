<?php

namespace Tests\Feature\Invoice;

use App\Contracts\Invoice\InvoiceReader;
use App\Support\Invoice\GeminiInvoiceReader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Checkpoint 4.2b -- pembaca invoice Gemini (ADR-0011, BR-117, BR-118). Tanpa
 * jaringan: seluruh panggilan dialihkan lewat `Http::fake`. Yang diuji bentuk
 * permintaan, penyaringan hasil, dan kegagalan yang selalu berujung `null`
 * (jatuh ke isian manual).
 */
class GeminiInvoiceReaderTest extends TestCase
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gemini.api_key' => 'kunci-uji-rahasia',
            'gemini.model' => 'gemini-3.8-flash',
            'gemini.thinking_level' => 'medium',
            'gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'gemini.fallback_model' => null,
            'gemini.retry_attempts' => 3,
            'gemini.retry_delay_ms' => 2000,
        ]);
        Sleep::fake();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function completed(array $data): array
    {
        return [
            'id' => 'int-1',
            'status' => 'completed',
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode($data)]]]],
        ];
    }

    private function reader(): InvoiceReader
    {
        return app(InvoiceReader::class);
    }

    public function test_the_reader_is_bound_to_gemini(): void
    {
        $this->assertInstanceOf(GeminiInvoiceReader::class, $this->reader());
    }

    public function test_it_parses_the_reading_into_cents_and_clean_lines(): void
    {
        Http::fake([self::URL => Http::response($this->completed([
            'invoice_number' => '  INV/2026/09/001 ',
            'invoice_date' => '2026-09-12',
            'supplier_name' => 'Toko  Sinar Jaya',
            'total' => 2300000,
            'lines' => [
                ['name' => 'Kursi Lipat', 'quantity' => 3, 'amount' => 1500000],
                ['name' => 'Ongkos kirim', 'quantity' => 1, 'amount' => '100000.50'],
                ['name' => '   ', 'quantity' => 1, 'amount' => 5],
            ],
        ]))]);

        $reading = $this->reader()->read('%PDF-isi', 'application/pdf');

        $this->assertSame('INV/2026/09/001', $reading->invoiceNumber);
        $this->assertSame('2026-09-12', $reading->invoiceDate);
        $this->assertSame('Toko Sinar Jaya', $reading->supplierName);
        $this->assertSame(230000000, $reading->totalCents);
        $this->assertSame([
            ['name' => 'Kursi Lipat', 'quantity' => 3, 'amount_cents' => 150000000, 'brand' => null, 'model_type' => null, 'serial_numbers' => []],
            ['name' => 'Ongkos kirim', 'quantity' => 1, 'amount_cents' => 10000050, 'brand' => null, 'model_type' => null, 'serial_numbers' => []],
        ], $reading->lines);
    }

    public function test_the_request_carries_model_thinking_level_schema_and_the_file(): void
    {
        Http::fake([self::URL => Http::response($this->completed(['lines' => []]))]);

        $this->reader()->read('isi-gambar', 'image/png');
        $this->reader()->read('isi-pdf', 'application/pdf');

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            $body = $request->data();
            $file = $body['input'][1];

            return $request->url() === self::URL
                && $request->hasHeader('x-goog-api-key', 'kunci-uji-rahasia')
                && $body['model'] === 'gemini-3.8-flash'
                && $body['store'] === false
                && $body['generation_config']['thinking_level'] === 'medium'
                && $body['response_format']['mime_type'] === 'application/json'
                && isset($body['response_format']['schema']['properties']['lines'])
                && $body['input'][0]['type'] === 'text'
                && $file['type'] === 'image'
                && $file['mime_type'] === 'image/png'
                && $file['data'] === base64_encode('isi-gambar');
        });
        Http::assertSent(fn (Request $request): bool => $request->data()['input'][1]['type'] === 'document');
    }

    public function test_the_prompt_asks_for_footer_costs_as_their_own_lines(): void
    {
        Http::fake([self::URL => Http::response($this->completed(['lines' => []]))]);

        $this->reader()->read('isi-gambar', 'image/png');

        Http::assertSent(function (Request $request): bool {
            $prompt = $request->data()['input'][0]['text'];

            return str_contains($prompt, 'PPN')
                && str_contains($prompt, 'ongkos kirim')
                && str_contains($prompt, 'baris tersendiri');
        });
    }

    public function test_the_shorthand_output_text_is_accepted_too(): void
    {
        Http::fake([self::URL => Http::response([
            'status' => 'completed',
            'output_text' => json_encode(['lines' => [['name' => 'Meja', 'amount' => 700000]]]),
        ])]);

        $this->assertSame('Meja', $this->reader()->read('x', 'image/jpeg')->lines[0]['name']);
    }

    public function test_implausible_values_are_dropped_rather_than_guessed(): void
    {
        Http::fake([self::URL => Http::response($this->completed([
            'invoice_date' => '2026-02-31',
            'total' => -5,
            'lines' => [['name' => 'Kursi', 'quantity' => 0, 'amount' => 'bukan angka']],
        ]))]);

        $reading = $this->reader()->read('x', 'image/jpeg');

        $this->assertNull($reading->invoiceDate);
        $this->assertNull($reading->totalCents);
        $this->assertSame([['name' => 'Kursi', 'quantity' => 1, 'amount_cents' => null, 'brand' => null, 'model_type' => null, 'serial_numbers' => []]], $reading->lines);
    }

    public function test_without_an_api_key_nothing_is_sent_and_the_result_is_null(): void
    {
        config(['gemini.api_key' => '']);
        Http::fake();

        $this->assertNull($this->reader()->read('x', 'image/jpeg'));
        Http::assertNothingSent();
    }

    public function test_every_failure_mode_falls_back_to_null(): void
    {
        $cases = [
            'kuota habis (429)' => Http::response(['error' => ['message' => 'quota']], 429),
            'galat server (500)' => Http::response('rusak', 500),
            'status gagal' => Http::response(['status' => 'failed']),
            'status tidak lengkap' => Http::response(['status' => 'incomplete', 'output_text' => '{}']),
            'balasan bukan JSON' => Http::response(['status' => 'completed', 'output_text' => 'maaf, tidak bisa']),
            'balasan kosong' => Http::response(['status' => 'completed', 'steps' => []]),
        ];

        foreach ($cases as $label => $response) {
            Http::fake([self::URL => $response]);

            $this->assertNull($this->reader()->read('x', 'image/jpeg'), $label);
        }

        Http::fake([self::URL => fn () => throw new ConnectionException('batas waktu')]);
        $this->assertNull($this->reader()->read('x', 'image/jpeg'), 'batas waktu');
    }

    public function test_a_busy_google_is_retried_with_growing_pauses_and_can_recover(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->push('sibuk', 503)
            ->push('sibuk', 503)
            ->push($this->completed(['invoice_number' => 'A-9', 'lines' => []]))]);

        $this->assertSame('A-9', $this->reader()->read('x', 'image/jpeg')->invoiceNumber);

        Http::assertSentCount(3);
        Sleep::assertSequence([Sleep::for(2000)->milliseconds(), Sleep::for(4000)->milliseconds()]);
    }

    public function test_it_gives_up_after_the_attempts_without_a_fallback_model(): void
    {
        Http::fake([self::URL => Http::response('sibuk', 503)]);

        $this->assertNull($this->reader()->read('x', 'image/jpeg'));
        Http::assertSentCount(3);
    }

    public function test_the_fallback_model_is_tried_when_the_main_model_stays_busy(): void
    {
        config(['gemini.fallback_model' => 'gemini-cadangan']);
        Http::fake([self::URL => Http::sequence()
            ->push('sibuk', 503)->push('sibuk', 503)->push('sibuk', 503)
            ->push($this->completed(['invoice_number' => 'B-1', 'lines' => []]))]);

        $this->assertSame('B-1', $this->reader()->read('x', 'image/jpeg')->invoiceNumber);

        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request): bool => $request->data()['model'] === 'gemini-cadangan');
    }

    public function test_client_errors_are_not_retried_and_do_not_reach_the_fallback(): void
    {
        config(['gemini.fallback_model' => 'gemini-cadangan']);
        Http::fake([self::URL => Http::response('kunci salah', 403)]);

        $this->assertNull($this->reader()->read('x', 'image/jpeg'));
        Http::assertSentCount(1);
    }

    public function test_zero_means_unreadable_and_becomes_empty_instead_of_a_number(): void
    {
        Http::fake([self::URL => Http::response($this->completed([
            'total' => 0,
            'lines' => [['name' => 'Kursi', 'quantity' => 1, 'amount' => 0]],
        ]))]);

        $reading = $this->reader()->read('x', 'image/jpeg');

        $this->assertNull($reading->totalCents);
        $this->assertNull($reading->lines[0]['amount_cents']);
    }

    public function test_brand_model_and_serial_numbers_are_read_and_cleaned_per_line(): void
    {
        Http::fake([self::URL => Http::response($this->completed(['lines' => [[
            'name' => 'Laptop',
            'quantity' => 2,
            'amount' => 20000000,
            'brand' => '  Asus ',
            'model_type' => 'Vivobook   14',
            'serial_numbers' => ['SN-001', ' SN-002 ', '', 5, ['x']],
        ]]]))]);

        $line = $this->reader()->read('x', 'image/jpeg')->lines[0];

        $this->assertSame('Asus', $line['brand']);
        $this->assertSame('Vivobook 14', $line['model_type']);
        $this->assertSame(['SN-001', 'SN-002', '5'], $line['serial_numbers']);
    }

    public function test_the_prompt_and_schema_ask_for_brand_model_and_serial_numbers(): void
    {
        Http::fake([self::URL => Http::response($this->completed(['lines' => []]))]);

        $this->reader()->read('x', 'image/jpeg');

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();
            $item = $body['response_format']['schema']['properties']['lines']['items']['properties'];

            return str_contains($body['input'][0]['text'], 'serial_numbers')
                && isset($item['brand'], $item['model_type'], $item['serial_numbers']);
        });
    }
}
