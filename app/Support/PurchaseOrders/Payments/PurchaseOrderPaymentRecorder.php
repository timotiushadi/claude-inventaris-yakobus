<?php

namespace App\Support\PurchaseOrders\Payments;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderPaymentException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderPayment;
use App\Models\User;
use App\Support\Assets\FiscalCalendar;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * SATU-SATUNYA pembuat baris `purchase_order_payments` (FR-13, G-196, Q-G6, Q-G7, Q-G8, checkpoint 6.11c; penjaga K28): catat
 * pembayaran ({@see self::record()}) dan batalkan pembayaran ({@see self::void()}, koreksi lewat baris baru, tidak ada ubah atau
 * hapus). TIDAK menulis `assets`, `asset_maintenances`, nilai buku, status PO, revisi PO, maupun event PO (BR-150 dan G-197 ditunda ke
 * Fase 9): status pembayaran dihitung `PurchaseOrderPaymentState`, bukan disimpan.
 *
 * URUTAN KUNCI (bebas siklus): [DI LUAR transaksi] isian dinormalkan murni (nol kueri), PO diperiksa terlihat di tenant aktif, invoice
 * disimpan -> PO EKSKLUSIF lewat KUNCI UTAMA sebagai PERNYATAAN PERTAMA transaksi (tanpa bacaan apa pun sebelumnya: snapshot InnoDB
 * sebelum kunci akan meloloskan lebih bayar, pelajaran M66b) -> status dari baris terkunci -> bacaan biasa SESUDAH kunci (baris
 * pembayaran, total baris PO) -> [`void`] baris asal EKSKLUSIF lewat kunci utama -> INSERT. Penulis ini TIDAK PERNAH mengunci aset dan tidak
 * pernah menunggu aset; Lifecycle dan penulis vendor mengunci aset lalu PO, jadi bertemu di kunci PO tanpa siklus. INSERT ber-FK memasang
 * kunci BERSAMA pada `tenants`, `users`, dan baris asal (sudah eksklusif); batas tunggu (1205) dijawab "coba lagi" oleh pemanggil lewat
 * `ConcurrencyFailure`. KEWAJIBAN PEMANGGIL (syarat docblock, bukan penjaga kode, G-235): pintu publik dipanggil sebagai transaksi
 * TERLUAR (hanya dari controller). Invoice dibuang DI DALAM pintu bila penulisan gagal, sebelum `ConcurrencyFailure::attempt()` menelan galatnya.
 *
 * Pelanggaran UNIQUE `pop_voids_unique` (dua pembatalan serentak atas satu baris asal) ditangkap DI LUAR transaksi sebagai `already_voided`.
 */
class PurchaseOrderPaymentRecorder
{
    /** Status PO yang menerima pembayaran baru (Q-G8): selain Draft dan Dibatalkan. */
    public const RECORDABLE_STATUSES = [
        PurchaseOrderStatus::Terbit,
        PurchaseOrderStatus::DalamPengerjaan,
        PurchaseOrderStatus::Selesai,
        PurchaseOrderStatus::Ditutup,
    ];

    public function __construct(protected PurchaseOrderFiles $files) {}

    /**
     * Catat pembayaran. `$input` memuat `amount` (string "x.yy"), `paid_on` (`Y-m-d`), dan `note` (opsional). `$expectedEntryCount` =
     * jumlah baris pembayaran PO (pembayaran dan pembatalan) yang dilihat pengguna; beda dengan yang tersimpan = `stale_payments`
     * (mencegah pembayaran ganda dari dua tab atau klik ulang, DA-6.11c-2).
     *
     * @param  array<string, mixed>  $input
     *
     * @throws PurchaseOrderPaymentException
     * @throws ModelNotFoundException PO tidak terlihat di tenant aktif (berkas tidak ditulis)
     */
    public function record(PurchaseOrder $order, array $input, ?UploadedFile $invoice, int $expectedEntryCount, User $by): PurchaseOrderPayment
    {
        $orderId = (string) $order->getKey();

        $amount = PurchaseOrderRules::normalizeAmount($input['amount'] ?? null);
        $paidOn = self::normalizePaidOn($input['paid_on'] ?? null);
        $note = self::normalizeNote($input['note'] ?? null);

        if (! PurchaseOrder::query()->whereKey($orderId)->exists()) {
            throw (new ModelNotFoundException)->setModel(PurchaseOrder::class, [$orderId]);
        }

        $path = $invoice === null ? null : $this->files->storePayment($invoice, (string) $order->tenant_id, $orderId);

        try {
            return DB::transaction(function () use ($orderId, $amount, $paidOn, $note, $path, $expectedEntryCount, $by): PurchaseOrderPayment {
                /** @var PurchaseOrder $locked */
                $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

                if (! in_array($locked->status, self::RECORDABLE_STATUSES, true)) {
                    throw PurchaseOrderPaymentException::paymentNotAllowed($orderId);
                }

                $entries = PurchaseOrderPaymentState::entriesFor($orderId);

                if (PurchaseOrderPaymentState::entryCount($entries) !== $expectedEntryCount) {
                    throw PurchaseOrderPaymentException::stalePayments($orderId);
                }

                $total = $this->totalOf($orderId);
                $paid = PurchaseOrderPaymentState::paidTotal($entries);

                if (PurchaseOrderRules::compareMoney(PurchaseOrderRules::sumTotals([$paid, $amount]), $total) > 0) {
                    $remaining = PurchaseOrderRules::compareMoney($total, $paid) >= 0
                        ? PurchaseOrderRules::subtractMoney($total, $paid)
                        : '0.00';

                    throw PurchaseOrderPaymentException::overpayment($remaining);
                }

                return PurchaseOrderPayment::create([
                    'purchase_order_id' => $orderId,
                    'paid_on' => $paidOn,
                    'amount' => $amount,
                    'invoice_path' => $path,
                    'note' => $note,
                    'created_by' => $by->id,
                ]);
            }, 1);
        } catch (Throwable $e) {
            $this->files->delete($path);

            throw $e;
        }
    }

    /**
     * Batalkan pembayaran (koreksi, Q-G7): menambah SATU baris pembatalan atas baris pembayaran asal; baris asal tidak berubah. Boleh pada
     * semua status kecuali Draft (Q-H1 = A), jadi koreksi tetap mungkin sesudah PO Ditutup atau Dibatalkan. Baris pembatalan tidak dapat
     * dibatalkan (`not_voidable`, DA-6.11c-1); baris asal yang sudah dibatalkan = `already_voided`.
     *
     * @throws PurchaseOrderPaymentException
     * @throws ModelNotFoundException PO atau baris asal tidak terlihat di tenant aktif
     * @throws LogicException baris asal milik PO lain (di HTTP sudah 404 oleh `scopeBindings`)
     */
    public function void(PurchaseOrder $order, string $paymentId, string $reason, int $expectedEntryCount, User $by): PurchaseOrderPayment
    {
        $orderId = (string) $order->getKey();
        $reason = self::normalizeVoidReason($reason);

        try {
            return DB::transaction(function () use ($orderId, $paymentId, $reason, $expectedEntryCount, $by): PurchaseOrderPayment {
                /** @var PurchaseOrder $locked */
                $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

                if ($locked->status === PurchaseOrderStatus::Draft) {
                    throw PurchaseOrderPaymentException::paymentNotAllowed($orderId);
                }

                if (PurchaseOrderPaymentState::entryCount(PurchaseOrderPaymentState::entriesFor($orderId)) !== $expectedEntryCount) {
                    throw PurchaseOrderPaymentException::stalePayments($orderId);
                }

                /** @var PurchaseOrderPayment $origin */
                $origin = PurchaseOrderPayment::query()->lockForUpdate()->findOrFail($paymentId);

                if ($origin->purchase_order_id !== $orderId) {
                    throw new LogicException("Pembayaran [{$paymentId}] bukan milik PO [{$orderId}].");
                }

                if ($origin->voids_payment_id !== null) {
                    throw PurchaseOrderPaymentException::notVoidable($paymentId);
                }

                if (PurchaseOrderPayment::query()->where('voids_payment_id', $paymentId)->exists()) {
                    throw PurchaseOrderPaymentException::alreadyVoided($paymentId);
                }

                return PurchaseOrderPayment::create([
                    'purchase_order_id' => $orderId,
                    'voids_payment_id' => $paymentId,
                    'note' => $reason,
                    'created_by' => $by->id,
                ]);
            }, 1);
        } catch (UniqueConstraintViolationException $e) {
            // Hanya pelanggaran `pop_voids_unique` (pembatalan ganda yang lolos pemeriksaan di atas) yang dipetakan; yang lain dilempar ulang.
            // Yang diperiksa pesan DRIVER tanpa SQL (SQL memuat nama kolom di setiap INSERT): MySQL menyebut indeks `pop_voids_unique`,
            // SQLite menyebut `purchase_order_payments.voids_payment_id`.
            $driver = (string) $e->getPrevious()?->getMessage();

            if (! str_contains($driver, 'pop_voids_unique') && ! str_contains($driver, 'purchase_order_payments.voids_payment_id')) {
                throw $e;
            }

            throw PurchaseOrderPaymentException::alreadyVoided($paymentId);
        }
    }

    /**
     * Tanggal bayar `Y-m-d`: kalender sah, tahun 2000 sampai 2099, tidak melewati hari ini menurut WIB (DA-6.11c-3). Perbandingan string
     * `Y-m-d` (pola G-242). MURNI (nol kueri).
     *
     * @throws PurchaseOrderPaymentException `paid_on_invalid`
     */
    public static function normalizePaidOn(mixed $value): string
    {
        if (! is_string($value)) {
            throw PurchaseOrderPaymentException::paidOnInvalid();
        }

        $parsed = FiscalCalendar::parseStrictDate($value);

        if ($parsed === null || ! FiscalCalendar::isWithinSupportedRange($value) || $value > FiscalCalendar::today()->toDateString()) {
            throw PurchaseOrderPaymentException::paidOnInvalid();
        }

        return $value;
    }

    /**
     * Catatan pembayaran: `trim`, kosong menjadi null, paling banyak {@see PurchaseOrderPaymentException::NOTE_MAX} karakter
     * (`mb_strlen`). Non-string diperlakukan kosong. MURNI.
     *
     * @throws PurchaseOrderPaymentException `note_too_long`
     */
    public static function normalizeNote(mixed $value): ?string
    {
        $note = is_string($value) ? Str::trim($value) : '';

        if ($note === '') {
            return null;
        }

        if (mb_strlen($note) > PurchaseOrderPaymentException::NOTE_MAX) {
            throw PurchaseOrderPaymentException::noteTooLong();
        }

        return $note;
    }

    /**
     * Alasan pembatalan: `trim`, wajib, paling banyak {@see PurchaseOrderPaymentException::NOTE_MAX} karakter (`mb_strlen`). MURNI.
     *
     * @throws PurchaseOrderPaymentException `void_reason_required`, `void_reason_too_long`
     */
    public static function normalizeVoidReason(string $reason): string
    {
        $reason = Str::trim($reason);

        if ($reason === '') {
            throw PurchaseOrderPaymentException::voidReasonRequired();
        }

        if (mb_strlen($reason) > PurchaseOrderPaymentException::NOTE_MAX) {
            throw PurchaseOrderPaymentException::voidReasonTooLong();
        }

        return $reason;
    }

    /**
     * Total PO = jumlah `total_price` baris PO (beku sejak Terbit, G-195), lewat {@see PurchaseOrderRules::sumTotals()}.
     */
    protected function totalOf(string $orderId): string
    {
        return PurchaseOrderRules::sumTotals(
            PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->get(['id', 'total_price'])->pluck('total_price')->all(),
        );
    }
}
