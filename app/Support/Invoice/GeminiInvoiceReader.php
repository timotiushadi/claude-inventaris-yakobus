<?php

namespace App\Support\Invoice;

use App\Contracts\Invoice\InvoiceReader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Pembaca invoice lewat Gemini API (ADR-0011, checkpoint 4.2b). Memakai
 * Interactions API (`POST {base}/interactions`), model dan tingkat berpikir dari
 * `config/gemini.php`.
 *
 * Yang dikirim ke Google hanya berkas invoice dan perintah bacanya. `store`
 * diset `false` supaya interaksi tidak disimpan di sisi Google lebih lama dari
 * yang perlu. Hasil mentah tidak disimpan di sini maupun di database (BR-117);
 * pemanggil hanya menerima {@see InvoiceReading} untuk ditinjau petugas.
 *
 * Semua kegagalan -- kunci kosong, jaringan, batas waktu, kuota habis (429),
 * status bukan `completed`, balasan tidak berbentuk JSON yang diminta --
 * mengembalikan `null` (ADR-0011 butir 6). Yang dicatat di log hanya jenis
 * kegagalannya, tidak pernah isi invoice, balasan, atau kunci.
 */
class GeminiInvoiceReader implements InvoiceReader
{
    private const MAX_LINES = 50;

    private const PROMPT = <<<'TXT'
Baca invoice atau nota pembelian pada berkas ini (bahasa Indonesia). Kembalikan HANYA data yang benar-benar tercetak; jangan menebak. Bila suatu isian tidak terbaca atau tidak ada, kosongkan (teks kosong atau null).

- invoice_number: nomor nota/invoice.
- invoice_date: tanggal nota dalam format YYYY-MM-DD.
- supplier_name: nama toko atau perusahaan penjual.
- total: jumlah akhir yang harus dibayar (sudah termasuk pajak dan ongkos kirim), dalam Rupiah, hanya angka (tanpa Rp, titik ribuan, atau koma).
- lines: setiap baris rincian pada nota. Biaya yang tercetak di bagian bawah nota (PPN/pajak, ongkos kirim, biaya pemasangan, biaya layanan, biaya lain, pembulatan) dijadikan baris tersendiri, dengan quantity 1 dan amount sebesar biayanya. Jangan masukkan subtotal atau total sebagai baris. Diskon tidak dijadikan baris negatif; kurangkan ke harga baris barang yang didiskon.
  - name: uraian barang persis seperti tertulis.
  - quantity: jumlah barang (bilangan bulat, 1 bila tidak tertulis).
  - amount: jumlah seluruh baris itu dalam Rupiah (jumlah x harga satuan), hanya angka.
  - brand: merek barang bila tercetak (mis. Asus, Yamaha); kosongkan bila tidak ada.
  - model_type: tipe atau model barang bila tercetak (mis. Vivobook 14); kosongkan bila tidak ada.
  - serial_numbers: daftar nomor seri bila tercetak, satu isian per unit; daftar kosong bila tidak ada. Jangan mengarang.

Bila sebuah angka tidak terbaca, tulis 0. Jangan mengarang angka pengganti seperti 9999 atau angka perkiraan.
TXT;

    public function read(string $contents, string $mimeType): ?InvoiceReading
    {
        $key = config('gemini.api_key');

        if (! is_string($key) || $key === '') {
            Log::info('Pembaca invoice dilewati: kunci Gemini belum diisi.');

            return null;
        }

        foreach ($this->models() as $model) {
            $response = $this->send($key, $model, $contents, $mimeType);

            if ($response === null) {
                return null;
            }

            if ($response->successful()) {
                return $this->parse($response);
            }

            Log::warning('Pembaca invoice gagal: status HTTP '.$response->status().'.');

            if (! $this->isOverloaded($response->status())) {
                return null;
            }
        }

        return null;
    }

    /**
     * Model utama, lalu model cadangan bila diisi dan berbeda.
     *
     * @return list<string>
     */
    protected function models(): array
    {
        $fallback = config('gemini.fallback_model');
        $models = [(string) config('gemini.model')];

        if (is_string($fallback) && $fallback !== '' && $fallback !== $models[0]) {
            $models[] = $fallback;
        }

        return $models;
    }

    protected function isOverloaded(int $status): bool
    {
        return in_array($status, [429, 500, 503, 504], true);
    }

    /**
     * Satu model, dengan percobaan ulang bila Google sibuk (500/503/504).
     * `null` bila tidak terhubung atau melewati batas waktu (tidak diulang,
     * supaya petugas tidak menunggu berlipat).
     */
    protected function send(string $key, string $model, string $contents, string $mimeType): ?Response
    {
        $attempts = max(1, (int) config('gemini.retry_attempts', 3));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $key])
                    ->acceptJson()
                    ->asJson()
                    ->timeout((int) config('gemini.timeout_seconds', 45))
                    ->post(rtrim((string) config('gemini.base_url'), '/').'/interactions', $this->payload($contents, $mimeType, $model));
            } catch (ConnectionException) {
                Log::warning('Pembaca invoice gagal: tidak terhubung atau melewati batas waktu.');

                return null;
            } catch (Throwable $e) {
                Log::warning('Pembaca invoice gagal: '.$e::class);

                return null;
            }

            if ($attempt < $attempts && in_array($response->status(), [500, 503, 504], true)) {
                Log::info("Pembaca invoice: Google sibuk (HTTP {$response->status()}), mengulang percobaan {$attempt}.");
                Sleep::for((int) config('gemini.retry_delay_ms', 2000) * $attempt)->milliseconds();

                continue;
            }

            return $response;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(string $contents, string $mimeType, string $model): array
    {
        return [
            'model' => $model,
            'store' => false,
            'input' => [
                ['type' => 'text', 'text' => self::PROMPT],
                [
                    'type' => $mimeType === 'application/pdf' ? 'document' : 'image',
                    'data' => base64_encode($contents),
                    'mime_type' => $mimeType,
                ],
            ],
            'generation_config' => ['thinking_level' => config('gemini.thinking_level')],
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => $this->schema(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'invoice_number' => ['type' => 'string'],
                'invoice_date' => ['type' => 'string'],
                'supplier_name' => ['type' => 'string'],
                'total' => ['type' => 'number'],
                'lines' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'quantity' => ['type' => 'integer'],
                            'amount' => ['type' => 'number'],
                            'brand' => ['type' => 'string'],
                            'model_type' => ['type' => 'string'],
                            'serial_numbers' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['name'],
                    ],
                ],
            ],
            'required' => ['lines'],
        ];
    }

    protected function parse(Response $response): ?InvoiceReading
    {
        $status = $response->json('status');

        if (is_string($status) && $status !== 'completed') {
            Log::warning("Pembaca invoice gagal: status interaksi [{$status}].");

            return null;
        }

        $decoded = json_decode($this->outputText($response), true);

        if (! is_array($decoded)) {
            Log::warning('Pembaca invoice gagal: balasan bukan JSON yang diminta.');

            return null;
        }

        $lines = [];

        foreach (array_slice(is_array($decoded['lines'] ?? null) ? $decoded['lines'] : [], 0, self::MAX_LINES) as $line) {
            $name = is_array($line) ? $this->text($line['name'] ?? null, 150) : null;

            if ($name === null) {
                continue;
            }

            $lines[] = [
                'name' => $name,
                'quantity' => max(1, min(999, (int) ($line['quantity'] ?? 1))),
                'amount_cents' => $this->cents($line['amount'] ?? null),
                'brand' => $this->text($line['brand'] ?? null, 100),
                'model_type' => $this->text($line['model_type'] ?? null, 100),
                'serial_numbers' => $this->serials($line['serial_numbers'] ?? null),
            ];
        }

        return new InvoiceReading(
            invoiceNumber: $this->text($decoded['invoice_number'] ?? null, 100),
            invoiceDate: $this->date($decoded['invoice_date'] ?? null),
            supplierName: $this->text($decoded['supplier_name'] ?? null, 150),
            totalCents: $this->cents($decoded['total'] ?? null),
            lines: $lines,
        );
    }

    /**
     * Teks keluaran model: langkah `model_output` berisi item `text`; bentuk
     * ringkas `output_text` dipakai bila ada.
     */
    protected function outputText(Response $response): string
    {
        $direct = $response->json('output_text');

        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        $text = '';

        foreach ((array) $response->json('steps', []) as $step) {
            if (! is_array($step) || ($step['type'] ?? null) !== 'model_output') {
                continue;
            }

            foreach ((array) ($step['content'] ?? []) as $item) {
                if (is_array($item) && ($item['type'] ?? null) === 'text' && is_string($item['text'] ?? null)) {
                    $text .= $item['text'];
                }
            }
        }

        return $text;
    }

    protected function text(mixed $value, int $max): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $clean === '' ? null : mb_substr($clean, 0, $max);
    }

    /**
     * @return list<string>
     */
    protected function serials(mixed $value): array
    {
        $serials = [];

        foreach (array_slice(is_array($value) ? $value : [], 0, 999) as $serial) {
            $clean = $this->text($serial, 100);

            if ($clean !== null) {
                $serials[] = $clean;
            }
        }

        return $serials;
    }

    protected function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = Carbon::createFromFormat('Y-m-d', $value);

        return $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Rupiah (angka atau teks angka) menjadi sen. Nilai nol, negatif, atau bukan
     * angka dibuang (nol = tidak terbaca): petugas mengisi sendiri.
     */
    protected function cents(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        if (! is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return (int) round(((float) $value) * 100);
    }
}
