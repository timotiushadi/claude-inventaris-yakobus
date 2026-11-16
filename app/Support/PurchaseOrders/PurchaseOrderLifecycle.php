<?php

namespace App\Support\PurchaseOrders;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorProposalAutoRejection;
use App\Exceptions\PurchaseOrderException;
use App\Exceptions\VendorProposalException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\InterTenantTransfer;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantTransferLedger;
use App\Support\VendorWork\VendorWorkRecorder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * SATU-SATUNYA penulis `purchase_orders.status` dan `purchase_orders.signed_scan_path`,
 * `purchase_order_items.active_asset_id`, `assets.active_purchase_order_id`, dan event transisi (BR-137, G-192,
 * G-195), checkpoint 6.5a dan 6.6a. Peta transisi ada di {@see PurchaseOrderStatus::allowedNext()} (satu tempat).
 *
 * PINTU PUBLIK (6.6a): {@see self::issue()} / {@see self::issueWithUpload()} (Draft -> Terbit, unggah scan ber-TTD)
 * dan {@see self::cancel()} (Draft | Terbit | Dalam Pengerjaan -> Dibatalkan, alasan wajib). Transisi lain
 * (Terbit -> Dalam Pengerjaan, Selesai, Ditutup) milik 6.8/6.11 dan hanya hidup di inti `protected`
 * ({@see self::transition()}), yang juga dipakai subkelas test (`Tests\Support\PurchaseOrderLifecycleProbe`, preseden
 * subkelas anonim `AssetMover`). Inti menegakkan INVARIAN: masuk himpunan aktif (Terbit, Dalam Pengerjaan, Selesai) =
 * setiap aset harus bebas penanda (jika tidak `asset_in_active_po` dan SELURUH PO ditolak, tanpa klaim sebagian), tenant
 * aset = tenant PO, lalu `active_asset_id` baris dan penanda aset terisi; keluar himpunan aktif = keduanya dikosongkan;
 * antar status aktif = klaim tidak disentuh. Validasi bisnis Terbit (status aset, dipinjam, hibah, Mitra) dan penutupan
 * Sesi Kerja saat Batal ada di {@see self::guardTransition()}, DI INTI, supaya tidak ada jalan ke Terbit/Batal (termasuk
 * subkelas test) yang melompatinya.
 *
 * URUTAN KUNCI BAKU (analisis deadlock 6.5a K-1 dan 6.6a; dibuktikan MySQL M80 sampai M99):
 *  1. [DI LUAR transaksi] berkas ber-TTD disimpan (Terbit); id aset, id baris PO, dan `mitra_id` dibaca TANPA kunci
 *     (hanya untuk tahu apa yang dikunci);
 *  2. aset EKSKLUSIF, terurut `id` huruf kecil `SORT_STRING`, PERNYATAAN PERTAMA transaksi (G-125, G-235);
 *  3. (hanya Terbit) Mitra BERSAMA, urutan yang sama dengan penulis Draft (aset -> Mitra -> PO); Mitra SESUDAH PO
 *     = risiko siklus tiga pihak;
 *  4. PO EKSKLUSIF lewat KUNCI UTAMA;
 *  5. `expected_revision`, peta transisi, dan `mitra_id` dicocokkan (beda = `po_changed`);
 *  6. baris PO EKSKLUSIF lewat KUNCI UTAMA per id terurut (BUKAN kunci rentang `where purchase_order_id`: gap lock
 *     menahan sisipan Draft lain, pelajaran M14c/M63; BUKAN bacaan biasa: snapshot basi, klaim jatuh ke baris
 *     terhapus). Baris yang hilang atau himpunan aset yang berbeda = `po_changed`. Aman karena penulis Draft selalu
 *     menghapus lalu menyisip ulang dengan id baru;
 *  7. (masuk aktif) baris status aset BERSAMA terurut (G-128: Admin yang mengedit status menunggu); baris DISIMPAN;
 *  8. {@see self::guardTransition()}: validasi bisnis Terbit (bacaan biasa `asset_loans`/`inter_tenant_transfers`
 *     SESUDAH kunci aset) atau, pada Batal, penolakan otomatis usulan status vendor yang menunggu (6.9b-1; usulan dikunci
 *     lewat kunci utama terurut) lalu penutupan Sesi Kerja (dikunci PALING AKHIR lewat kunci utama sebagai anak PO), sebelum
 *     tulisan apa pun;
 *  9. tulis `active_asset_id` baris; lalu penanda aset lewat `Asset::unlocking(['active_purchase_order_id'])` PER BARIS
 *     (DILARANG update massal); lalu status PO (+ `signed_scan_path` pada Terbit, di `save()` yang sama) dan revisi;
 *     lalu event.
 * Penanda aset TIDAK pernah ditulis sebelum PO terkunci (S->X: UPDATE kolom FK memasang kunci BERSAMA pada baris
 * PO induknya). KEWAJIBAN PEMANGGIL (aturan docblock, bukan penjaga kode, G-235/G-245): pintu publik dipanggil sebagai
 * transaksi TERLUAR (hanya dari controller); jangan dipanggil dari transaksi luar yang sudah membaca. Inti menolak
 * berjalan di luar transaksi ({@see self::transitionLocked()}). Risiko diterima: kelas M23/M47 (kunci status bersama
 * lawan edit status Admin; korban 1213 ditangani `ConcurrencyFailure` di controller).
 */
class PurchaseOrderLifecycle
{
    public function __construct(
        protected PurchaseOrderFiles $files,
        protected WorkSessionTerminator $terminator,
        protected PendingProposalRejector $proposals,
    ) {}

    /**
     * Terbitkan Draft: jalur berkas ber-TTD yang SUDAH tersimpan. Jalur harus berbentuk jalur PO ini dan berkasnya ada
     * ({@see PurchaseOrderFiles::belongsToOrder()}); ketidaksesuaian = `signed_scan_invalid`. `$expectedRevision`
     * dibandingkan SESUDAH PO terkunci; klik ganda gagal `stale_revision`. Satu transaksi, tanpa percobaan ulang.
     * Pemanggil yang memegang berkas ber-TTD (jalur sudah tersimpan) WAJIB membuangnya bila pintu ini menolak atau
     * gagal; {@see self::issueWithUpload()} melakukannya sendiri.
     *
     * @throws PurchaseOrderException
     */
    public function issue(PurchaseOrder $order, string $signedPath, int $expectedRevision, User $by): PurchaseOrder
    {
        $orderId = (string) $order->getKey();

        if (! PurchaseOrderFiles::belongsToOrder($signedPath, (string) $order->tenant_id, $orderId) || ! $this->files->exists($signedPath)) {
            throw PurchaseOrderException::signedScanInvalid($orderId);
        }

        try {
            return $this->transition($order, PurchaseOrderStatus::Terbit, $expectedRevision, $by, signedPath: $signedPath);
        } catch (PurchaseOrderException $e) {
            // Penolakan bisnis Terbit dijawab pada SATU kunci galat `issue` yang dibaca dialog unggah (MAJOR-1).
            throw in_array($e->reason, PurchaseOrderException::ISSUE_FIELD_REASONS, true) ? $e->onField(PurchaseOrderException::ISSUE_FIELD) : $e;
        }
    }

    /**
     * Seperti {@see self::issue()} tetapi berkas diunggah di sini: disimpan SEBELUM transaksi dan dibuang bila
     * pengecualian apa pun terjadi (termasuk korban konkurensi), sepola `InterTenantGrantor::closeAtOriginWithUpload()`.
     * Pembuangan terjadi di dalam method ini, jadi pemanggil yang membungkusnya dengan
     * `ConcurrencyFailure::attempt()` tidak pernah meninggalkan berkas yatim saat `attempt()` menelan galat. PO yang
     * tidak terlihat di tenant aktif ditolak SEBELUM berkas ditulis ({@see ModelNotFoundException}).
     *
     * @throws PurchaseOrderException
     * @throws ModelNotFoundException
     */
    public function issueWithUpload(PurchaseOrder $order, UploadedFile $file, int $expectedRevision, User $by): PurchaseOrder
    {
        $orderId = (string) $order->getKey();

        if (! PurchaseOrder::query()->whereKey($orderId)->exists()) {
            throw (new ModelNotFoundException)->setModel(PurchaseOrder::class, [$orderId]);
        }

        $path = $this->files->storeSigned($file, (string) $order->tenant_id, $orderId);

        try {
            return $this->issue($order, $path, $expectedRevision, $by);
        } catch (Throwable $e) {
            $this->files->delete($path);

            throw $e;
        }
    }

    /**
     * Batalkan PO (Draft, Terbit, atau Dalam Pengerjaan). Alasan wajib terisi setelah `trim`, paling banyak
     * {@see PurchaseOrderException::CANCEL_REASON_MAX} karakter (`mb_strlen`); disimpan sebagai `note` event (DA-1).
     * Terbit/Dalam Pengerjaan -> Dibatalkan melepas klaim aset. Batal ganda gagal `stale_revision`; status akhir
     * (Dibatalkan, Selesai, Ditutup) `transition_not_allowed`. Catatan: `trim()` tidak membuang spasi Unicode (NBSP);
     * alasan yang hanya berisi NBSP lolos sebagai terisi (pola sama `InterTenantGrantException`, diterima). Sejak 6.9b-1 semua usulan
     * status vendor yang masih menunggu milik PO ikut DITOLAK OTOMATIS di transaksi yang sama (alasan = catatan keputusan).
     *
     * @throws PurchaseOrderException
     * @throws VendorProposalException hanya bila kelak `CANCEL_REASON_MAX` melebihi batas catatan keputusan (dijaga A26)
     */
    public function cancel(PurchaseOrder $order, string $reason, int $expectedRevision, User $by): PurchaseOrder
    {
        $orderId = (string) $order->getKey();
        $reason = trim($reason);

        if ($reason === '') {
            throw PurchaseOrderException::cancelReasonRequired($orderId);
        }

        if (mb_strlen($reason) > PurchaseOrderException::CANCEL_REASON_MAX) {
            throw PurchaseOrderException::cancelReasonTooLong($orderId);
        }

        return $this->transition($order, PurchaseOrderStatus::Dibatalkan, $expectedRevision, $by, $reason);
    }

    /**
     * Alasan aset ini menghalangi PO Terbit, atau null bila boleh. FUNGSI MURNI (tanpa query, tanpa kunci) dan SATU-
     * SATUNYA aturan: dipakai {@see self::guardTransition()} atas baris yang SUDAH terkunci dan layar sebagai petunjuk
     * ({@see self::issueBlockers()}, hasilnya bisa basi). Urutan: status milik proses (aturan Draft yang sama, DA-5),
     * lalu dipinjam (`is_on_loan` ATAU peminjaman terbuka; keadaan macet `is_on_loan` tanpa baris tetap menghalangi),
     * lalu hibah antar tenant yang masih berjalan. "Dalam PO aktif" TIDAK di sini: itu klaim, ditegakkan
     * {@see self::assertClaimable()} dan UNIQUE.
     *
     * @return string|null `PurchaseOrderException::REASON_ASSET_LOCKED`, `REASON_ASSET_ON_LOAN`, `REASON_ASSET_GRANT_OPEN`, atau null
     */
    public static function issueBlockingReason(Asset $asset, MasterStatus $status, bool $openLoan, bool $openGrant): ?string
    {
        if ($status->isOwnedByProcess()) {
            return PurchaseOrderException::REASON_ASSET_LOCKED;
        }

        if ($asset->is_on_loan || $openLoan) {
            return PurchaseOrderException::REASON_ASSET_ON_LOAN;
        }

        if ($openGrant) {
            return PurchaseOrderException::REASON_ASSET_GRANT_OPEN;
        }

        return null;
    }

    /**
     * Alasan Mitra menghalangi PO Terbit (Q6 = A): predikat yang SAMA dengan Draft,
     * {@see Partner::isEligibleForPurchaseOrder()}; null (tidak ada, tak terlihat karena dibuang) juga ditolak.
     * Murni, tanpa query.
     *
     * @return string|null `PurchaseOrderException::REASON_MITRA_UNAVAILABLE` atau null
     */
    public static function mitraBlockingReason(?Partner $mitra): ?string
    {
        return $mitra === null || ! $mitra->isEligibleForPurchaseOrder()
            ? PurchaseOrderException::REASON_MITRA_UNAVAILABLE
            : null;
    }

    /**
     * Petunjuk untuk layar: aset mana yang menghalangi Terbit dan alasannya, TANPA kunci dan dengan jumlah kueri
     * konstan (status, peminjaman terbuka, hibah terbuka: tiga kueri `whereIn` berapa pun jumlah asetnya). Aturannya
     * {@see self::issueBlockingReason()}; hasilnya petunjuk yang bisa basi, penentu akhir tetap penulis berkunci.
     *
     * @param  iterable<Asset>  $assets  baris aset dengan `master_status_id` dan `is_on_loan` termuat
     * @return array<string, string> id aset => alasan (`asset_in_active_po` lebih dulu, lalu {@see self::issueBlockingReason()}), hanya aset yang terhalang, urutan masukan
     */
    public function issueBlockers(iterable $assets): array
    {
        $list = collect($assets)->values();

        if ($list->isEmpty()) {
            return [];
        }

        $statuses = MasterStatus::withTrashed()->whereIn('id', $list->pluck('master_status_id')->unique()->values()->all())->get()->keyBy('id');
        $facts = $this->openFacts(array_values(array_map(fn (Asset $asset): string => $asset->id, $list->all())));
        $blockers = [];

        foreach ($list as $asset) {
            /** @var MasterStatus $status */
            $status = $statuses->get($asset->master_status_id) ?? MasterStatus::withTrashed()->findOrFail($asset->master_status_id);

            // Urutan yang sama dengan jalur berkunci: klaim PO aktif lain (assertClaimable) sebelum aturan bisnis (guardTransition).
            if (! array_key_exists('active_purchase_order_id', $asset->getAttributes())) {
                throw new LogicException('Aset dimuat tanpa kolom active_purchase_order_id; petunjuk Terbit membutuhkannya (BR-137).');
            }

            if ($asset->active_purchase_order_id !== null) {
                $blockers[$asset->id] = PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO;

                continue;
            }

            $reason = self::issueBlockingReason($asset, $status, isset($facts['loans'][$asset->id]), isset($facts['grants'][$asset->id]));

            if ($reason !== null) {
                $blockers[$asset->id] = $reason;
            }
        }

        return $blockers;
    }

    /**
     * Seluruh transisi, termasuk pembacaan id di luar transaksi dan transaksinya sendiri (tanpa percobaan ulang;
     * kegagalan konkurensi diserahkan ke pemanggil lewat `ConcurrencyFailure`).
     *
     * @throws PurchaseOrderException
     */
    protected function transition(PurchaseOrder $order, PurchaseOrderStatus $to, int $expectedRevision, User $by, ?string $note = null, ?string $workSessionId = null, ?string $signedPath = null): PurchaseOrder
    {
        $orderId = (string) $order->getKey();

        // Langkah 1: tanpa kunci, di luar transaksi.
        $rows = PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->get(['id', 'asset_id']);
        $assetIds = PurchaseOrderRules::sortedAssetIds($rows->pluck('asset_id')->all());
        $itemIds = PurchaseOrderRules::sortedAssetIds($rows->pluck('id')->all());
        $mitraId = $to === PurchaseOrderStatus::Terbit
            ? PurchaseOrder::query()->whereKey($orderId)->value('mitra_id')
            : null;

        return DB::transaction(
            fn (): PurchaseOrder => $this->transitionLocked($orderId, $to, $expectedRevision, $by, $note, $workSessionId, $assetIds, $itemIds, is_string($mitraId) ? $mitraId : null, $signedPath),
            1,
        );
    }

    /**
     * Tulis klaim satu baris (`active_asset_id` = id aset sendiri, atau null) di dalam `unlocking()`.
     *
     * @throws UniqueConstraintViolationException bila UNIQUE `poi_active_asset_unique` menolak klaim ganda
     */
    protected function writeItemClaim(PurchaseOrderItem $item, bool $claim): void
    {
        PurchaseOrderItem::unlocking(['active_asset_id'], function () use ($item, $claim): void {
            $item->active_asset_id = $claim ? $item->asset_id : null;
            $item->save();
        });
    }

    /**
     * Pemeriksaan klaim SEBELUM satu pun tulisan (tidak ada klaim sebagian): tenant aset = tenant PO dan penanda aset
     * kosong. Dibaca dari baris yang SUDAH dikunci EKSKLUSIF. Method terpisah supaya test dapat mematikannya dan
     * membuktikan UNIQUE `poi_active_asset_unique` sebagai lapis terakhir (M87).
     *
     * @param  array<string, Asset>  $assets
     *
     * @throws PurchaseOrderException
     */
    protected function assertClaimable(PurchaseOrder $order, array $assets): void
    {
        foreach ($assets as $asset) {
            if ($asset->tenant_id !== $order->tenant_id) {
                throw PurchaseOrderException::tenantMismatch();
            }

            if ($asset->active_purchase_order_id !== null) {
                throw PurchaseOrderException::assetInActivePurchaseOrder($order->id, $asset->id, $asset->asset_number);
            }
        }
    }

    /**
     * Apakah pelanggaran UNIQUE ini milik `poi_active_asset_unique` (satu aset satu PO aktif)? Dikenali dari PESAN ASLI
     * MySQL ("... for key 'purchase_order_items.poi_active_asset_unique'") dan SQLite ("UNIQUE constraint failed:
     * purchase_order_items.active_asset_id"), pola {@see InterTenantTransferLedger::isStepUniqueViolation()}.
     */
    public static function isActiveAssetUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        return str_contains($e->getMessage(), 'poi_active_asset_unique')
            || str_contains($e->getMessage(), 'purchase_order_items.active_asset_id');
    }

    /**
     * Peminjaman terbuka dan hibah antar tenant yang masih berjalan untuk sekumpulan aset: DUA kueri `whereIn`,
     * berapa pun jumlah asetnya (dipakai jalur berkunci dan petunjuk layar). Bacaan biasa; di jalur berkunci dipanggil
     * SESUDAH kunci aset (aset yang dikunci eksklusif tidak bisa dipinjam/dihibahkan sebelum commit).
     *
     * @param  list<string>  $assetIds
     * @return array{loans: array<string, true>, grants: array<string, true>}
     */
    protected function openFacts(array $assetIds): array
    {
        $loans = AssetLoan::query()->whereIn('asset_id', $assetIds)->whereNull('actual_return_date')->pluck('asset_id')->all();
        $grants = InterTenantTransfer::query()->inGrantProcess()->whereIn('from_asset_id', $assetIds)->pluck('from_asset_id')->all();

        return [
            'loans' => array_fill_keys(array_map('strval', $loans), true),
            'grants' => array_fill_keys(array_map('strval', $grants), true),
        ];
    }

    /**
     * Pengait validasi bisnis di INTI, dipanggil sesudah semua kunci dipegang dan sebelum tulisan apa pun:
     *  - Terbit: setiap aset (urut kunci; penghalang PERTAMA yang dilaporkan, lengkap dengan nomor asetnya, DA-6) lolos
     *    {@see self::issueBlockingReason()}, lalu Mitra terkunci lolos {@see self::mitraBlockingReason()} (Q6);
     *  - Dibatalkan: DUA langkah berurutan. (1) {@see PendingProposalRejector::rejectPendingForEndedOrder()} (6.9b-1, lewat kontrak;
     *    implementasinya dibinding di `AppServiceProvider`): semua usulan status vendor yang masih menunggu milik PO ditolak otomatis dengan alasan
     *    pembatalan (`$note`) sebagai catatan dan `$by` sebagai pelaku; usulan dikunci lewat kunci utama terurut, SESUDAH aset -> PO
     *    -> baris PO. (2) {@see WorkSessionTerminator::terminateForCancellation()} SATU kali (Q7), implementasi sungguhan
     *    `WorkSessionManager` sejak 6.7a. Sesi Kerja dikunci PALING AKHIR (lewat kunci utama, sebagai anak PO), sesudah aset
     *    -> PO -> baris PO -> usulan; pengait ini sengaja berada SESUDAH kunci-kunci itu (ADR-0013 butir 18, G-288). Jangan
     *    memindahkannya ke awal transaksi (M110 dan M116 memerah) dan jangan menukar urutan (1)-(2).
     * Subkelas yang menimpa pengait ini melepas penjaga (termasuk penolakan otomatis usulan); hanya boleh di test yang
     * membuktikan lapis lain.
     *
     * @param  array<string, Asset>  $assets  aset terkunci eksklusif, kunci = id
     * @param  string|null  $note  alasan pembatalan (Dibatalkan); catatan keputusan penolakan otomatis
     * @param  array<string, MasterStatus>  $statuses  baris status terkunci bersama (hanya saat masuk himpunan aktif), kunci = id status
     *
     * @throws PurchaseOrderException
     */
    protected function guardTransition(PurchaseOrder $order, PurchaseOrderStatus $to, array $assets, array $statuses, ?Partner $mitra, User $by, ?string $note = null): void
    {
        if ($to === PurchaseOrderStatus::Terbit) {
            $facts = $this->openFacts(array_keys($assets));

            foreach ($assets as $assetId => $asset) {
                $reason = self::issueBlockingReason($asset, $statuses[$asset->master_status_id], isset($facts['loans'][$assetId]), isset($facts['grants'][$assetId]));

                if ($reason !== null) {
                    throw $this->blockingException($reason, $order, $asset);
                }
            }

            if (self::mitraBlockingReason($mitra) !== null) {
                throw PurchaseOrderException::mitraUnavailable((string) $order->mitra_id);
            }
        }

        if ($to === PurchaseOrderStatus::Dibatalkan) {
            // `null` (transisi tanpa alasan) diteruskan sebagai teks kosong supaya penolak MENOLAK keras (note_required); tidak ada jalan diam-diam.
            // Urutan TETAP (6.9b-1, ADR-0013 butir 18): usulan menunggu ditolak otomatis dulu, Sesi Kerja dikunci PALING AKHIR.
            $this->proposals->rejectPendingForEndedOrder($order, $assets, VendorProposalAutoRejection::PoDibatalkan, $by, $note ?? '');
            $this->terminator->terminateForCancellation($order, $by);
        }
    }

    protected function blockingException(string $reason, PurchaseOrder $order, Asset $asset): PurchaseOrderException
    {
        return match ($reason) {
            PurchaseOrderException::REASON_ASSET_LOCKED => PurchaseOrderException::assetLocked($asset->id, $asset->asset_number, $order->id),
            PurchaseOrderException::REASON_ASSET_ON_LOAN => PurchaseOrderException::assetOnLoan($order->id, $asset->id, $asset->asset_number),
            default => PurchaseOrderException::assetGrantOpen($order->id, $asset->id, $asset->asset_number),
        };
    }

    /**
     * Inti transisi, WAJIB di dalam transaksi dan sebagai pernyataan pertama transaksi itu.
     *
     * @param  list<string>  $assetIds  id aset baris PO yang dibaca tanpa kunci di luar transaksi (terurut baku)
     * @param  list<string>  $itemIds  id baris PO yang dibaca tanpa kunci di luar transaksi (terurut baku)
     * @param  string|null  $mitraId  `mitra_id` PO yang dibaca tanpa kunci; dipakai hanya untuk Terbit (Mitra dikunci bersama)
     * @param  string|null  $signedPath  jalur berkas ber-TTD yang ditulis di `save()` yang sama dengan status; hanya untuk Terbit
     *
     * @throws PurchaseOrderException
     */
    protected function transitionLocked(string $orderId, PurchaseOrderStatus $to, int $expectedRevision, User $by, ?string $note, ?string $workSessionId, array $assetIds, array $itemIds, ?string $mitraId = null, ?string $signedPath = null): PurchaseOrder
    {
        if (DB::transactionLevel() < 1) {
            throw PurchaseOrderException::notInTransaction();
        }

        if ($signedPath !== null && $to !== PurchaseOrderStatus::Terbit) {
            throw new LogicException('Berkas bertanda tangan hanya ditulis pada transisi ke Terbit.');
        }

        // Langkah 2: aset EKSKLUSIF terurut. Aset tenant lain / tidak ada = PO berubah di bawah pemanggil.
        $assets = [];

        foreach ($assetIds as $assetId) {
            $asset = Asset::query()->lockForUpdate()->find($assetId);

            if ($asset === null) {
                throw PurchaseOrderException::purchaseOrderChanged($orderId);
            }

            $assets[$assetId] = $asset;
        }

        // Langkah 3: Mitra BERSAMA, sesudah aset dan SEBELUM PO, hanya untuk Terbit. Mitra yang sudah dibuang/tidak ada
        // menghasilkan null dan ditolak di pengait (sesudah revisi dan peta diperiksa).
        $mitra = $to === PurchaseOrderStatus::Terbit && $mitraId !== null
            ? Partner::query()->whereKey($mitraId)->sharedLock()->first()
            : null;

        // Langkah 4-5: PO EKSKLUSIF lewat kunci utama, revisi, peta.
        /** @var PurchaseOrder $order */
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

        if ($order->revision !== $expectedRevision) {
            throw PurchaseOrderException::staleRevision($orderId);
        }

        $from = $order->status;

        if (! $from->canTransitionTo($to)) {
            throw PurchaseOrderException::transitionNotAllowed($orderId, $from->value, $to->value);
        }

        if ($to === PurchaseOrderStatus::Terbit && $order->mitra_id !== $mitraId) {
            throw PurchaseOrderException::purchaseOrderChanged($orderId);
        }

        // Langkah 6: baris PO EKSKLUSIF lewat KUNCI UTAMA per id terurut (bukan kunci rentang, bukan bacaan biasa).
        $items = [];

        foreach ($itemIds as $itemId) {
            $item = PurchaseOrderItem::query()->lockForUpdate()->find($itemId);

            if ($item === null || $item->purchase_order_id !== $orderId) {
                throw PurchaseOrderException::purchaseOrderChanged($orderId);
            }

            $items[] = $item;
        }

        $current = PurchaseOrderRules::sortedAssetIds(array_map(fn (PurchaseOrderItem $item): string => $item->asset_id, $items));

        if ($current !== $assetIds) {
            throw PurchaseOrderException::purchaseOrderChanged($orderId);
        }

        $entering = ! $from->isActive() && $to->isActive();
        $leaving = $from->isActive() && ! $to->isActive();
        $statuses = [];

        if ($entering) {
            $this->assertClaimable($order, $assets);

            // Langkah 7: baris status aset BERSAMA terurut (G-128); baris DISIMPAN untuk validasi bisnis di pengait.
            $statusIds = array_values(array_unique(array_map(fn (Asset $asset): string => $asset->master_status_id, $assets)));
            sort($statusIds, SORT_STRING);

            foreach ($statusIds as $statusId) {
                $statuses[$statusId] = MasterStatus::query()->withTrashed()->whereKey($statusId)->sharedLock()->firstOrFail();
            }
        }

        // Langkah 8: validasi bisnis / penutupan Sesi Kerja, sebelum tulisan apa pun.
        $this->guardTransition($order, $to, $assets, $statuses, $mitra, $by, $note);

        // Langkah 9: klaim, lalu penanda aset per baris, lalu status PO, lalu event.
        if ($entering || $leaving) {
            $claim = $entering;

            foreach ($items as $item) {
                try {
                    $this->writeItemClaim($item, $claim);
                } catch (UniqueConstraintViolationException $e) {
                    // Lapis terakhir (G-195): UNIQUE `active_asset_id` menolak klaim ganda yang lolos pemeriksaan di atas.
                    if (self::isActiveAssetUniqueViolation($e)) {
                        throw PurchaseOrderException::assetInActivePurchaseOrder($orderId, (string) $item->asset_id, ($assets[strtolower((string) $item->asset_id)] ?? null)?->asset_number);
                    }

                    throw $e;
                }
            }

            foreach ($assets as $asset) {
                Asset::unlocking(['active_purchase_order_id'], function () use ($asset, $order, $claim): void {
                    $asset->active_purchase_order_id = $claim ? $order->id : null;
                    $asset->save();
                });
            }
        }

        $this->persistTransition($order, $from, $to, $by, $note, $workSessionId, $signedPath);

        return $order;
    }

    /**
     * Langkah 9 (bagian akhir) yang dipakai bersama: status PO (+ `signed_scan_path` pada Terbit, di `save()` yang sama), revisi
     * +1, `updated_by`, lalu SATU event transisi (invarian "satu transisi = +1 revisi + 1 event", dasar
     * `PurchaseOrderPrintPayload::contentRevision()`). Dipakai {@see self::transitionLocked()} (pelaku pengguna) dan
     * {@see self::markInProgressByWorkSession()} (pelaku Sesi Kerja vendor: `$by` null, `$workSessionId` terisi). PO WAJIB sudah
     * terkunci pemanggil; method ini tidak mengunci apa pun.
     *
     * @param  User|null  $by  null hanya untuk transisi sistem oleh vendor: `updated_by` dan `actor_user_id` NULL
     */
    protected function persistTransition(PurchaseOrder $order, PurchaseOrderStatus $from, PurchaseOrderStatus $to, ?User $by, ?string $note, ?string $workSessionId, ?string $signedPath): void
    {
        $columns = $signedPath === null ? ['status', 'revision', 'updated_by'] : ['status', 'revision', 'updated_by', 'signed_scan_path'];

        PurchaseOrder::unlocking($columns, function () use ($order, $to, $by, $signedPath): void {
            $order->status = $to;
            $order->revision = $order->revision + 1;
            $order->updated_by = $by?->id;

            if ($signedPath !== null) {
                $order->signed_scan_path = $signedPath;
            }

            $order->save();
        });

        $event = new PurchaseOrderStatusEvent([
            'purchase_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'actor_user_id' => $by?->id,
            'work_session_id' => $workSessionId,
        ]);
        $event->tenant_id = $order->tenant_id;
        $event->save();
    }

    /**
     * Transisi sistem Terbit -> Dalam Pengerjaan atas Mulai pertama vendor (ADR-0013 butir 14-19, G-325, checkpoint 6.8a). SATU-
     * SATUNYA pemanggilnya {@see VendorWorkRecorder} (penjaga K10). Tanpa pengguna dan tanpa revisi dari klien: pelakunya Sesi
     * Kerja ($lockedSession), jadi `updated_by` NULL dan event ber-`actor_user_id` NULL + `work_session_id`.
     *
     * SYARAT PEMANGGIL (docblock, bukan penjaga, pola G-235): dipanggil di dalam transaksi pemanggil yang SUDAH mengunci SEMUA aset
     * PO eksklusif (pernyataan pertama), PO, semua baris PO, baris kerja sasaran, dan `$lockedSession` PALING AKHIR lewat kunci
     * utama (serta memeriksa ulang sesi). Di sini PO dikunci ulang lewat KUNCI UTAMA (tanpa efek bila sudah dipegang) dan statusnya
     * dibaca dari baris terkunci itu: hanya Terbit yang boleh (selain itu `transition_not_allowed`, mis. PO yang sudah Dalam
     * Pengerjaan, Draft, atau Selesai). Klaim aset/baris TIDAK disentuh (antar status aktif). TenantContext WAJIB tenant PO (selain
     * itu `LogicException`). Tidak mengunci Mitra maupun status aset (tafsiran ADR-0013 butir 18: urutan = posisi, bukan kewajiban
     * mengunci semuanya).
     *
     * @throws PurchaseOrderException `transition_not_allowed` (bukan Terbit) atau `notInTransaction`
     * @throws LogicException konteks tenant bukan tenant PO, atau sesi bukan milik PO
     */
    public function markInProgressByWorkSession(PurchaseOrder $lockedOrder, WorkSession $lockedSession): PurchaseOrder
    {
        if (DB::transactionLevel() < 1) {
            throw PurchaseOrderException::notInTransaction();
        }

        $orderId = (string) $lockedOrder->getKey();

        if (app(TenantContext::class)->idOrNull() !== $lockedOrder->tenant_id || $lockedSession->purchase_order_id !== $orderId) {
            throw new LogicException('Transisi oleh Sesi Kerja vendor hanya dalam konteks tenant PO dan oleh sesi milik PO itu.');
        }

        if ($lockedSession->closed_at !== null) {
            throw new LogicException('Transisi oleh Sesi Kerja vendor tidak boleh atas nama sesi yang sudah tertutup.');
        }

        /** @var PurchaseOrder $order */
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);
        $from = $order->status;

        if ($from !== PurchaseOrderStatus::Terbit) {
            throw PurchaseOrderException::transitionNotAllowed($orderId, $from->value, PurchaseOrderStatus::DalamPengerjaan->value);
        }

        $this->persistTransition($order, $from, PurchaseOrderStatus::DalamPengerjaan, null, null, (string) $lockedSession->getKey(), null);

        return $order;
    }
}
