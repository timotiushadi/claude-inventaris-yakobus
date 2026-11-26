<?php

namespace App\Support\PurchaseOrders\Payments;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderPaymentException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use Illuminate\Support\Collection;

/**
 * Payload layar Pembayaran PO (checkpoint 6.11d, FR-13, D1; SCR-G13 sebagai tab Detail PO, kolom SCR-G03, header SCR-G06): SATU-SATUNYA
 * pembangun bentuk ini dan SATU-SATUNYA pemanggil `PurchaseOrderPaymentState::evaluateEntries()` di luar kelas rumus itu (penjaga K29).
 * Hanya MEMBACA: entri dimuat lewat pemuat tunggal {@see PurchaseOrderPaymentState} (`displayEntriesFor` untuk tab, `entriesForOrders`
 * untuk Daftar PO), nilai uang lewat {@see PurchaseOrderRules} (string "x.yy", tanpa float), status lewat rumus tunggal; kelas ini
 * tidak menulis ulang aturan uang atau status.
 *
 * Wewenang: Policy `viewPayments` (`po.payment.view` DAN `maintenance.view`). Bagi yang tidak berwenang SEMUA metode mengembalikan
 * `null` TANPA kueri tabel pembayaran. Daftar putih: tanpa `tenant_id`, `purchase_order_id`, `invoice_path`, jalur berkas, id pelaku,
 * dan nominal pada baris pembatalan. `invoice_url` hanya bila baris punya berkas (jalur penyaji, bukan jalur berkas); urutan entri
 * di PHP: `created_at` menurun lalu `id` menurun.
 */
class PurchaseOrderPaymentPayload
{
    /**
     * Ada-tidaknya wewenang melihat pembayaran (tingkat kelas: Daftar PO membandingkan sekali per permintaan).
     */
    public function canView(User $user): bool
    {
        return $user->can('viewPayments', PurchaseOrder::query()->getModel());
    }

    /**
     * Blok `payments` Detail PO, atau null bila bukan pemegang `viewPayments`. Syarat relasi: `items` PO sudah dimuat (`total_price`).
     *
     * @return array{
     *     status: string|null,
     *     total_value: string,
     *     paid_total: string,
     *     remaining: string,
     *     entries: array<int, array<string, mixed>>,
     *     expected_entry_count: int,
     *     can: array{record: bool, void: bool},
     *     record_blocked_reason: string|null,
     *     limits: array{note_max: int, invoice_max_kb: int, invoice_extensions: list<string>}|null
     * }|null
     */
    public function for(User $user, PurchaseOrder $order): ?array
    {
        if (! $user->can('viewPayments', $order)) {
            return null;
        }

        $entries = PurchaseOrderPaymentState::displayEntriesFor((string) $order->getKey());
        $total = PurchaseOrderRules::sumTotals($order->items->pluck('total_price')->all());
        $paid = PurchaseOrderPaymentState::paidTotal($entries);
        $status = PurchaseOrderPaymentState::evaluateEntries($order->status, $total, $entries);
        $holder = $user->can('recordPayment', $order);
        $recordable = in_array($order->status, PurchaseOrderPaymentRecorder::RECORDABLE_STATUSES, true);
        $canRecord = $holder && $recordable;
        // Koreksi boleh pada semua status kecuali Draft (Q-H1 = A).
        $canVoid = $holder && $order->status !== PurchaseOrderStatus::Draft;

        return [
            'status' => $status?->value,
            'total_value' => $total,
            'paid_total' => $paid,
            'remaining' => PurchaseOrderRules::compareMoney($total, $paid) >= 0 ? PurchaseOrderRules::subtractMoney($total, $paid) : '0.00',
            'entries' => $this->entries($order, $entries, $canVoid),
            'expected_entry_count' => PurchaseOrderPaymentState::entryCount($entries),
            'can' => ['record' => $canRecord, 'void' => $canVoid],
            'record_blocked_reason' => $holder && ! $recordable ? (string) __('ui.purchase_order_payment.flash.payment_not_allowed') : null,
            'limits' => ($canRecord || $canVoid) ? [
                'note_max' => PurchaseOrderPaymentException::NOTE_MAX,
                'invoice_max_kb' => (int) config('inventory.purchase_order_signed.max_kb'),
                'invoice_extensions' => array_values(array_map('strval', (array) config('inventory.purchase_order_signed.extensions'))),
            ] : null,
        ];
    }

    /**
     * Status pembayaran (nilai enum atau null) untuk satu halaman Daftar PO, kunci = id PO. Null (TANPA kueri) bila bukan pemegang
     * `viewPayments`. SATU kueri `whereIn` untuk seluruh halaman (jumlah kueri tidak bergantung pada jumlah baris). Syarat relasi:
     * `items` (kolom `total_price`) sudah dimuat.
     *
     * @param  iterable<PurchaseOrder>  $orders
     * @return array<string, string|null>|null
     */
    public function statusesFor(User $user, iterable $orders): ?array
    {
        if (! $this->canView($user)) {
            return null;
        }

        $orders = is_array($orders) ? $orders : iterator_to_array($orders, false);
        $grouped = PurchaseOrderPaymentState::entriesForOrders(array_map(fn (PurchaseOrder $order): string => (string) $order->getKey(), $orders));
        $statuses = [];

        foreach ($orders as $order) {
            $total = PurchaseOrderRules::sumTotals($order->items->pluck('total_price')->all());
            $statuses[(string) $order->getKey()] = PurchaseOrderPaymentState::evaluateEntries($order->status, $total, $grouped[(string) $order->getKey()])?->value;
        }

        return $statuses;
    }

    /**
     * Baris tab: urutan `created_at` menurun lalu `id` menurun, di PHP. `voided`/`voided_note` dari baris pembatalan yang menunjuk baris
     * pembayaran; `can_void` hanya baris pembayaran yang belum dibatalkan dan hanya bila koreksi diizinkan.
     *
     * @param  Collection<int, PurchaseOrderPayment>  $entries
     * @return array<int, array<string, mixed>>
     */
    protected function entries(PurchaseOrder $order, Collection $entries, bool $canVoid): array
    {
        $voidedBy = [];

        foreach ($entries as $entry) {
            if ($entry->voids_payment_id !== null) {
                $voidedBy[$entry->voids_payment_id] = $entry;
            }
        }

        return $entries
            ->sort(function (PurchaseOrderPayment $a, PurchaseOrderPayment $b): int {
                return [$b->created_at->getTimestamp(), (string) $b->id] <=> [$a->created_at->getTimestamp(), (string) $a->id];
            })
            ->map(function (PurchaseOrderPayment $entry) use ($order, $voidedBy, $canVoid): array {
                $isVoid = $entry->voids_payment_id !== null;
                $voidRow = $voidedBy[$entry->id] ?? null;
                $hasInvoice = ! $isVoid && $entry->invoice_path !== null;

                return [
                    'id' => $entry->id,
                    'kind' => $isVoid ? 'void' : 'payment',
                    'paid_on' => $entry->paid_on?->toDateString(),
                    'amount' => $entry->amount,
                    'note' => $entry->note,
                    'has_invoice' => $hasInvoice,
                    'invoice_url' => $hasInvoice ? route('purchase-orders.payments.invoice', [$order, $entry], absolute: false) : null,
                    'voided' => $voidRow !== null,
                    'voided_note' => $voidRow?->note,
                    'voids_entry_id' => $entry->voids_payment_id,
                    'created_by_name' => $entry->creator->name,
                    'created_at' => $entry->created_at->toIso8601String(),
                    'can_void' => $canVoid && ! $isVoid && $voidRow === null,
                ];
            })
            ->values()
            ->all();
    }
}
