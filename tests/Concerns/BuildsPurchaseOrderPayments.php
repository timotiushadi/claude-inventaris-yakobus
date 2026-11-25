<?php

namespace Tests\Concerns;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Models\User;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentState;
use Illuminate\Http\UploadedFile;

/**
 * Bantuan test pembayaran PO (checkpoint 6.11c). Dipakai bersama {@see BuildsPurchaseOrders}. PO Terbit dengan tiga baris
 * `total_price` '0.10', '0.20', '999.70' (total '1000.00') dan pencatatan lewat PENULIS SUNGGUHAN.
 */
trait BuildsPurchaseOrderPayments
{
    /**
     * PO Terbit lewat pintu sungguhan dengan satu baris per harga (jumlah 1).
     *
     * @param  list<string>  $prices
     */
    protected function termsOrder(array $prices = ['0.10', '0.20', '999.70']): PurchaseOrder
    {
        $assets = array_map(fn (): Asset => $this->poAsset(), $prices);
        $items = [];

        foreach ($assets as $i => $asset) {
            $items[] = ['asset_id' => $asset->id, 'unit_price' => $prices[$i], 'quantity' => 1];
        }

        $draft = $this->poWriter()->create($this->poPayload($assets, ['items' => $items]), null, $this->poUser());

        return $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->poUser());
    }

    protected function paymentRecorder(): PurchaseOrderPaymentRecorder
    {
        return app(PurchaseOrderPaymentRecorder::class);
    }

    /**
     * Hitungan baris tabel pembayaran PO saat ini (= `expected_entry_count` yang benar).
     */
    protected function entryCountOf(PurchaseOrder $order): int
    {
        return PurchaseOrderPaymentState::entryCount(PurchaseOrderPaymentState::entriesFor($order->id));
    }

    /**
     * Catat pembayaran lewat penulis sungguhan dengan hitungan yang benar. `$paidOn` bawaan = hari uji (2026-10-15, WIB).
     */
    protected function recordPaymentForTest(PurchaseOrder $order, string $amount, ?User $by = null, string $paidOn = '2026-10-15', ?UploadedFile $invoice = null, ?string $note = null): PurchaseOrderPayment
    {
        return $this->paymentRecorder()->record($order, ['amount' => $amount, 'paid_on' => $paidOn, 'note' => $note], $invoice, $this->entryCountOf($order), $by ?? $this->poUser('bendahara'));
    }

    protected function voidPaymentForTest(PurchaseOrder $order, PurchaseOrderPayment $payment, string $reason = 'Salah catat', ?User $by = null): PurchaseOrderPayment
    {
        return $this->paymentRecorder()->void($order, $payment->id, $reason, $this->entryCountOf($order), $by ?? $this->poUser('bendahara'));
    }

    /**
     * Jumlah terbayar PO saat ini lewat pemuat dan rumus tunggal.
     */
    protected function paidOf(PurchaseOrder $order): string
    {
        return PurchaseOrderPaymentState::paidTotal(PurchaseOrderPaymentState::entriesFor($order->id));
    }
}
