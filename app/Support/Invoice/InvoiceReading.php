<?php

namespace App\Support\Invoice;

/**
 * Hasil baca satu invoice (checkpoint 4.2b). Nilai uang dalam sen (bilangan
 * bulat, DD-18: uang tidak pernah pecahan biner). Semua isian bisa kosong;
 * petugas yang menyunting dan mengonfirmasi di SCR-C07 (FR-05 tahap 4).
 *
 * @phpstan-type Line array{name: string, quantity: int, amount_cents: int|null, brand: string|null, model_type: string|null, serial_numbers: list<string>}
 */
final class InvoiceReading
{
    /**
     * @param  list<array{name: string, quantity: int, amount_cents: int|null, brand: string|null, model_type: string|null, serial_numbers: list<string>}>  $lines  `amount_cents` = jumlah seluruh baris (kuantitas x harga satuan)
     */
    public function __construct(
        public readonly ?string $invoiceNumber,
        public readonly ?string $invoiceDate,
        public readonly ?string $supplierName,
        public readonly ?int $totalCents,
        public readonly array $lines,
    ) {}

    /**
     * @return array{invoice_number: string|null, invoice_date: string|null, supplier_name: string|null, total_cents: int|null, lines: list<array{name: string, quantity: int, amount_cents: int|null, brand: string|null, model_type: string|null, serial_numbers: list<string>}>}
     */
    public function toArray(): array
    {
        return [
            'invoice_number' => $this->invoiceNumber,
            'invoice_date' => $this->invoiceDate,
            'supplier_name' => $this->supplierName,
            'total_cents' => $this->totalCents,
            'lines' => $this->lines,
        ];
    }
}
