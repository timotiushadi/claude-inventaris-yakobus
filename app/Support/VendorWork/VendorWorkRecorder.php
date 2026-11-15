<?php

namespace App\Support\VendorWork;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Enums\WorkSessionState;
use App\Exceptions\VendorWorkException;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\Assets\ProposableStatuses;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

/**
 * SATU-SATUNYA penulis `vendor_work_items` dan `vendor_work_photos` (ADR-0013 butir 14-19, FR-14, G-325, checkpoint 6.8a).
 * Pintu publik: MULAI ({@see self::start()}), FOTO ({@see self::addPhoto()}), SELESAI ({@see self::finish()}). Vendor tidak punya akun: pelakunya Sesi
 * Kerja ({@see WorkSession}), diidentifikasi oleh id sesi dan sidik token yang dibawa cookie portal.
 *
 * URUTAN KUNCI MULAI (G-325, tafsiran ADR-0013 butir 18 = POSISI kunci, bukan kewajiban mengunci semuanya; tulisan vendor TIDAK
 * mengunci Mitra maupun status aset):
 *  1. [DI LUAR transaksi, tanpa kunci] id sesi -> id PO; id baris PO, id aset PO; aset sasaran dicari HANYA di antara baris PO
 *     sesi itu (aset PO lain, tenant lain, dan nomor fiktif = `not_in_po` identik); id baris kerja sasaran;
 *  2. SEMUA aset PO EKSKLUSIF, terurut `id` huruf kecil `SORT_STRING`, PERNYATAAN PERTAMA transaksi (DA-6.8-10);
 *  3. PO EKSKLUSIF lewat KUNCI UTAMA;
 *  4. SEMUA baris PO EKSKLUSIF lewat kunci utama terurut; himpunan aset harus sama dengan yang dibaca di luar (kalau tidak
 *     `po_changed`);
 *  5. baris kerja sasaran EKSKLUSIF lewat kunci utama (bila ada);
 *  6. Sesi Kerja EKSKLUSIF lewat KUNCI UTAMA PALING AKHIR, lalu diperiksa ulang: milik PO ini, belum tertutup, belum habis
 *     ({@see WorkSessionTiming}), `hash_equals` sidik token dengan yang dibawa cookie (celah M4: Terbitkan Ulang hanya mengunci
 *     sesi dan bisa terjadi di antara middleware dan kunci ini), dan status PO terkunci masih mengizinkan sesi
 *     ({@see WorkSessionManager::statusAllowsSessions()}). Gagal = `session_ended`, rollback tanpa menulis. Penolakan keadaan baris
 *     kerja (`already_started`/`already_finished`) dilempar SESUDAH pemeriksaan sesi, sehingga sesi yang sudah berakhir tidak
 *     pernah membocorkan keadaan baris kerja;
 *  7. tulis: [PO Terbit] {@see PurchaseOrderLifecycle::markInProgressByWorkSession()} -> {@see WorkSessionManager::recordFirstWork()}
 *     (idempoten: nilai pertama dipertahankan) -> INSERT baris kerja.
 * UNIQUE `vwi_item_unique` (lapis terakhir balapan Mulai-ganda) ditangkap DI LUAR transaksi sebagai `already_started`; pelanggaran
 * UNIQUE lain tetap dilempar. DILARANG `where('purchase_order_id'|'open_purchase_order_id')->lockForUpdate()` (kunci rentang/gap,
 * M14c/M63) dan mengunci sesi sebelum aset (dijaga `WorkSessionLockPatternGuardTest`).
 *
 * URUTAN KUNCI FOTO dan SELESAI (jalur yang sama, hanya aset SASARAN): [luar transaksi] id sesi -> PO, aset sasaran dicari di antara baris PO sesi
 * (`not_in_po` identik), baris kerja dicari TANPA kunci; foto dire-encode dan DISIMPAN sebelum transaksi -> aset sasaran EKSKLUSIF
 * (pernyataan pertama) -> PO -> baris PO sasaran -> baris kerja (kunci utama) -> sesi PALING AKHIR lalu periksa ulang yang SAMA dengan Mulai
 * (kepemilikan, tertutup, habis, `hash_equals`, status PO) -> baru keadaan baris kerja (`not_started`, `already_finished`). Kuota foto dan
 * syarat Selesai dibaca dengan bacaan biasa SESUDAH kunci baris kerja (penulis lain yang menyentuh baris kerja ini tertahan di kunci itu).
 * Berkas foto DIBUANG di dalam pintu bila transaksi menolak atau gagal (pola `PurchaseOrderLifecycle::issueWithUpload()`), jadi
 * `ConcurrencyFailure::attempt()` di pemanggil tidak meninggalkan berkas yatim. Selesai TIDAK mengisi `first_work_at` (DA-13-3).
 *
 * USUL STATUS ({@see self::propose()}, checkpoint 6.9a, DA-6.9-1): pintu keempat; satu-satunya pembuat `vendor_status_proposals`
 * (pemutusnya `VendorProposalDecider`, dijaga `VendorProposalSingleWriterGuardTest`). Urutan kunci SAMA dengan foto dan Selesai
 * ({@see self::lockTarget()}: aset -> PO -> baris PO -> baris kerja -> sesi PALING AKHIR, sesi diperiksa ulang); sesudah itu hanya
 * bacaan biasa (usulan menunggu lewat slot, jumlah usulan baris kerja) dan satu INSERT. Tidak mengunci Mitra dan TIDAK mengunci
 * baris status secara eksplisit, tetapi INSERT usulan memasang kunci BERSAMA pada baris induk lewat kunci asing (`master_statuses`,
 * `tenants`, `users`, dst.); aturan "tabel anak ber-FK" tidak dilanggar karena aset sudah terkunci lebih dulu. Status aset TIDAK
 * berubah. UNIQUE `vsp_pending_asset_unique` (lapis terakhir balapan dua usul) ditangkap DI LUAR transaksi sebagai `proposal_pending`.
 *
 * SYARAT PEMANGGIL: pintu publik dipanggil sebagai transaksi TERLUAR (hanya dari controller portal; syarat docblock, bukan
 * penjaga kode, pola G-235) dan jangan dari transaksi luar yang sudah membaca (snapshot REPEATABLE READ). TenantContext WAJIB
 * tenant sesi. Kegagalan konkurensi (1213/1205) diserahkan ke pemanggil lewat `ConcurrencyFailure`. Token dan sidiknya tidak
 * pernah masuk log atau pesan pengecualian.
 */
class VendorWorkRecorder
{
    public function __construct(
        protected PurchaseOrderLifecycle $lifecycle,
        protected WorkSessionManager $sessions,
        protected VendorPhotoFiles $photos,
    ) {}

    /**
     * Mulai pekerjaan atas satu aset PO oleh Sesi Kerja ini (SCR-H04). Mulai pertama pada PO Terbit memicu transisi sistem Terbit
     * -> Dalam Pengerjaan; `first_work_at` sesi diisi sekali. Jam = `$now` (waktu server, dibekukan pemanggil sekali per permintaan).
     *
     * @param  string  $presentedHash  sidik SHA-256 token yang dibawa cookie portal (BUKAN teks token)
     * @param  string  $assetNumber  nomor aset kanonik (normalisasi kode pindai dikerjakan lapisan portal, 6.8b)
     *
     * @throws VendorWorkException `not_in_po`, `session_ended`, `already_started`, `already_finished`, `po_changed`
     */
    public function start(string $sessionId, #[SensitiveParameter] string $presentedHash, string $assetNumber, CarbonInterface $now): VendorWorkItem
    {
        // Langkah 1: tanpa kunci, di luar transaksi (hanya untuk tahu apa yang dikunci). Sesi tenant lain / tidak ada = ModelNotFound.
        $orderId = $this->orderIdOfSession($sessionId);
        $rows = PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->get(['id', 'asset_id']);
        $assetIds = PurchaseOrderRules::sortedAssetIds($rows->pluck('asset_id')->all());
        $itemIds = PurchaseOrderRules::sortedAssetIds($rows->pluck('id')->all());
        $targetAssetId = Asset::query()->whereIn('id', $assetIds)->where('asset_number', trim($assetNumber))->value('id');

        if (! is_string($targetAssetId)) {
            throw VendorWorkException::notInPurchaseOrder($orderId, $sessionId);
        }

        $targetItemId = (string) $rows->firstWhere('asset_id', $targetAssetId)?->id;
        $workItemId = $this->findWorkItemId($targetItemId);

        try {
            return DB::transaction(
                fn (): VendorWorkItem => $this->startLocked($sessionId, $presentedHash, $orderId, $assetIds, $itemIds, $targetItemId, $targetAssetId, $workItemId, $now),
                1,
            );
        } catch (UniqueConstraintViolationException $e) {
            // Lapis terakhir (G-202): UNIQUE `vwi_item_unique`. Ditangkap DI LUAR transaksi; pelanggaran UNIQUE lain dilempar.
            if (self::isItemUniqueViolation($e)) {
                throw VendorWorkException::alreadyStarted($orderId, $sessionId);
            }

            throw $e;
        }
    }

    /**
     * Unggah satu foto (sebelum atau sesudah) untuk aset yang sedang dikerjakan. Foto di-encode ulang menjadi JPEG tanpa metadata,
     * disimpan di disk privat sebelum transaksi, dan dibuang bila transaksi menolak. Kuota `inventory.vendor_photo.max_per_kind`
     * per jenis per baris kerja, tanpa hapus atau ganti (Q-6.8-2). `not_started` DINI dilempar sebelum sesi diperiksa (mencegah berkas
     * disimpan sia-sia); middleware Portal 6.8b memeriksa sesi lebih dulu, jadi pemanggil sah tidak pernah melihat urutan ini.
     *
     * @throws VendorWorkException `not_in_po`, `not_started`, `photo_type`, `photo_heic`, `photo_pixels`, `session_ended`, `already_finished`, `photo_limit`, `po_changed`
     */
    public function addPhoto(string $sessionId, #[SensitiveParameter] string $presentedHash, string $assetNumber, VendorWorkPhotoKind $kind, UploadedFile $file, CarbonInterface $now): VendorWorkPhoto
    {
        $plan = $this->plan($sessionId, $assetNumber);

        if ($plan['workItemId'] === null) {
            throw VendorWorkException::notStarted($plan['orderId'], $sessionId);
        }

        $temp = $this->photos->reencode($file);
        $path = null;

        try {
            $stored = $this->photos->store($temp, $plan['tenantId'], $plan['orderId'], $plan['workItemId'], $kind);
            $path = $stored['path'];

            return DB::transaction(function () use ($sessionId, $presentedHash, $plan, $kind, $stored, $now): VendorWorkPhoto {
                [, $item, $session] = $this->lockTarget($sessionId, $presentedHash, $plan, $now);
                // Kuota dibaca SESUDAH baris kerja terkunci: tiga unggahan serentak antre di kunci itu (M121). Aturan penolakan SATU
                // sumber ({@see self::uploadBlockingReason()}), dipakai juga oleh petunjuk layar H04.
                $reason = self::uploadBlockingReason($item, $this->photoCount($item, $kind));

                if ($reason !== null) {
                    throw self::rejection($reason, $plan['orderId'], $sessionId);
                }

                /** @var VendorWorkItem $item */
                $photo = new VendorWorkPhoto([
                    'vendor_work_item_id' => $item->id,
                    'work_session_id' => $session->id,
                    'kind' => $kind,
                    'path' => $stored['path'],
                    'byte_size' => $stored['byte_size'],
                ]);
                $photo->save();

                return $photo;
            }, 1);
        } catch (Throwable $e) {
            $this->photos->delete($path);

            throw $e;
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Selesaikan pekerjaan atas satu aset (isi-sekali): syarat minimal foto sebelum DAN sesudah (Q-6.8-2), URGENT ("tidak dapat
     * diperbaiki") wajib bercatatan, catatan hanya untuk URGENT (Q-6.8-6). Jam = `$now`. Tidak mengubah status PO (6.11).
     *
     * @param  array{work_note?: string|null, is_unrepairable?: bool, urgent_note?: string|null}  $data
     *
     * @throws VendorWorkException `invalid` (errors per isian), `not_in_po`, `not_started`, `session_ended`, `already_finished`, `photos_incomplete`, `po_changed`
     */
    public function finish(string $sessionId, #[SensitiveParameter] string $presentedHash, string $assetNumber, array $data, CarbonInterface $now): VendorWorkItem
    {
        $values = $this->normalizeFinish($data);
        $plan = $this->plan($sessionId, $assetNumber);

        return DB::transaction(function () use ($sessionId, $presentedHash, $plan, $values, $now): VendorWorkItem {
            [, $item, $session] = $this->lockTarget($sessionId, $presentedHash, $plan, $now);
            // Syarat foto dibaca SESUDAH baris kerja terkunci (bacaan biasa; foto baru hanya masuk lewat kunci yang sama). Aturan
            // penolakan SATU sumber ({@see self::finishBlockingReason()}).
            $reason = self::finishBlockingReason($item, $this->photoCount($item, VendorWorkPhotoKind::Before), $this->photoCount($item, VendorWorkPhotoKind::After));

            if ($reason !== null) {
                throw self::rejection($reason, $plan['orderId'], $sessionId);
            }

            /** @var VendorWorkItem $item */
            VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($item, $session, $values, $now): void {
                $item->forceFill([
                    'finished_at' => CarbonImmutable::instance($now)->utc(),
                    'finished_work_session_id' => $session->id,
                    'work_note' => $values['work_note'],
                    'is_unrepairable' => $values['is_unrepairable'],
                    'urgent_note' => $values['urgent_note'],
                ])->save();
            });

            return $item;
        }, 1);
    }

    /**
     * Usulkan perubahan status atas satu aset induk (SCR-H05, BR-43, ADR-0013 butir 17): status aset TIDAK berubah, petugas
     * Inventaris memutuskan. Hanya bila baris kerja aset ini sedang berjalan (sesi mana pun) atau selesai di sesi ini (Q3); satu
     * usulan menunggu per aset dan paling banyak `inventory.vendor_proposal.max_per_item` usulan per baris kerja (Q4). Jam = `$now`.
     *
     * Kelayakan status tujuan ({@see ProposableStatuses}) diperiksa DI LUAR transaksi saja (bacaan biasa): status yang berubah
     * sesudahnya (dinonaktifkan/dibuang Admin) ditolak pemutus saat Setujui (`status_unavailable`, DA-6.9-8), bukan di sini. Isian
     * (`invalid`) dilempar SEBELUM sesi diperiksa (pola `addPhoto()`/`finish()`); middleware portal memeriksa sesi lebih dulu, jadi
     * pemanggil sah tidak melihat urutan ini (sesi berakhir + isian salah = `session_ended`, dibuktikan test HTTP 6.9b).
     *
     * @param  array<string, mixed>  $data  hanya `status_id` (uuid, wajib) dan `note` (opsional)
     *
     * @throws VendorWorkException `invalid` (`status_id`, `note`), `not_in_po`, `session_ended`, `not_started`, `not_worked_in_session`, `proposal_pending`, `proposal_limit`, `status_changed`, `po_changed`
     */
    public function propose(string $sessionId, #[SensitiveParameter] string $presentedHash, string $assetNumber, array $data, CarbonInterface $now): VendorStatusProposal
    {
        // Langkah 1 (di luar transaksi, tanpa kunci): isian murni -> aset di antara baris PO sesi -> status tujuan (bacaan biasa).
        $values = $this->normalizeProposal($data);
        $plan = $this->plan($sessionId, $assetNumber);

        if (! ProposableStatuses::isProposable(MasterStatus::query()->find($values['status_id']))) {
            throw VendorWorkException::invalid(['status_id' => ['invalid']]);
        }

        try {
            return DB::transaction(fn (): VendorStatusProposal => $this->proposeLocked($sessionId, $presentedHash, $plan, $values, $now), 1);
        } catch (UniqueConstraintViolationException $e) {
            // Lapis terakhir (Q4): UNIQUE `vsp_pending_asset_unique`. Ditangkap DI LUAR transaksi; pelanggaran UNIQUE lain dilempar.
            if (self::isPendingUniqueViolation($e)) {
                throw VendorWorkException::proposalPending($plan['orderId'], $sessionId);
            }

            throw $e;
        }
    }

    /**
     * Apakah pelanggaran UNIQUE ini milik `vsp_pending_asset_unique` (satu usulan menunggu per aset)? Dikenali dari PESAN ASLI MySQL
     * ("... for key 'vendor_status_proposals.vsp_pending_asset_unique'") dan SQLite ("UNIQUE constraint failed:
     * vendor_status_proposals.pending_asset_id").
     */
    public static function isPendingUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        return str_contains($e->getMessage(), 'vsp_pending_asset_unique') || str_contains($e->getMessage(), 'vendor_status_proposals.pending_asset_id');
    }

    /**
     * Alasan usulan status ditolak (FUNGSI MURNI, tanpa query; satu sumber dengan penulis dan petunjuk layar H04): baris kerja belum ada
     * = `not_started`; sudah selesai di sesi LAIN = `not_worked_in_session` (berjalan di sesi mana pun, atau selesai di sesi ini,
     * boleh); sudah ada usulan menunggu = `proposal_pending`; jumlah usulan baris kerja mencapai batas = `proposal_limit`.
     *
     * @param  int  $countForItem  jumlah usulan (apa pun keputusannya) pada baris kerja ini
     */
    public static function proposeBlockingReason(?VendorWorkItem $item, string $sessionId, bool $hasPending, int $countForItem): ?string
    {
        if ($item === null) {
            return VendorWorkException::REASON_NOT_STARTED;
        }

        if ($item->finished_at !== null && $item->finished_work_session_id !== $sessionId) {
            return VendorWorkException::REASON_NOT_WORKED_IN_SESSION;
        }

        if ($hasPending) {
            return VendorWorkException::REASON_PROPOSAL_PENDING;
        }

        return $countForItem >= (int) config('inventory.vendor_proposal.max_per_item') ? VendorWorkException::REASON_PROPOSAL_LIMIT : null;
    }

    /**
     * Apakah ada usulan menunggu untuk aset ini? Bacaan biasa lewat slot UNIQUE (tanpa kunci rentang), HANYA dipanggil sesudah aset
     * terkunci. `protected` supaya test dapat melewatinya dan membuktikan UNIQUE sebagai lapis terakhir dengan penulis sungguhan.
     */
    protected function hasPendingProposal(string $assetId): bool
    {
        return VendorStatusProposal::query()->where('pending_asset_id', $assetId)->exists();
    }

    /**
     * Menulis usulan baru. `protected` supaya test dapat menyisipkan kegagalan sesudah semua kunci.
     */
    protected function persistNewProposal(VendorStatusProposal $proposal): void
    {
        $proposal->save();
    }

    /**
     * Isi transaksi usul: kunci (aset pernyataan pertama), bacaan biasa sesudahnya, aturan murni, INSERT.
     *
     * @param  array{orderId: string, tenantId: string, assetId: string, itemId: string, workItemId: string|null}  $plan
     * @param  array{status_id: string, note: string|null}  $values
     */
    private function proposeLocked(string $sessionId, #[SensitiveParameter] string $presentedHash, array $plan, array $values, CarbonInterface $now): VendorStatusProposal
    {
        // Status sekarang dari baris aset TERKUNCI yang dikembalikan lockTarget() (tanpa kunci ulang).
        [, $item, $session, $asset] = $this->lockTarget($sessionId, $presentedHash, $plan, $now);

        // Bacaan biasa SESUDAH semua kunci: penulis lain untuk aset ini tertahan di kunci aset.
        $hasPending = $item !== null && $this->hasPendingProposal($plan['assetId']);
        $count = $item === null ? 0 : VendorStatusProposal::query()->where('vendor_work_item_id', $item->id)->count();
        $reason = self::proposeBlockingReason($item, $sessionId, $hasPending, $count);

        if ($reason !== null) {
            throw match ($reason) {
                VendorWorkException::REASON_NOT_STARTED => VendorWorkException::notStarted($plan['orderId'], $sessionId),
                VendorWorkException::REASON_NOT_WORKED_IN_SESSION => VendorWorkException::notWorkedInSession($plan['orderId'], $sessionId),
                VendorWorkException::REASON_PROPOSAL_PENDING => VendorWorkException::proposalPending($plan['orderId'], $sessionId),
                default => VendorWorkException::proposalLimit($plan['orderId'], $sessionId),
            };
        }

        if ($asset->master_status_id === $values['status_id']) {
            throw VendorWorkException::statusChanged($plan['orderId'], $sessionId);
        }

        /** @var VendorWorkItem $item */
        $proposal = new VendorStatusProposal([
            'purchase_order_id' => $plan['orderId'],
            'purchase_order_item_id' => $plan['itemId'],
            'vendor_work_item_id' => $item->id,
            'asset_id' => $plan['assetId'],
            'work_session_id' => $session->id,
            'from_status_id' => $asset->master_status_id,
            'proposed_status_id' => $values['status_id'],
            'vendor_note' => $values['note'],
        ]);
        $this->persistNewProposal($proposal);

        return $proposal;
    }

    /**
     * Isian usul: pemeriksaan murni (tanpa query), SEBELUM transaksi. `status_id` wajib (uuid); `note` opsional, di-trim, kosong = NULL,
     * disimpan apa adanya (tanpa escape; layar yang meloloskannya).
     *
     * @param  array<string, mixed>  $data
     * @return array{status_id: string, note: string|null}
     *
     * @throws VendorWorkException `invalid`
     */
    private function normalizeProposal(array $data): array
    {
        $max = (int) config('inventory.vendor_proposal.note_max');
        $errors = [];
        $statusId = $data['status_id'] ?? null;

        if ($statusId === null) {
            $errors['status_id'][] = 'required';
        } elseif (! is_string($statusId)) {
            $errors['status_id'][] = 'invalid_type';
        } elseif (! Str::isUuid($statusId)) {
            $errors['status_id'][] = 'invalid';
        }

        if (isset($data['note']) && ! is_string($data['note'])) {
            $errors['note'][] = 'invalid_type';
        }

        $note = $this->trimmedOrNull($data['note'] ?? null);

        if ($note !== null && mb_strlen($note) > $max) {
            $errors['note'][] = 'too_long';
        }

        if ($errors !== []) {
            throw VendorWorkException::invalid($errors);
        }

        return ['status_id' => strtolower((string) $statusId), 'note' => $note];
    }

    /**
     * Apakah pelanggaran UNIQUE ini milik `vwi_item_unique` (satu baris kerja per baris PO)? Dikenali dari PESAN ASLI MySQL
     * ("... for key 'vendor_work_items.vwi_item_unique'") dan SQLite ("UNIQUE constraint failed:
     * vendor_work_items.purchase_order_item_id").
     */
    public static function isItemUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        return str_contains($e->getMessage(), 'vwi_item_unique') || str_contains($e->getMessage(), 'vendor_work_items.purchase_order_item_id');
    }

    /**
     * Id PO milik sesi, dibaca TANPA kunci di luar transaksi (sesi tenant lain / tidak ada = ModelNotFound). `protected` supaya test
     * dapat membuat id PO tidak sama dengan PO sesi dan membuktikan pemeriksaan kepemilikan sesudah sesi terkunci (perbandingan murah
     * tanpa query; pola yang sama dipakai addPhoto/finish).
     */
    protected function orderIdOfSession(string $sessionId): string
    {
        return (string) WorkSession::query()->findOrFail($sessionId)->purchase_order_id;
    }

    /**
     * Id baris kerja untuk baris PO ini, dibaca TANPA kunci (pencarian ber-kunci lewat UNIQUE memasang kunci rentang, M14c/M63);
     * pemanggil mengunci barisnya lewat KUNCI UTAMA. `protected` supaya test dapat melewati pencarian ini dan membuktikan UNIQUE
     * sebagai lapis terakhir dengan penulis sungguhan (A5).
     */
    protected function findWorkItemId(string $purchaseOrderItemId): ?string
    {
        $id = VendorWorkItem::query()->where('purchase_order_item_id', $purchaseOrderItemId)->value('id');

        return is_string($id) ? $id : null;
    }

    /**
     * Menulis baris kerja baru. `protected` supaya test dapat menyisipkan kegagalan sesudah semua kunci (A5).
     */
    protected function persistNewItem(VendorWorkItem $item): void
    {
        $item->save();
    }

    /**
     * Isi transaksi Mulai: langkah 2-7. WAJIB di dalam transaksi dan aset-aset menjadi pernyataan pertamanya.
     *
     * @param  list<string>  $assetIds  id aset baris PO yang dibaca tanpa kunci di luar transaksi (terurut baku)
     * @param  list<string>  $itemIds  id baris PO yang dibaca tanpa kunci di luar transaksi (terurut baku)
     */
    private function startLocked(string $sessionId, #[SensitiveParameter] string $presentedHash, string $orderId, array $assetIds, array $itemIds, string $targetItemId, string $targetAssetId, ?string $workItemId, CarbonInterface $now): VendorWorkItem
    {
        if (DB::transactionLevel() < 1) {
            throw VendorWorkException::notInTransaction(__METHOD__);
        }

        // Langkah 2: SEMUA aset PO EKSKLUSIF terurut, pernyataan pertama. Aset hilang = PO berubah di bawah pemanggil.
        foreach ($assetIds as $assetId) {
            if (Asset::query()->lockForUpdate()->find($assetId) === null) {
                throw VendorWorkException::purchaseOrderChanged($orderId, $sessionId);
            }
        }

        // Langkah 3: PO EKSKLUSIF lewat kunci utama.
        /** @var PurchaseOrder $order */
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

        // Langkah 4: semua baris PO EKSKLUSIF lewat kunci utama terurut (bukan kunci rentang, bukan bacaan biasa).
        $locked = [];

        foreach ($itemIds as $itemId) {
            $row = PurchaseOrderItem::query()->lockForUpdate()->find($itemId);

            if ($row === null || $row->purchase_order_id !== $orderId) {
                throw VendorWorkException::purchaseOrderChanged($orderId, $sessionId);
            }

            $locked[] = $row;
        }

        if (PurchaseOrderRules::sortedAssetIds(array_map(fn (PurchaseOrderItem $row): string => $row->asset_id, $locked)) !== $assetIds) {
            throw VendorWorkException::purchaseOrderChanged($orderId, $sessionId);
        }

        // Langkah 5: baris kerja sasaran EKSKLUSIF lewat kunci utama (bila ada). Keadaannya baru dilempar SESUDAH sesi diperiksa.
        // Bacaan biasa ulang SESUDAH kunci baris PO: baris kerja yang baru lahir di antara bacaan awal dan kunci dilaporkan
        // sebagai already_started/already_finished (bukan galat UNIQUE); UNIQUE tetap lapis terakhir.
        $workItemId ??= $this->findWorkItemId($targetItemId);
        $existing = $workItemId === null ? null : VendorWorkItem::query()->lockForUpdate()->find($workItemId);

        // Langkah 6: sesi PALING AKHIR lewat kunci utama, lalu periksa ulang (sesi, token, status PO).
        $session = WorkSession::query()->lockForUpdate()->find($sessionId);

        if ($session === null
            || $session->purchase_order_id !== $orderId
            || $session->closed_at !== null
            || WorkSessionTiming::evaluate($session, $now)->state === WorkSessionState::Expired
            || ! hash_equals($session->token_hash, $presentedHash)
            || ! WorkSessionManager::statusAllowsSessions($order->status)) {
            throw VendorWorkException::sessionEnded($orderId, $sessionId);
        }

        $reason = self::startBlockingReason($existing);

        if ($reason !== null) {
            throw self::rejection($reason, $orderId, $sessionId);
        }

        // Langkah 7: tulis. Mulai pertama pada PO Terbit = transisi sistem; first_work_at sesi diisi sekali (idempoten).
        if ($order->status === PurchaseOrderStatus::Terbit) {
            $this->lifecycle->markInProgressByWorkSession($order, $session);
        }

        $this->sessions->recordFirstWork($session, $now);

        $item = new VendorWorkItem([
            'purchase_order_id' => $orderId,
            'purchase_order_item_id' => $targetItemId,
            'asset_id' => $targetAssetId,
            'started_at' => CarbonImmutable::instance($now)->utc(),
            'started_work_session_id' => $sessionId,
        ]);
        $this->persistNewItem($item);

        return $item;
    }

    /**
     * Langkah 1 untuk foto dan Selesai: bacaan TANPA kunci di luar transaksi. Aset sasaran dicari HANYA di antara baris PO sesi.
     *
     * @return array{orderId: string, tenantId: string, assetId: string, itemId: string, workItemId: string|null}
     *
     * @throws VendorWorkException `not_in_po`
     */
    private function plan(string $sessionId, string $assetNumber): array
    {
        $orderId = $this->orderIdOfSession($sessionId);
        $rows = PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->get(['id', 'asset_id']);
        $assetId = Asset::query()->whereIn('id', $rows->pluck('asset_id')->all())->where('asset_number', trim($assetNumber))->value('id');

        if (! is_string($assetId)) {
            throw VendorWorkException::notInPurchaseOrder($orderId, $sessionId);
        }

        $itemId = (string) $rows->firstWhere('asset_id', $assetId)?->id;
        $tenantId = (string) WorkSession::query()->whereKey($sessionId)->value('tenant_id');

        return ['orderId' => $orderId, 'tenantId' => $tenantId, 'assetId' => $assetId, 'itemId' => $itemId, 'workItemId' => $this->findWorkItemId($itemId)];
    }

    /**
     * Kunci foto/Selesai: aset sasaran -> PO -> baris PO sasaran -> baris kerja (kunci utama) -> sesi PALING AKHIR, lalu periksa ulang
     * sesi (kepemilikan, tertutup, habis, token, status PO). WAJIB di dalam transaksi; aset adalah pernyataan pertamanya.
     *
     * @param  array{orderId: string, tenantId: string, assetId: string, itemId: string, workItemId: string|null}  $plan
     * @return array{0: PurchaseOrder, 1: VendorWorkItem|null, 2: WorkSession, 3: Asset} indeks 3 = baris aset TERKUNCI (dipakai usul untuk status sekarang tanpa kunci ulang)
     */
    private function lockTarget(string $sessionId, #[SensitiveParameter] string $presentedHash, array $plan, CarbonInterface $now): array
    {
        if (DB::transactionLevel() < 1) {
            throw VendorWorkException::notInTransaction(__METHOD__);
        }

        $orderId = $plan['orderId'];

        $asset = Asset::query()->lockForUpdate()->find($plan['assetId']);

        if ($asset === null) {
            throw VendorWorkException::purchaseOrderChanged($orderId, $sessionId);
        }

        /** @var PurchaseOrder $order */
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);
        $row = PurchaseOrderItem::query()->lockForUpdate()->find($plan['itemId']);

        if ($row === null || $row->purchase_order_id !== $orderId || $row->asset_id !== $plan['assetId']) {
            throw VendorWorkException::purchaseOrderChanged($orderId, $sessionId);
        }

        // Bacaan biasa ulang SESUDAH kunci baris PO bila belum ada baris kerja saat dibaca di luar; lalu kunci lewat kunci utama.
        $workItemId = $plan['workItemId'] ?? $this->findWorkItemId($plan['itemId']);
        $item = $workItemId === null ? null : VendorWorkItem::query()->lockForUpdate()->find($workItemId);

        $session = WorkSession::query()->lockForUpdate()->find($sessionId);

        if ($session === null
            || $session->purchase_order_id !== $orderId
            || $session->closed_at !== null
            || WorkSessionTiming::evaluate($session, $now)->state === WorkSessionState::Expired
            || ! hash_equals($session->token_hash, $presentedHash)
            || ! WorkSessionManager::statusAllowsSessions($order->status)) {
            throw VendorWorkException::sessionEnded($orderId, $sessionId);
        }

        return [$order, $item, $session, $asset];
    }

    /**
     * Alasan Mulai ditolak menurut keadaan baris kerja (FUNGSI MURNI, tanpa query; satu sumber dengan penulis dan petunjuk layar
     * H04, M5): baris ada dan selesai = `already_finished`, ada dan berjalan = `already_started`, tidak ada = null (boleh mulai).
     */
    public static function startBlockingReason(?VendorWorkItem $item): ?string
    {
        if ($item === null) {
            return null;
        }

        return $item->finished_at !== null ? VendorWorkException::REASON_ALREADY_FINISHED : VendorWorkException::REASON_ALREADY_STARTED;
    }

    /**
     * Alasan unggah foto ditolak (FUNGSI MURNI): belum dimulai, sudah selesai, atau kuota jenis ini penuh. `$countOfKind` = jumlah foto
     * jenis itu pada baris kerja (0 bila baris tidak berjalan).
     */
    public static function uploadBlockingReason(?VendorWorkItem $item, int $countOfKind): ?string
    {
        $state = self::runningRejection($item);

        if ($state !== null) {
            return $state;
        }

        return $countOfKind >= (int) config('inventory.vendor_photo.max_per_kind') ? VendorWorkException::REASON_PHOTO_LIMIT : null;
    }

    /**
     * Alasan Selesai ditolak (FUNGSI MURNI): belum dimulai, sudah selesai, atau foto sebelum/sesudah belum mencapai minimal.
     */
    public static function finishBlockingReason(?VendorWorkItem $item, int $before, int $after): ?string
    {
        $state = self::runningRejection($item);

        if ($state !== null) {
            return $state;
        }

        $min = (int) config('inventory.vendor_photo.min_per_kind_to_finish');

        return $before < $min || $after < $min ? VendorWorkException::REASON_PHOTOS_INCOMPLETE : null;
    }

    private static function runningRejection(?VendorWorkItem $item): ?string
    {
        if ($item === null) {
            return VendorWorkException::REASON_NOT_STARTED;
        }

        return $item->finished_at !== null ? VendorWorkException::REASON_ALREADY_FINISHED : null;
    }

    /**
     * Pengecualian untuk alasan penolakan keadaan baris (urutan lempar penulis tidak berubah: sesi dulu, baru keadaan baris).
     */
    private static function rejection(string $reason, string $orderId, string $sessionId): VendorWorkException
    {
        return match ($reason) {
            VendorWorkException::REASON_ALREADY_STARTED => VendorWorkException::alreadyStarted($orderId, $sessionId),
            VendorWorkException::REASON_ALREADY_FINISHED => VendorWorkException::alreadyFinished($orderId, $sessionId),
            VendorWorkException::REASON_NOT_STARTED => VendorWorkException::notStarted($orderId, $sessionId),
            VendorWorkException::REASON_PHOTO_LIMIT => VendorWorkException::photoLimit($orderId, $sessionId),
            default => VendorWorkException::photosIncomplete($orderId, $sessionId),
        };
    }

    /**
     * Jumlah foto sejenis pada baris kerja; 0 TANPA query bila baris tidak ada atau sudah selesai (penolakan keadaan lebih dulu,
     * seperti sebelum M5).
     */
    private function photoCount(?VendorWorkItem $item, VendorWorkPhotoKind $kind): int
    {
        if ($item === null || $item->finished_at !== null) {
            return 0;
        }

        return VendorWorkPhoto::query()->where('vendor_work_item_id', $item->id)->where('kind', $kind->value)->count();
    }

    /**
     * Isian Selesai: pemeriksaan murni (tanpa query), dilakukan SEBELUM transaksi. `urgent_note` hanya berlaku bila
     * `is_unrepairable`; selainnya dibuang menjadi NULL.
     *
     * @param  array<string, mixed>  $data
     * @return array{work_note: string|null, is_unrepairable: bool, urgent_note: string|null}
     *
     * @throws VendorWorkException `invalid`
     */
    private function normalizeFinish(array $data): array
    {
        $max = (int) config('inventory.vendor_work.note_max');
        $errors = [];

        // Tipe ketat: tidak ada cast longgar. Bukan bool asli / bukan string atau null = `invalid` per isian.
        foreach (['work_note', 'urgent_note'] as $field) {
            if (isset($data[$field]) && ! is_string($data[$field])) {
                $errors[$field][] = 'invalid_type';
            }
        }

        if (array_key_exists('is_unrepairable', $data) && ! is_bool($data['is_unrepairable'])) {
            $errors['is_unrepairable'][] = 'invalid_type';
        }

        if ($errors !== []) {
            throw VendorWorkException::invalid($errors);
        }

        $note = $this->trimmedOrNull($data['work_note'] ?? null);
        $unrepairable = $data['is_unrepairable'] ?? false;
        $urgent = $unrepairable ? $this->trimmedOrNull($data['urgent_note'] ?? null) : null;

        if ($note !== null && mb_strlen($note) > $max) {
            $errors['work_note'][] = 'too_long';
        }

        if ($unrepairable && $urgent === null) {
            $errors['urgent_note'][] = 'required';
        }

        if ($urgent !== null && mb_strlen($urgent) > $max) {
            $errors['urgent_note'][] = 'too_long';
        }

        if ($errors !== []) {
            throw VendorWorkException::invalid($errors);
        }

        return ['work_note' => $note, 'is_unrepairable' => $unrepairable, 'urgent_note' => $urgent];
    }

    private function trimmedOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
