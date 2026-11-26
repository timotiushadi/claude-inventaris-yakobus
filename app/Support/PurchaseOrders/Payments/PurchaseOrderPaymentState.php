<?php

namespace App\Support\PurchaseOrders\Payments;

use App\Enums\PurchaseOrderPaymentStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrderPayment;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * SATU-SATUNYA rumus status pembayaran PO dan jumlah terbayar (FR-13, G-196, checkpoint 6.11c), sekaligus SATU-SATUNYA pemuat baris
 * pembayaran untuk rumus itu ({@see self::entriesFor()}). Rumus MURNI: tanpa float dan tanpa `SUM` SQL (aturan uang); nilai uang berupa
 * string "x.yy" lewat {@see PurchaseOrderRules}. Pembaca (Detail PO, Daftar PO, laporan kelak) memuat entri lewat pemuat ini dan memanggil
 * kelas ini; jangan menulis rumus kedua dan jangan memuat entri dengan kolom lain (penjaga K29).
 *
 * DEFINISI `expected_entry_count` = jumlah SEMUA baris tabel untuk satu PO (baris pembayaran DITAMBAH baris pembatalan), dihitung
 * {@see self::entryCount()} oleh penulis dan payload: pembatalan dari tab lain juga membuat hitungan klien basis (DA-6.11c-2).
 */
final class PurchaseOrderPaymentState
{
    /** Kolom yang dimuat untuk rumus; `paidTotal()` menolak entri yang tidak memuat ketiganya. */
    public const ENTRY_COLUMNS = ['id', 'amount', 'voids_payment_id'];

    /**
     * Pemuat tunggal entri pembayaran satu PO: bacaan BIASA (DILARANG digabung dengan kunci, K30), semua baris, hanya {@see self::ENTRY_COLUMNS}.
     *
     * @return Collection<int, PurchaseOrderPayment>
     */
    public static function entriesFor(string $orderId): Collection
    {
        return PurchaseOrderPayment::query()->where('purchase_order_id', $orderId)->get(self::ENTRY_COLUMNS);
    }

    /**
     * Pemuat entri untuk TAB (6.11d, D5): semua baris satu PO dengan {@see self::ENTRY_COLUMNS} DITAMBAH kolom tampilan (`purchase_order_id`,
     * `paid_on`, `note`, `invoice_path`, `created_by`, `created_at`) dan nama pembuat (`creator:id,name`, satu kueri tambahan konstan).
     * Bacaan BIASA (DILARANG digabung dengan kunci, K30). `invoice_path` hanya untuk menurunkan `has_invoice`; payload tidak
     * pernah mengirimnya ke klien.
     *
     * @return Collection<int, PurchaseOrderPayment>
     */
    public static function displayEntriesFor(string $orderId): Collection
    {
        return PurchaseOrderPayment::query()
            ->where('purchase_order_id', $orderId)
            ->with('creator:id,name')
            ->get([...self::ENTRY_COLUMNS, 'purchase_order_id', 'paid_on', 'note', 'invoice_path', 'created_by', 'created_at']);
    }

    /**
     * Pemuat banyak PO untuk DAFTAR PO (6.11d, D5): SATU kueri `whereIn(purchase_order_id, ...)`, kolom {@see self::ENTRY_COLUMNS} +
     * `purchase_order_id`, dikelompokkan di PHP. Setiap id yang diminta ADA di hasil (koleksi kosong bila tanpa baris); daftar kosong
     * = nol kueri. Bacaan BIASA.
     *
     * @param  array<int, string>  $orderIds
     * @return array<string, Collection<int, PurchaseOrderPayment>>
     */
    public static function entriesForOrders(array $orderIds): array
    {
        $grouped = [];

        foreach ($orderIds as $orderId) {
            $grouped[$orderId] = new Collection;
        }

        if ($orderIds === []) {
            return $grouped;
        }

        $rows = PurchaseOrderPayment::query()->whereIn('purchase_order_id', $orderIds)->get([...self::ENTRY_COLUMNS, 'purchase_order_id']);

        foreach ($rows as $row) {
            $grouped[$row->purchase_order_id]->push($row);
        }

        return $grouped;
    }

    /**
     * Jumlah SEMUA baris (pembayaran + pembatalan): definisi `expected_entry_count`.
     *
     * @param  iterable<PurchaseOrderPayment>  $entries
     */
    public static function entryCount(iterable $entries): int
    {
        $count = 0;

        foreach ($entries as $ignored) {
            $count++;
        }

        return $count;
    }

    /**
     * Status pembayaran, atau null bila tidak berlaku: Draft, dan Dibatalkan tanpa satu pun baris pembayaran (DA-6.11c-7). Total 0,00
     * dibaca Lunas (DA-6.11c-4). Terbayar melebihi total tidak dapat lahir lewat penulis; data rusak dibaca Lunas supaya layar tidak 500.
     *
     * @param  string  $total  total PO "x.yy" ({@see PurchaseOrderRules::sumTotals()})
     * @param  string  $paid  jumlah terbayar "x.yy" ({@see self::paidTotal()})
     * @param  bool  $hasEntries  apakah PO punya setidaknya satu baris PEMBAYARAN (dibatalkan atau tidak)
     */
    public static function evaluate(PurchaseOrderStatus $po, string $total, string $paid, bool $hasEntries): ?PurchaseOrderPaymentStatus
    {
        if ($po === PurchaseOrderStatus::Draft) {
            return null;
        }

        if ($po === PurchaseOrderStatus::Dibatalkan && ! $hasEntries) {
            return null;
        }

        if (PurchaseOrderRules::compareMoney($total, '0.00') === 0) {
            return PurchaseOrderPaymentStatus::Lunas;
        }

        if (PurchaseOrderRules::compareMoney($paid, '0.00') === 0) {
            return PurchaseOrderPaymentStatus::BelumDibayar;
        }

        return PurchaseOrderRules::compareMoney($paid, $total) < 0
            ? PurchaseOrderPaymentStatus::DibayarSebagian
            : PurchaseOrderPaymentStatus::Lunas;
    }

    /**
     * Seperti {@see self::evaluate()} tetapi menghitung `$paid` dan `$hasEntries` sendiri dari seluruh entri PO ({@see self::entriesFor()}).
     *
     * @param  iterable<PurchaseOrderPayment>  $entries
     *
     * @throws LogicException entri tidak lengkap atau mustahil ({@see self::paidTotal()})
     */
    public static function evaluateEntries(PurchaseOrderStatus $po, string $total, iterable $entries): ?PurchaseOrderPaymentStatus
    {
        $entries = is_array($entries) ? $entries : iterator_to_array($entries, false);
        $paid = self::paidTotal($entries);
        $hasEntries = false;

        foreach ($entries as $entry) {
            if ($entry->voids_payment_id === null) {
                $hasEntries = true;

                break;
            }
        }

        return self::evaluate($po, $total, $paid, $hasEntries);
    }

    /**
     * Jumlah terbayar = jumlah `amount` baris pembayaran yang id-nya TIDAK dirujuk `voids_payment_id` baris lain; baris pembatalan
     * (tanpa nominal) tidak dihitung. Seluruh baris PO ini harus diteruskan (pembatalan harus ikut terlihat) dan dimuat lewat
     * {@see self::entriesFor()}: entri yang tidak memuat kolom `id`, `amount`, dan `voids_payment_id`, atau berbentuk mustahil (tanpa nominal DAN
     * tanpa penunjuk pembatalan), membuat fungsi ini GAGAL KERAS, bukan diam-diam menghitung terlalu besar.
     *
     * @param  iterable<PurchaseOrderPayment>  $entries
     *
     * @throws LogicException
     */
    public static function paidTotal(iterable $entries): string
    {
        $voided = [];
        $payments = [];

        foreach ($entries as $entry) {
            $attributes = $entry->getAttributes();

            foreach (self::ENTRY_COLUMNS as $column) {
                if (! array_key_exists($column, $attributes)) {
                    throw new LogicException("Entri pembayaran tidak memuat kolom [{$column}]; muat lewat PurchaseOrderPaymentState::entriesFor().");
                }
            }

            if ($entry->voids_payment_id !== null) {
                $voided[$entry->voids_payment_id] = true;

                continue;
            }

            if ($entry->amount === null) {
                throw new LogicException('Baris pembayaran tanpa nominal dan tanpa penunjuk pembatalan tidak sah.');
            }

            $payments[] = $entry;
        }

        $amounts = [];

        foreach ($payments as $payment) {
            if (! isset($voided[$payment->id])) {
                $amounts[] = $payment->amount;
            }
        }

        return PurchaseOrderRules::sumTotals($amounts);
    }
}
