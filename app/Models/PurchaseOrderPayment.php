<?php

namespace App\Models;

use App\Exceptions\PurchaseOrderPaymentException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

/**
 * Baris pembayaran Purchase Order, HANYA-TAMBAH (FR-13, G-196, Q-G6, Q-G7, BR-20, S-04), checkpoint 6.11c. Dua jenis baris:
 *  - PEMBAYARAN: `paid_on` dan `amount` (> 0) terisi, `voids_payment_id` kosong, `invoice_path` opsional (disk privat), `note` opsional;
 *  - PEMBATALAN (koreksi, Q-G7): `voids_payment_id` menunjuk SATU baris pembayaran asal milik PO yang sama, `note` (alasan) wajib,
 *    `paid_on`, `amount`, dan `invoice_path` kosong (nominal dibaca dari baris asal supaya penjumlahan hanya memakai bilangan positif).
 * Status pembayaran dan jumlah terbayar DIHITUNG (tidak disimpan; `PurchaseOrderPaymentState`). Satu-satunya pembuat baris
 * {@see PurchaseOrderPaymentRecorder} (penjaga K28); dilindungi {@see AppendOnly} (ubah/hapus ditolak, builder khusus menolak massal;
 * `saveQuietly`, `DB::table()`, dan `truncate` ditutup lewat review). Hook `creating`: `tenant_id` diisi dari konteks lalu DICOCOKKAN
 * dengan tenant PO (tidak pernah mengadopsi, ADR-0001), bentuk kedua jenis baris dijaga, dan baris asal pembatalan harus baris
 * pembayaran milik PO dan tenant yang sama. Penulisan lewat relasi {@see PurchaseOrder::payments()} dilarang (relasi hanya BACA).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $purchase_order_id
 * @property string|null $voids_payment_id baris pembayaran asal yang dibatalkan (hanya baris pembatalan); UNIQUE `pop_voids_unique`
 * @property CarbonImmutable|null $paid_on tanggal bayar (WIB, tanggal murni); hanya baris pembayaran
 * @property string|null $amount nominal "x.yy" (> 0); hanya baris pembayaran
 * @property string|null $invoice_path berkas invoice di disk privat (`PurchaseOrderFiles`); hanya baris pembayaran, opsional
 * @property string|null $note catatan (pembayaran, opsional) atau alasan pembatalan (wajib)
 * @property string $created_by
 * @property CarbonImmutable $created_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read PurchaseOrderPayment|null $voids baris pembayaran asal (hanya baris pembatalan)
 * @property-read PurchaseOrderPayment|null $voidedBy baris pembatalan atas baris ini (hanya baris pembayaran)
 * @property-read User $creator
 */
#[Fillable(['purchase_order_id', 'voids_payment_id', 'paid_on', 'amount', 'invoice_path', 'note', 'created_by'])]
class PurchaseOrderPayment extends Model
{
    use AppendOnly, BelongsToTenant, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'purchase_order_payments';

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id`. Tenant PO hanya DIBANDINGKAN, tidak diadopsi.
        static::creating(function (PurchaseOrderPayment $payment): void {
            $orderTenantId = PurchaseOrder::query()->withoutGlobalScopes()
                ->whereKey($payment->getAttribute('purchase_order_id'))->value('tenant_id');

            // PO yang tidak ada = galat penjaga (bukan dilempar ke kunci asing); tenant PO hanya dibandingkan.
            if ($orderTenantId === null) {
                throw PurchaseOrderPaymentException::invalidShape('PO tidak ada');
            }

            if ($payment->getAttribute('tenant_id') !== $orderTenantId) {
                throw PurchaseOrderPaymentException::tenantMismatch();
            }

            $voidsId = $payment->getAttribute('voids_payment_id');

            if ($voidsId === null) {
                self::guardPaymentShape($payment);

                return;
            }

            self::guardVoidShape($payment);

            $origin = self::query()->withoutGlobalScopes()->whereKey($voidsId)
                ->first(['id', 'tenant_id', 'purchase_order_id', 'voids_payment_id']);

            if ($origin === null
                || $origin->voids_payment_id !== null
                || $origin->purchase_order_id !== $payment->getAttribute('purchase_order_id')
                || $origin->tenant_id !== $payment->getAttribute('tenant_id')) {
                throw PurchaseOrderPaymentException::voidTargetMismatch();
            }
        });
    }

    /**
     * @throws PurchaseOrderPaymentException
     */
    private static function guardPaymentShape(PurchaseOrderPayment $payment): void
    {
        $amount = $payment->getAttribute('amount');

        if ($amount === null || $payment->getAttribute('paid_on') === null) {
            throw PurchaseOrderPaymentException::invalidShape('baris pembayaran wajib punya nominal dan tanggal bayar');
        }

        try {
            $positive = PurchaseOrderRules::compareMoney((string) $amount, '0.00') > 0;
        } catch (InvalidArgumentException) {
            $positive = false;
        }

        if (! $positive) {
            throw PurchaseOrderPaymentException::invalidShape('nominal pembayaran harus lebih dari nol');
        }
    }

    /**
     * @throws PurchaseOrderPaymentException
     */
    private static function guardVoidShape(PurchaseOrderPayment $payment): void
    {
        if ($payment->getAttribute('amount') !== null
            || $payment->getAttribute('paid_on') !== null
            || $payment->getAttribute('invoice_path') !== null) {
            throw PurchaseOrderPaymentException::invalidShape('baris pembatalan tidak boleh punya nominal, tanggal bayar, atau invoice');
        }

        $note = $payment->getAttribute('note');

        if (! is_string($note) || trim($note) === '') {
            throw PurchaseOrderPaymentException::invalidShape('baris pembatalan wajib punya alasan');
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_on' => 'immutable_date',
            'amount' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * Baris pembayaran asal yang dibatalkan baris ini (hanya baris pembatalan).
     *
     * @return BelongsTo<PurchaseOrderPayment, $this>
     */
    public function voids(): BelongsTo
    {
        return $this->belongsTo(self::class, 'voids_payment_id');
    }

    /**
     * Baris pembatalan atas baris ini (hanya baris pembayaran; UNIQUE `pop_voids_unique` menjamin paling banyak satu).
     *
     * @return HasOne<PurchaseOrderPayment, $this>
     */
    public function voidedBy(): HasOne
    {
        return $this->hasOne(self::class, 'voids_payment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
