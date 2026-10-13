<?php

namespace App\Support\Invoice;

use App\Enums\AcquisitionSource;
use App\Models\Asset;
use App\Models\AssetDraft;
use Illuminate\Support\Facades\DB;

/**
 * Mengubah hasil pemilahan invoice (SCR-C08) menjadi draft aset, checkpoint
 * 4.2b. Satu unit fisik = satu draft (BR-110): baris berjumlah 3 menjadi 3
 * draft. Keputusan pemilik proyek 25 September 2026 -- fitur satu draft berisi
 * banyak unit menunggu Input Massal (4.3).
 *
 * Aturan uang, seluruhnya dalam sen supaya jumlah tetap persis sama dengan
 * invoice (BR-115, NFR-16, DD-18):
 *
 * - Harga barang satu baris dibagi rata ke unit-unitnya; sisa pembulatan
 *   masuk ke unit pertama baris itu.
 * - Biaya lain-lain (baris bertanda `other_cost`) dijumlahkan lalu dibagi rata
 *   ke SELURUH unit aset; sisa pembulatan masuk ke draft pertama.
 *
 * Merek dan tipe baris dipakai sama oleh semua unitnya; nomor seri per unit.
 *
 * Draft yang lahir belum punya Jenis Barang, ruangan, atau divisi: uraian di
 * invoice masuk ke `name_note`, dan petugas melengkapinya di wizard (BR-01:
 * nama aset tetap dari master Jenis Barang, bukan teks bebas).
 */
class InvoiceDraftBuilder
{
    /** Satu penyimpanan paling banyak 100 unit (BR-157). */
    public const MAX_UNITS = 100;

    /**
     * @param  array{invoice_path: string, invoice_number: ?string, purchase_date: ?string, lines: list<array{name: string, quantity: int, amount_cents: int, kind: string, brand: ?string, model_type: ?string, serial_numbers: ?string}>}  $data
     * @return list<AssetDraft>
     */
    public function create(array $data, string $userId): array
    {
        $units = [];
        $otherCents = 0;

        foreach ($data['lines'] as $line) {
            if ($line['kind'] !== 'asset') {
                $otherCents += $line['amount_cents'];

                continue;
            }

            $quantity = $line['quantity'];
            $base = intdiv($line['amount_cents'], $quantity);
            $remainder = $line['amount_cents'] % $quantity;

            $serials = $this->serials($line['serial_numbers'] ?? null, $quantity);

            for ($i = 0; $i < $quantity; $i++) {
                $units[] = [
                    'name' => $line['name'],
                    'price_cents' => $base + ($i === 0 ? $remainder : 0),
                    'brand' => $line['brand'] ?? null,
                    'model_type' => $line['model_type'] ?? null,
                    'serial_number' => $serials[$i] ?? null,
                ];
            }
        }

        $count = count($units);
        $share = $count === 0 ? 0 : intdiv($otherCents, $count);
        $shareRemainder = $count === 0 ? 0 : $otherCents % $count;

        return DB::transaction(function () use ($units, $share, $shareRemainder, $data, $userId): array {
            $drafts = [];

            foreach ($units as $index => $unit) {
                $draft = new AssetDraft([
                    'created_by' => $userId,
                    'payload' => [
                        'name_note' => $unit['name'],
                        'brand' => $unit['brand'],
                        'model_type' => $unit['model_type'],
                        'serial_number' => $unit['serial_number'],
                        'unit_type' => Asset::UNIT_BENDA_SENDIRI,
                        'acquisition_source' => AcquisitionSource::Pembelian->value,
                        'invoice_number' => $data['invoice_number'],
                        'purchase_date' => $data['purchase_date'],
                        'purchase_price' => $this->decimal($unit['price_cents']),
                        'other_costs' => $this->decimal($share + ($index === 0 ? $shareRemainder : 0)),
                        'invoice_path' => $data['invoice_path'],
                        'custom_fields' => [],
                        'photos' => [],
                    ],
                ]);
                $draft->save();
                $drafts[] = $draft;
            }

            return $drafts;
        });
    }

    /**
     * Nomor seri per unit. Daftar dipisah koma atau baris baru. Dipakai hanya
     * bila jumlahnya persis sama dengan jumlah unit; selain itu dikosongkan
     * supaya tidak ada nomor seri yang tertukar antar unit (petugas
     * melengkapinya di draft).
     *
     * @return list<string>
     */
    private function serials(?string $text, int $quantity): array
    {
        if ($text === null) {
            return [];
        }

        $serials = array_values(array_filter(
            array_map('trim', preg_split('/[,\n]+/', $text) ?: []),
            fn (string $serial): bool => $serial !== '',
        ));

        return count($serials) === $quantity ? $serials : [];
    }

    private function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
