<?php

namespace App\Support\Transfers;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantGrantException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\InterTenantTransfer;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Satu-satunya pengatur proses Hibah Antar Tenant SISI ASAL (ADR-0012, BR-145, BR-154, BR-165,
 * G-76, G-171..G-173), checkpoint 5.6a: memegang kunci, larangan, dan urutan pemanggilan
 * {@see InterTenantTransferLedger} (satu-satunya penulis Buku/langkah/potret nilai) serta
 * {@see AssetStatusChanger} (satu-satunya penulis status aset). Sisi tujuan menyusul di 5.6b.
 *
 * Tiga proses, masing-masing SATU transaksi tanpa retry, aset asal dikunci PERTAMA dan semua
 * pembacaan sesudahnya dari baris terkunci (G-123; jangan dipanggil dari transaksi luar yang sudah
 * membaca sebelum kunci aset). Urutan kunci baku (rencana C2):
 *
 *  - {@see self::request()}: aset (X) -> status aset (S) -> penghitung (X) -> INSERT Buku -> langkah.
 *    Aset asal TIDAK disentuh. Baris penghitung disiapkan di luar transaksi (`prepare()`, G-67).
 *  - {@see self::closeAtOrigin()}: aset (X) -> status (S) -> Buku (X lewat kunci utama; status dibaca
 *    ULANG dari baris terkunci) -> larangan diulang -> potret nilai -> langkah -> UPDATE Buku ->
 *    status aset Dihibahkan lewat `AssetStatusChanger::markGrantedInterTenant()` -> [aset ulang (X), transaksi
 *    sama] -> jadwal pemeliharaan (X; id dicari tanpa kunci lalu dikunci lewat kunci utama) dinonaktifkan lewat
 *    `MaintenanceScheduleEditor::deactivateForGrant()` (6.2d, G-227). Pencarian id jadwal tanpa kunci
 *    aman karena pernyataan pertama transaksi adalah kunci aset dan tidak ada bacaan tanpa kunci sebelumnya
 *    (snapshot InnoDB dibentuk pada bacaan tanpa kunci pertama). Jangan menambah bacaan tanpa kunci sebelum
 *    kunci aset, dan jangan memanggil closeAtOrigin di dalam transaksi luar yang sudah membaca.
 *  - {@see self::cancel()}: aset (X) -> Buku (X). Hanya selama Diajukan.
 *
 * Larangan hanya di {@see self::blockingReason()} (satu sumber): dipakai request dan closeAtOrigin.
 * Status `mengunci_transaksi` TIDAK melarang hibah (BR-165); aset SEDANG DIPINJAM yang melarang
 * (G-76). Komponen Tipe B tidak memblokir; periode audit tidak diperiksa; PO aktif lewat kontrak
 * {@see AssetTransactionConditions}. Tenant tujuan nonaktif/terhapus ditolak saat DIAJUKAN
 * (keputusan pemilik, G-171 butir 9) dan juga saat BA FINAL (default arsitek G-174 butir 3, belum
 * dikonfirmasi pemilik: Dihibahkan tidak dapat dibatalkan, jadi tenant yang sudah nonaktif tidak
 * boleh dibawa ke sana). Sesudah Ditutup di Asal tidak ada penolakan di sisi asal: penerimaan
 * menunggu tenant tujuan aktif lagi.
 *
 * Status aset TIDAK dikenali lewat penanda: Dihapus, Dihibahkan, dan Nonaktif (Diganti) memiliki
 * ketiga penanda yang sama, jadi dikenali lewat kode tetap status bawaan ({@see MasterStatus::UNGRANTABLE_CODES}).
 */
class InterTenantGrantor
{
    public function __construct(
        protected TenantContext $context,
        protected InterTenantTransferLedger $ledger,
        protected AssetStatusChanger $statusChanger,
        protected AssetTransactionConditions $conditions,
        protected GrantDocumentFiles $files,
        protected MaintenanceScheduleEditor $scheduleEditor,
    ) {}

    /**
     * Ajukan hibah (SCR-F08): Buku jenis Hibah berstatus Diajukan dengan BA draft. Hibah ke tenant
     * tujuan nonaktif/terhapus/tidak ada, atau sama dengan tenant aktif, ditolak di sini.
     *
     * @throws InterTenantGrantException
     */
    public function request(Asset $asset, Tenant $target, User $by): InterTenantTransfer
    {
        // Baris penghitung nomor disiapkan DI LUAR transaksi, tanpa syarat (G-67, G-161).
        $this->ledger->prepare();

        return DB::transaction(function () use ($asset, $target, $by): InterTenantTransfer {
            /** @var Asset $locked */
            $locked = Asset::query()->lockForUpdate()->findOrFail($asset->getKey());

            $reason = $this->blockingReason($locked, $target, lockStatus: true);

            if ($reason !== null) {
                throw InterTenantGrantException::forBlockingReason($reason, $locked->id);
            }

            return $this->ledger->recordGrantRequested($locked, $target, $by);
        }, 1);
    }

    /**
     * Unggah BA final: langkah Ditutup di Asal. `$documentPath` adalah jalur yang sudah disimpan
     * {@see GrantDocumentFiles} SEBELUM transaksi; jalur HARUS berbentuk jalur catatan ini
     * (`grants/{from_tenant_id}/{transfer_id}-...`) dan berkasnya harus ada, jalur mentah lain ditolak.
     * Pembuangan berkas bila gagal ada pada pemanggil ({@see self::closeAtOriginWithUpload()} melakukannya).
     *
     * @throws InterTenantGrantException
     */
    public function closeAtOrigin(InterTenantTransfer $transfer, string $baNumber, string $documentPath, User $by): InterTenantTransfer
    {
        $baNumber = trim($baNumber);

        if ($transfer->type !== InterTenantTransferType::Hibah) {
            throw InterTenantGrantException::notAGrant($transfer->id);
        }

        $this->assertOriginTenant($transfer);

        if ($baNumber === '') {
            throw InterTenantGrantException::baNumberRequired($transfer->id);
        }

        if (! GrantDocumentFiles::belongsToTransfer($documentPath, $transfer->from_tenant_id, $transfer->id) || ! $this->files->exists($documentPath)) {
            throw InterTenantGrantException::documentRequired($transfer->id);
        }

        return DB::transaction(function () use ($transfer, $baNumber, $documentPath, $by): InterTenantTransfer {
            /** @var Asset $asset */
            $asset = Asset::query()->lockForUpdate()->findOrFail($transfer->from_asset_id);
            $status = $this->lockedStatus($asset);

            // Status Buku dibaca ULANG dari baris terkunci (kunci utama); instans pemanggil bisa basi.
            $locked = $this->lockTransfer($transfer->id);
            $this->assertStillAwaitingBa($locked);

            // Keadaan aset dan tenant tujuan bisa berubah selama Diajukan: larangan diulang (G-174 butir 3).
            $reason = $this->reasonFor($asset, $status, $locked->to_tenant_id, $locked->id);

            if ($reason !== null) {
                throw InterTenantGrantException::forBlockingReason($reason, $asset->id, $locked->id);
            }

            $this->ledger->recordGrantClosedAtOrigin($locked, $asset, $baNumber, $documentPath, $by);
            $this->statusChanger->markGrantedInterTenant(
                $asset,
                $locked->id,
                $by,
                __('ui.inter_tenant_grant.history_note', ['number' => $locked->transfer_number, 'ba' => $baNumber]),
            );
            // Jadwal Pemeliharaan aset asal dinonaktifkan di transaksi yang sama (G-227, 6.2d); penulisnya
            // tetap MaintenanceScheduleEditor, grantor hanya memanggil. Tanpa jadwal: tidak ada yang terjadi.
            $this->scheduleEditor->deactivateForGrant($asset, $by);

            return $locked;
        }, 1);
    }

    /**
     * Seperti {@see self::closeAtOrigin()} tetapi berkas diunggah di sini: disimpan SEBELUM transaksi
     * dan dibuang bila transaksi gagal atau kalah (pengecualian apa pun), sepola InvoiceFiles.
     *
     * @throws InterTenantGrantException
     */
    public function closeAtOriginWithUpload(InterTenantTransfer $transfer, string $baNumber, UploadedFile $file, User $by): InterTenantTransfer
    {
        $path = $this->files->store($file, $transfer->from_tenant_id, $transfer->id);

        try {
            return $this->closeAtOrigin($transfer, $baNumber, $path, $by);
        } catch (Throwable $e) {
            $this->files->delete($path);

            throw $e;
        }
    }

    /**
     * Batalkan hibah (hanya selama Diajukan). Alasan teks bebas, maksimal
     * {@see InterTenantGrantException::CANCEL_REASON_MAX} karakter.
     *
     * @throws InterTenantGrantException
     */
    public function cancel(InterTenantTransfer $transfer, string $reason, User $by): InterTenantTransfer
    {
        $reason = trim($reason);

        if ($transfer->type !== InterTenantTransferType::Hibah) {
            throw InterTenantGrantException::notAGrant($transfer->id);
        }

        $this->assertOriginTenant($transfer);

        if ($reason === '') {
            throw InterTenantGrantException::cancelReasonRequired($transfer->id);
        }

        if (mb_strlen($reason) > InterTenantGrantException::CANCEL_REASON_MAX) {
            throw InterTenantGrantException::cancelReasonTooLong($transfer->id);
        }

        return DB::transaction(function () use ($transfer, $reason, $by): InterTenantTransfer {
            Asset::query()->lockForUpdate()->findOrFail($transfer->from_asset_id);

            $locked = $this->lockTransfer($transfer->id);
            $this->assertStillAwaitingBa($locked);

            return $this->ledger->recordGrantCancelled($locked, $reason, $by);
        }, 1);
    }

    /**
     * Alasan larangan hibah yang berlaku untuk aset ini, atau null bila boleh. SATU sumber aturan:
     * dipakai {@see self::request()} dan {@see self::closeAtOrigin()} pada baris yang SUDAH
     * terkunci, dan dapat dipakai layar TANPA kunci sebagai petunjuk (hasilnya bisa basi).
     *
     * @param  Tenant|null  $target  tenant tujuan; null melewati pemeriksaan tujuan
     * @param  bool  $lockStatus  true hanya di jalur berkunci: baris status dibaca dengan kunci bersama
     * @param  string|null  $exceptTransferId  hibah yang sedang diproses, dikecualikan dari "hibah aktif lain"
     * @return string|null salah satu `InterTenantGrantException::BLOCKING_REASONS`
     */
    public function blockingReason(Asset $asset, ?Tenant $target = null, bool $lockStatus = false, ?string $exceptTransferId = null): ?string
    {
        $status = $lockStatus
            ? $this->lockedStatus($asset)
            : ($asset->relationLoaded('status') ? $asset->status : MasterStatus::withTrashed()->findOrFail($asset->master_status_id));

        return $this->reasonFor($asset, $status, $target?->id, $exceptTransferId);
    }

    protected function reasonFor(Asset $asset, MasterStatus $status, ?string $targetTenantId, ?string $exceptTransferId): ?string
    {
        if ($status->is_system && $status->code === MasterStatus::CODE_GRANTED) {
            return InterTenantGrantException::REASON_ALREADY_GRANTED;
        }

        if ($status->is_system && in_array($status->code, MasterStatus::UNGRANTABLE_CODES, true)) {
            return InterTenantGrantException::REASON_STATUS_NOT_GRANTABLE;
        }

        // Aset SEDANG DIPINJAM melarang (G-76); status mengunci_transaksi TIDAK (BR-165).
        if ($asset->is_on_loan || AssetLoan::query()->where('asset_id', $asset->id)->whereNull('actual_return_date')->exists()) {
            return InterTenantGrantException::REASON_ON_LOAN;
        }

        $otherOpenGrant = InterTenantTransfer::query()
            ->inGrantProcess()
            ->where('from_asset_id', $asset->id)
            ->when($exceptTransferId !== null, fn ($query) => $query->whereKeyNot($exceptTransferId))
            ->exists();

        if ($otherOpenGrant) {
            return InterTenantGrantException::REASON_GRANT_ALREADY_OPEN;
        }

        if ($this->conditions->isInActivePurchaseOrder($asset)) {
            return InterTenantGrantException::REASON_IN_ACTIVE_PURCHASE_ORDER;
        }

        if ($targetTenantId !== null) {
            if ($targetTenantId === $asset->tenant_id) {
                return InterTenantGrantException::REASON_SAME_TENANT;
            }

            // Aktif dan belum terhapus lunak (default SoftDeletes mengecualikan yang terhapus).
            if (! Tenant::query()->whereKey($targetTenantId)->where('is_active', true)->exists()) {
                return InterTenantGrantException::REASON_TARGET_TENANT_UNAVAILABLE;
            }
        }

        // Nilai tanpa tanggal perolehan utuh tidak dapat dibawa ke tujuan (mis. aset impor hanya tahun).
        if ($asset->acquired_day === null || $asset->acquired_month === null || $asset->acquired_year === null) {
            return InterTenantGrantException::REASON_ACQUISITION_DATE_INCOMPLETE;
        }

        return null;
    }

    /**
     * Baris status aset dengan kunci bersama (G-128); aset sudah terkunci eksklusif.
     */
    protected function lockedStatus(Asset $asset): MasterStatus
    {
        return MasterStatus::withTrashed()->whereKey($asset->master_status_id)->sharedLock()->firstOrFail();
    }

    /**
     * Baris Buku dikunci eksklusif lewat kunci utama (id dari argumen; tanpa kunci rentang indeks, G-123).
     */
    protected function lockTransfer(string $id): InterTenantTransfer
    {
        return InterTenantTransfer::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Hibah harus masih Diajukan; Dibatalkan dan yang sudah lewat Diajukan dijawab konflik.
     *
     * @throws InterTenantGrantException
     */
    protected function assertStillAwaitingBa(InterTenantTransfer $locked): void
    {
        if ($locked->status === InterTenantTransferStatus::Diajukan) {
            return;
        }

        throw $locked->status === InterTenantTransferStatus::Dibatalkan
            ? InterTenantGrantException::alreadyCancelled($locked->id)
            : InterTenantGrantException::alreadyClosed($locked->id);
    }

    /**
     * Proses sisi asal hanya oleh tenant asal (penjaga cadangan di balik Policy).
     *
     * @throws InterTenantGrantException
     */
    protected function assertOriginTenant(InterTenantTransfer $transfer): void
    {
        if ($transfer->from_tenant_id !== $this->context->id()) {
            throw InterTenantGrantException::notOriginTenant($transfer->id);
        }
    }
}
