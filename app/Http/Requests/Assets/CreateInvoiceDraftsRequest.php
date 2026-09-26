<?php

namespace App\Http\Requests\Assets;

use App\Support\Invoice\InvoiceDraftBuilder;
use App\Support\Invoice\InvoiceFiles;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Hasil pemilahan invoice (SCR-C08), checkpoint 4.2b. Aturan pemilahan:
 * minimal satu baris dijadikan aset, jumlah unit paling banyak 100 (BR-157),
 * dan jumlah seluruh baris wajib sama persis dengan nilai invoice (UI
 * Blueprint SCR-C08, ST-P2 "total pilihan tidak sama dengan nilai invoice").
 */
class CreateInvoiceDraftsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invoice_path' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! app(InvoiceFiles::class)->existsForTenant($value, app(TenantContext::class)->id())) {
                    $fail('validation.custom.invoice.file_missing')->translate();
                }
            }],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'total' => ['required', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,2'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.name' => ['required', 'string', 'max:150'],
            'lines.*.quantity' => ['required', 'integer', 'between:1,999'],
            'lines.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,2'],
            'lines.*.kind' => ['required', 'in:asset,other_cost'],
            'lines.*.brand' => ['nullable', 'string', 'max:100'],
            'lines.*.model_type' => ['nullable', 'string', 'max:100'],
            'lines.*.serial_numbers' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lines = $this->normalizedLines();
            $assetLines = array_filter($lines, fn (array $line): bool => $line['kind'] === 'asset');
            $units = array_sum(array_column($assetLines, 'quantity'));

            if ($assetLines === []) {
                $validator->errors()->add('lines', __('validation.custom.invoice.no_asset_line'));
            } elseif ($units > InvoiceDraftBuilder::MAX_UNITS) {
                $validator->errors()->add('lines', __('validation.custom.invoice.too_many_units', ['max' => InvoiceDraftBuilder::MAX_UNITS]));
            }

            if (array_sum(array_column($lines, 'amount_cents')) !== $this->cents($this->input('total'))) {
                $validator->errors()->add('total', __('validation.custom.invoice.total_mismatch'));
            }
        }];
    }

    /**
     * Data siap dipakai {@see InvoiceDraftBuilder::create()}.
     *
     * @return array{invoice_path: string, invoice_number: ?string, purchase_date: ?string, lines: list<array{name: string, quantity: int, amount_cents: int, kind: string, brand: ?string, model_type: ?string, serial_numbers: ?string}>}
     */
    public function draftData(): array
    {
        $number = $this->validated('invoice_number');
        $date = $this->validated('purchase_date');

        return [
            'invoice_path' => (string) $this->validated('invoice_path'),
            'invoice_number' => is_string($number) && trim($number) !== '' ? trim($number) : null,
            'purchase_date' => is_string($date) && $date !== '' ? $date : null,
            'lines' => $this->normalizedLines(),
        ];
    }

    /**
     * @return list<array{name: string, quantity: int, amount_cents: int, kind: string, brand: ?string, model_type: ?string, serial_numbers: ?string}>
     */
    protected function normalizedLines(): array
    {
        $lines = [];

        foreach ((array) $this->input('lines', []) as $line) {
            $lines[] = [
                'name' => trim((string) preg_replace('/\s+/u', ' ', (string) ($line['name'] ?? ''))),
                'quantity' => (int) ($line['quantity'] ?? 1),
                'amount_cents' => $this->cents($line['amount'] ?? 0),
                'kind' => (string) ($line['kind'] ?? ''),
                'brand' => $this->tidy($line['brand'] ?? null),
                'model_type' => $this->tidy($line['model_type'] ?? null),
                'serial_numbers' => $this->tidy($line['serial_numbers'] ?? null),
            ];
        }

        return $lines;
    }

    protected function tidy(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = trim((string) preg_replace('/[ \t]+/u', ' ', $value));

        return $clean === '' ? null : $clean;
    }

    /**
     * Rupiah (teks atau angka) menjadi sen tanpa bilangan pecahan biner.
     */
    protected function cents(mixed $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
