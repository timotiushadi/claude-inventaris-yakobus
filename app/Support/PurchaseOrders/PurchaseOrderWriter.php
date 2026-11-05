<?php

namespace App\Support\PurchaseOrders;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SATU-SATUNYA pembuat `purchase_orders` dan penulis isi Draft (header dan baris) plus event pertama
 * (null -> draft), FR-13, BR-51, G-194, G-195, checkpoint 6.5a. Status, klaim aset, dan event transisi
 * milik {@see PurchaseOrderLifecycle}; nomor milik {@see PoNumberIssuer}.
 *
 * URUTAN KUNCI BAKU (analisis deadlock 6.5a, K-1; dibuktikan MySQL M83 sampai M85). Fakta dasar: menyisip baris anak
 * ber-FK memasang kunci BERSAMA pada baris induk, jadi `purchase_order_items.asset_id` = mengunci aset bersama.
 *  - BUAT: [di luar transaksi] berkas penawaran, `PoNumberIssuer::prepare()` -> aset BERSAMA terurut `id` huruf
 *    kecil `SORT_STRING` (PERNYATAAN PERTAMA transaksi) -> Mitra BERSAMA -> baris penghitung EKSKLUSIF -> INSERT
 *    PO -> INSERT baris terurut -> INSERT event.
 *  - UBAH DRAFT: aset (set baru) BERSAMA terurut, pertama -> Mitra BERSAMA -> PO EKSKLUSIF lewat KUNCI UTAMA ->
 *    bandingkan status Draft dan `expected_revision` -> hapus baris lama satu per satu dan sisip baris baru
 *    terurut -> revisi naik.
 * DILARANG memegang baris PO atau penghitung lalu menunggu aset (siklus FK terhadap Lifecycle, yang mengunci aset
 * EKSKLUSIF lebih dulu); DILARANG membaca tanpa kunci sebelum kunci aset pertama (snapshot InnoDB terbentuk pada
 * bacaan tanpa kunci pertama, G-235/M66b), dan jangan dipanggil dari transaksi luar yang sudah membaca.
 * "Tahun" nomor dihitung SEKALI di sini lewat {@see PoNumberIssuer::yearNow()}.
 *
 * Validasi isian murni ada di FormRequest dan diulang {@see PurchaseOrderRules::normalizeItems()} (pertahanan
 * kedua). Perihal dan Rencana Pengerjaan (6.6c) ikut aturan murni yang sama, tanpa query dan di luar transaksi;
 * nilai bawaan Perihal tidak pernah dihitung di sini. Draft menolak aset berstatus milik proses dan aset yang sudah dalam PO aktif (D-2: petunjuk; penentu
 * tetap kunci aset + UNIQUE saat Terbit); aset dipinjam atau hibah Diajukan boleh masuk Draft. Mitra layak = peran
 * Vendor atau Keduanya, aktif, belum dibuang (D-3). Berkas penawaran disimpan SEBELUM transaksi dan dibuang bila
 * apa pun gagal; berkas lama yang diganti dibuang SESUDAH commit.
 */
class PurchaseOrderWriter
{
    public function __construct(
        protected PoNumberIssuer $issuer,
        protected PurchaseOrderFiles $files,
        protected TenantContext $context,
        protected AssetTransactionConditions $conditions,
    ) {}

    /**
     * Buat Draft PO (Rutin atau Insidental) di tenant aktif.
     *
     * @param  array<string, mixed>  $data  `po_type`, `mitra_id`, `subject`, `planned_start_date`, `planned_end_date`, `problem_description`, `note`, `items`
     *
     * @throws PurchaseOrderException
     */
    public function create(array $data, ?UploadedFile $offer, User $by): PurchaseOrder
    {
        $type = PurchaseOrderType::tryFrom((string) ($data['po_type'] ?? '')) ?? throw PurchaseOrderException::invalidInput('jenis PO tidak dikenal');
        $mitraId = (string) ($data['mitra_id'] ?? '');
        $problem = $this->text($data['problem_description'] ?? null);
        $note = $this->text($data['note'] ?? null);
        $items = PurchaseOrderRules::normalizeItems((array) ($data['items'] ?? []));
        [$subject, $planStart, $planEnd] = $this->header($data);
        $this->assertTypeFields($type, $problem, $offer !== null);

        $tenantId = $this->context->id();
        $year = PoNumberIssuer::yearNow();
        $stored = null;

        try {
            if ($offer !== null) {
                $stored = $this->files->store($offer, $tenantId);
            }

            // DI LUAR transaksi (G-67): baris penghitung sudah ada sebelum transaksi, jadi dua pembuat tidak
            // berlomba menyisipnya di dalam transaksi.
            $this->issuer->prepare($type, $year);

            return DB::transaction(function () use ($type, $year, $mitraId, $subject, $planStart, $planEnd, $problem, $note, $items, $stored, $by): PurchaseOrder {
                // Penolakan aset/Mitra dilempar di sini (belum ada PO yang perlu diperiksa lebih dulu).
                $rejection = $this->lockAndCheckAssets($items) ?? $this->lockMitra($mitraId);

                if ($rejection !== null) {
                    throw $rejection;
                }

                $number = $this->issuer->issue($type, $year);

                $order = new PurchaseOrder([
                    'po_number' => $number->poNumber,
                    'po_type' => $type,
                    'number_year' => $number->year,
                    'number_sequence' => $number->sequence,
                    'subject' => $subject,
                    'planned_start_date' => $planStart,
                    'planned_end_date' => $planEnd,
                    'mitra_id' => $mitraId,
                    'status' => PurchaseOrderStatus::Draft,
                    'problem_description' => $problem,
                    'note' => $note,
                    'offer_path' => $stored,
                    'created_by' => $by->id,
                    'updated_by' => $by->id,
                ]);
                // Revisi awal 1 (bukan kolom fillable): atribut model harus terisi, bukan menunggu bawaan database.
                $order->revision = 1;
                $order->save();

                $this->insertItems($order, $items);

                $event = new PurchaseOrderStatusEvent([
                    'purchase_order_id' => $order->id,
                    'from_status' => null,
                    'to_status' => PurchaseOrderStatus::Draft,
                    'actor_user_id' => $by->id,
                ]);
                $event->tenant_id = $order->tenant_id;
                $event->save();

                return $order;
            }, 1);
        } catch (Throwable $e) {
            $this->files->delete($stored);

            throw $e;
        }
    }

    /**
     * Ganti isi Draft (header dan seluruh baris). Jenis dan nomor beku. `$expectedRevision` dibandingkan dengan
     * revisi tersimpan SESUDAH PO terkunci (G-70 butir 3): beda = `stale_revision`. PO yang sudah bukan Draft =
     * `not_draft`.
     *
     * PUT = penggantian penuh (G-272): `subject` yang tak dikirim ditolak (wajib), kedua tanggal Rencana yang tak
     * dikirim menjadi null.
     *
     * @param  array<string, mixed>  $data  `mitra_id`, `subject`, `planned_start_date`, `planned_end_date`, `problem_description`, `note`, `items` (`po_type`, bila ada, harus sama)
     *
     * @throws PurchaseOrderException
     */
    public function updateDraft(PurchaseOrder $order, array $data, ?UploadedFile $offer, int $expectedRevision, User $by): PurchaseOrder
    {
        $orderId = (string) $order->getKey();
        $type = $order->po_type;

        if (isset($data['po_type']) && $data['po_type'] !== $type->value) {
            throw PurchaseOrderException::invalidInput('jenis PO tidak dapat diubah');
        }

        $mitraId = (string) ($data['mitra_id'] ?? '');
        $problem = $this->text($data['problem_description'] ?? null);
        $note = $this->text($data['note'] ?? null);
        $items = PurchaseOrderRules::normalizeItems((array) ($data['items'] ?? []));
        [$subject, $planStart, $planEnd] = $this->header($data);

        if ($offer !== null && $type !== PurchaseOrderType::Insidental) {
            throw PurchaseOrderException::invalidInput('PO Rutin tidak memakai berkas penawaran');
        }

        $stored = null;
        $replaced = null;

        try {
            if ($offer !== null) {
                $stored = $this->files->store($offer, $order->tenant_id);
            }

            $result = DB::transaction(function () use ($orderId, $type, $mitraId, $subject, $planStart, $planEnd, $problem, $note, $items, $stored, $expectedRevision, $by, &$replaced): PurchaseOrder {
                // Aset (set baru) BERSAMA terurut: pernyataan pertama transaksi.
                // Kunci diambil dalam urutan baku, tetapi penolakan aset/Mitra/status milik proses DITAHAN sampai status Draft dan
                // revisi PO terperiksa: PO yang sudah Terbit harus dijawab `not_draft`, bukan `asset_in_active_po` karena asetnya
                // sendiri sudah mengklaim, atau karena Mitra/aset berubah sesudah Terbit (urutan kunci tidak berubah).
                $rejection = $this->lockAndCheckAssets($items) ?? $this->lockMitra($mitraId);

                /** @var PurchaseOrder $locked */
                $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

                if ($locked->status !== PurchaseOrderStatus::Draft) {
                    throw PurchaseOrderException::notDraft($orderId);
                }

                if ($locked->revision !== $expectedRevision) {
                    throw PurchaseOrderException::staleRevision($orderId);
                }

                if ($rejection !== null) {
                    throw $rejection;
                }

                $offerPath = $stored ?? $locked->offer_path;
                $this->assertTypeFields($type, $problem, $offerPath !== null);

                foreach (PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->orderBy('id')->get() as $item) {
                    PurchaseOrderItem::deletingForDraft(fn () => $item->delete());
                }

                $this->insertItems($locked, $items);

                $replaced = $stored !== null ? $locked->offer_path : null;

                PurchaseOrder::unlocking(['revision', 'updated_by'], function () use ($locked, $mitraId, $subject, $planStart, $planEnd, $problem, $note, $offerPath, $by): void {
                    $locked->mitra_id = $mitraId;
                    $locked->subject = $subject;
                    $locked->planned_start_date = $planStart === null ? null : CarbonImmutable::parse($planStart);
                    $locked->planned_end_date = $planEnd === null ? null : CarbonImmutable::parse($planEnd);
                    $locked->problem_description = $problem;
                    $locked->note = $note;
                    $locked->offer_path = $offerPath;
                    $locked->updated_by = $by->id;
                    $locked->revision = $locked->revision + 1;
                    $locked->save();
                });

                return $locked;
            }, 1);
        } catch (Throwable $e) {
            $this->files->delete($stored);

            throw $e;
        }

        // Sesudah commit: berkas lama yang diganti tidak dibutuhkan lagi.
        $this->files->delete($replaced);

        return $result;
    }

    /**
     * Kunci aset BERSAMA satu per satu menurut urutan baku (id huruf kecil, `SORT_STRING`; `$items` sudah terurut
     * {@see PurchaseOrderRules::normalizeItems()}), PERNYATAAN PERTAMA transaksi. Baru sesudah SEMUA aset terkunci,
     * status dan penanda dibaca dari baris terkunci (D-2). Aset tenant lain atau yang tidak ada = `asset_unavailable`
     * tanpa membedakan (TenantScope, ADR-0001).
     *
     * @param  list<array{asset_id: string, unit_price: string, quantity: int, note: string|null}>  $items
     * @return PurchaseOrderException|null penolakan yang DITAHAN pemanggil (`asset_locked`, `asset_in_active_po`) supaya status Draft PO diperiksa lebih dulu pada Ubah Draft; `asset_unavailable` langsung dilempar
     *
     * @throws PurchaseOrderException
     */
    protected function lockAndCheckAssets(array $items): ?PurchaseOrderException
    {
        $locked = [];

        foreach ($items as $row) {
            $asset = Asset::query()->sharedLock()->find($row['asset_id']);

            if ($asset === null) {
                throw PurchaseOrderException::assetUnavailable($row['asset_id']);
            }

            $locked[] = $asset;
        }

        $statuses = [];

        foreach ($locked as $asset) {
            $status = $statuses[$asset->master_status_id] ??= MasterStatus::withTrashed()->findOrFail($asset->master_status_id);
            $reason = $this->draftBlockingReason($asset, $status);

            if ($reason !== null) {
                return $reason === PurchaseOrderException::REASON_ASSET_LOCKED
                    ? PurchaseOrderException::assetLocked($asset->id)
                    : PurchaseOrderException::assetInActivePurchaseOrder(null, $asset->id);
            }
        }

        return null;
    }

    /**
     * Alasan aset tidak boleh masuk Draft PO (D-2, G-192), murni tanpa query dan tanpa kunci: SATU aturan untuk
     * penulis ({@see self::lockAndCheckAssets()}, atas baris terkunci) dan untuk petunjuk layar (atas baris tanpa
     * kunci). Urutan pemeriksaan: status milik proses lebih dulu, lalu PO aktif. Aset dipinjam dan hibah Diajukan
     * boleh masuk Draft, jadi bukan alasan.
     *
     * @return string|null `PurchaseOrderException::REASON_ASSET_LOCKED`, `REASON_ASSET_IN_ACTIVE_PO`, atau null
     */
    public function draftBlockingReason(Asset $asset, MasterStatus $status): ?string
    {
        if ($status->isOwnedByProcess()) {
            return PurchaseOrderException::REASON_ASSET_LOCKED;
        }

        if ($this->conditions->isInActivePurchaseOrder($asset)) {
            return PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO;
        }

        return null;
    }

    /**
     * Kunci Mitra BERSAMA (sisipan `mitra_id` ber-FK memang memasangnya). Layak: Vendor atau Keduanya, aktif,
     * belum dibuang (D-3). Celah cek-lalu-buang Mitra (G-66) tidak diperlebar.
     *
     * @throws PurchaseOrderException
     */
    protected function lockMitra(string $mitraId): ?PurchaseOrderException
    {
        $mitra = $mitraId === '' ? null : Partner::query()->whereKey($mitraId)->sharedLock()->first();

        if ($mitra === null || ! $mitra->isEligibleForPurchaseOrder()) {
            return PurchaseOrderException::mitraUnavailable($mitraId);
        }

        return null;
    }

    /**
     * Sisip baris terurut menurut id aset; total dihitung server dalam sen.
     *
     * @param  list<array{asset_id: string, unit_price: string, quantity: int, note: string|null}>  $items
     */
    protected function insertItems(PurchaseOrder $order, array $items): void
    {
        foreach ($items as $row) {
            $item = new PurchaseOrderItem([
                'purchase_order_id' => $order->id,
                'asset_id' => $row['asset_id'],
                'unit_price' => $row['unit_price'],
                'quantity' => $row['quantity'],
                'total_price' => PurchaseOrderRules::lineTotal($row['unit_price'], $row['quantity']),
                'note' => $row['note'],
            ]);
            $item->tenant_id = $order->tenant_id;
            $item->save();
        }
    }

    /**
     * Insidental wajib punya deskripsi masalah dan SATU berkas penawaran final (K-5 a); Rutin tidak memakai berkas.
     *
     * @throws PurchaseOrderException
     */
    protected function assertTypeFields(PurchaseOrderType $type, ?string $problem, bool $hasOffer): void
    {
        if ($type === PurchaseOrderType::Insidental && ($problem === null || ! $hasOffer)) {
            throw PurchaseOrderException::invalidInput('PO Insidental wajib punya deskripsi masalah dan berkas penawaran');
        }

        if ($type === PurchaseOrderType::Rutin && $hasOffer) {
            throw PurchaseOrderException::invalidInput('PO Rutin tidak memakai berkas penawaran');
        }
    }

    /**
     * Perihal dan Rencana Pengerjaan lembar (6.6c, Q-2/Q-3): aturan MURNI tanpa query, dipanggil DI LUAR transaksi
     * (di samping {@see PurchaseOrderRules::normalizeItems()}), jadi tidak menyentuh urutan kunci. Nilai bawaan
     * Perihal (dari Jenis Pekerjaan atau Mitra) TIDAK pernah dihitung di penulis. Kolom ini beku sejak Terbit karena
     * tidak masuk `PurchaseOrder::UNLOCKABLE_COLUMNS`.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string|null, 2: string|null} [perihal, mulai, selesai]
     *
     * @throws PurchaseOrderException
     */
    protected function header(array $data): array
    {
        $subject = PurchaseOrderRules::normalizeSubject($data['subject'] ?? null, required: true);
        [$start, $end] = PurchaseOrderRules::normalizePlan($data['planned_start_date'] ?? null, $data['planned_end_date'] ?? null);

        return [(string) $subject, $start, $end];
    }

    protected function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
