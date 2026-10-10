<?php

namespace App\Support\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\AssetTransferKind;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\TransferReason;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Satu-satunya penulis `assets.location_id` dan riwayat pemindahan
 * `asset_transfers` (BR-19, BR-20, BR-130, G-72), checkpoint 5.1a. Perubahan
 * lokasi di luar kelas ini ditolak penjaga di {@see Asset::booted()}; satu-satunya
 * pemanggil `Asset::unlocking(['location_id'], ...)` ada di sini. Sejak checkpoint 5.2
 * kelas ini juga satu-satunya penulis baris pembatalan lewat {@see self::cancelTransfer()}
 * (koreksi pemindahan, BR-143, G-84); aturannya satu: {@see self::correctionBlockingReason()}.
 *
 * Dalam satu transaksi (tanpa retry) dan dengan urutan kunci baku (G-70) --
 * aset (eksklusif) -> baris status aset (bersama) -> Ruangan tujuan (bersama) ->
 * Alasan Pemindahan (bersama). Koreksi ({@see self::cancelTransfer()}) menyisipkan
 * baris pemindahan terbaru (eksklusif) dan Ruangan asal (bersama) sebelum status:
 * aset -> pemindahan terbaru -> Ruangan asal -> status -> Alasan. Urutan terurut
 * mencegah deadlock ANTAR PENULIS ASET (semuanya mengunci aset lebih dulu, terurut).
 * Ia TIDAK menjamin bebas siklus secara mutlak: kunci bersama pada status/Ruangan/Alasan
 * yang diambil per aset dapat membentuk siklus bila dua batch beririsan berjalan bersamaan
 * dengan edit Admin yang meminta kunci eksklusif pada baris yang sama (antrean InnoDB:
 * permintaan kunci bersama baru mengantre di belakang permintaan eksklusif yang menunggu).
 * Akibatnya InnoDB mendeteksi siklus dan membatalkan satu korban (galat 1213); data
 * tetap utuh. Lihat ROADMAP G-128 dan G-134 (hasil pengamatan test M23).
 *
 *  1. Baris aset dikunci (`lockForUpdate`); semua pembacaan sesudahnya dari baris
 *     terkunci itu, bukan dari instans pemanggil yang bisa basi. Baris status aset
 *     dibaca BERKUNCI BERSAMA pada jalur ini (menutup G-106): di dalam batch, snapshot
 *     REPEATABLE READ sudah terbentuk sejak aset pertama, sehingga status yang dibuat atau
 *     diubah Admin sesudahnya tidak terlihat oleh bacaan biasa.
 *  2. `expected_location_id` dibandingkan PALING AWAL dengan lokasi terkini; beda =
 *     `stale_location` (G-70 butir 3), apa pun larangan lainnya.
 *  3. Larangan dibaca dari penanda `mengunci_transaksi` langsung -- BUKAN
 *     {@see MasterStatus::isOwnedByProcess()}, karena status buatan Admin yang
 *     mengunci juga melarang (BR-138, BR-165, G-72 butir 1) -- lalu `is_on_loan`
 *     (G-76) dan PO aktif (BR-137, lewat {@see AssetTransactionConditions}, G-71).
 *  4. Tujuan harus Ruangan aktif, tidak dibuang, di tenant aset (BR-139), bukan
 *     placeholder "Tidak Diketahui" (G-74), dan berbeda dari lokasi sekarang.
 *     Barisnya dikunci BERSAMA supaya Ruangan tidak DINONAKTIFKAN di tengah
 *     pemindahan. Pembuangan (discard) tetap celah yang diketahui (G-66) dan Fase 5
 *     tidak punya rute buang Ruangan (G-69), jadi kunci ini tidak diklaim menutupnya.
 *  5. Alasan wajib dari master aktif di tenant yang sama (BR-141), juga dikunci bersama.
 *  6. Periode Stock Opname berjalan tanpa konfirmasi = ditolak; dengan konfirmasi
 *     baris riwayat diberi penanda (BR-142).
 *
 * Yang TIDAK disentuh: Divisi Pengelola (BR-140), nomor aset (BR-12), status,
 * `is_on_loan`, `location_needs_verification` (memindah KELUAR dari placeholder
 * boleh; penandanya tetap, G-74/C19), dan komponen Tipe B yang tak punya kolom
 * lokasi dan ikut induknya (BR-66, BR-149, G-75).
 */
class AssetMover
{
    /** Paling banyak aset dalam satu Pemindahan Massal (G-79, sepola BR-157). */
    public const MAX_BULK_ASSETS = 100;

    public function __construct(
        protected AssetTransactionConditions $conditions,
    ) {}

    /**
     * Pindahkan satu aset secara permanen (SCR-F02).
     *
     * @param  string  $expectedLocationId  lokasi aset yang dilihat pengguna saat membuka form
     *
     * @throws AssetTransferException
     */
    public function move(
        Asset $asset,
        string $toLocationId,
        string $reasonId,
        string $expectedLocationId,
        User $by,
        bool $auditPeriodConfirmed = false,
    ): AssetTransfer {
        return $this->moveOne($asset, $toLocationId, $reasonId, $expectedLocationId, $by, $auditPeriodConfirmed, AssetTransferKind::Permanen, null);
    }

    /**
     * Pemindahan Massal (SCR-F03, checkpoint 5.3, BR-136, G-79): satu transaksi untuk
     * seluruh batch, tiap aset lewat {@see self::moveOne()} (`kind = massal`, satu
     * `transfer_batch_id`). Alasan dan Ruangan tujuan PER ASET.
     *
     *  - Aset dikunci TERURUT menurut id huruf kecil (`SORT_STRING`), sehingga dua batch
     *    tumpang-tindih tidak saling menunggu melingkar pada baris ASET. Aturan bagi setiap
     *    penulis banyak aset di Fase 5+: wajib mengunci urut id huruf kecil dengan `SORT_STRING`;
     *    urutan PHP yang sama di semua penulis aset mencegah deadlock antar penulis aset (bukan
     *    urutan indeks), tetapi bukan jaminan mutlak: lihat catatan kunci bersama di atas.
     *    Urutan tulis riwayat = urutan itu juga.
     *  - Penolakan per aset (`AssetTransferException` ber-alasan) hanya membatalkan aset itu:
     *    `moveOne()` membuka transaksi bersarang yang menjadi savepoint. Pengecualian lain
     *    (kueri gagal, deadlock, galat tak terduga) TIDAK ditangkap: seluruh batch dibatalkan.
     *  - Id yang tak terlihat di tenant aktif (tidak ada ATAU milik tenant lain) ditolak per aset
     *    dengan `asset_unavailable`, dibaca tanpa kunci di luar transaksi; tak ada yang dikunci.
     *  - Lebih dari {@see self::MAX_BULK_ASSETS} item atau id ganda = `InvalidArgumentException`
     *    (salah jalur kode; FormRequest menolak lebih dulu dengan 422).
     *
     * SYARAT PEMANGGIL: jangan dipanggil di dalam transaksi luar yang sudah membaca sebelum kunci
     * aset (snapshot REPEATABLE READ terbentuk pada pembacaan pertama). Di dalam batch, snapshot itu
     * terbentuk pada pembacaan biasa pertama sesudah aset pertama dikunci, jadi pembacaan yang
     * menentukan keputusan harus berkunci: baris status kini dibaca dengan kunci bersama (G-106
     * ditutup untuk status). Catatan Fase 6/7: kueri {@see AssetTransactionConditions} kelak harus
     * pembacaan berkunci, atau dibaca sekali sebelum loop.
     *
     * @param  list<array{asset_id: string, to_location_id: string, master_transfer_reason_id: string, expected_location_id: string}>  $items
     * @param  bool  $auditPeriodConfirmed  satu konfirmasi untuk seluruh batch
     *
     * @throws InvalidArgumentException
     */
    public function moveMany(array $items, User $by, bool $auditPeriodConfirmed = false): BulkTransferResult
    {
        if (count($items) > self::MAX_BULK_ASSETS) {
            throw new InvalidArgumentException('Pemindahan Massal melebihi '.self::MAX_BULK_ASSETS.' aset per permintaan.');
        }

        /** @var array<string, array{asset_id: string, to_location_id: string, master_transfer_reason_id: string, expected_location_id: string}> $byId */
        $byId = [];

        foreach ($items as $item) {
            $id = strtolower($item['asset_id']);

            if (isset($byId[$id])) {
                throw new InvalidArgumentException("Aset [{$id}] muncul lebih dari sekali dalam satu Pemindahan Massal.");
            }

            $byId[$id] = [...$item, 'asset_id' => $id];
        }

        ksort($byId, SORT_STRING);

        // Pembacaan awal tanpa kunci (TenantScope): hanya memisahkan id yang tak terlihat.
        /** @var Collection<string, Asset> $visible */
        $visible = Asset::query()->whereKey(array_keys($byId))->get()->keyBy('id');

        /** @var array<string, string> $rejected */
        $rejected = [];

        foreach (array_keys($byId) as $id) {
            if (! $visible->has($id)) {
                $exception = AssetTransferException::assetUnavailable($id);
                report($exception);
                $rejected[$id] = AssetTransferException::REASON_ASSET_UNAVAILABLE;
            }
        }

        $batchId = (string) Str::uuid7();

        /** @var list<AssetTransfer> $moved */
        $moved = DB::transaction(function () use ($byId, $visible, $by, $auditPeriodConfirmed, $batchId, &$rejected): array {
            $moved = [];

            foreach ($byId as $id => $item) {
                $asset = $visible->get($id);

                if ($asset === null) {
                    continue;
                }

                try {
                    $moved[] = $this->moveOne(
                        $asset,
                        $item['to_location_id'],
                        $item['master_transfer_reason_id'],
                        $item['expected_location_id'],
                        $by,
                        $auditPeriodConfirmed,
                        AssetTransferKind::Massal,
                        $batchId,
                    );
                } catch (AssetTransferException $e) {
                    if ($e->reason === null) {
                        throw $e;
                    }

                    report($e);
                    $rejected[$id] = $e->reason;
                }
            }

            return $moved;
        }, 1);

        ksort($rejected, SORT_STRING);

        return new BulkTransferResult($moved === [] ? null : $batchId, $moved, $rejected);
    }

    /**
     * Alasan larangan pindah yang berlaku untuk aset ini, atau null bila boleh
     * (BR-137, BR-138, G-72, G-76). Satu-satunya sumber aturan larangan: dipakai
     * {@see self::moveOne()} pada baris yang SUDAH terkunci, dan dipakai Detail Aset
     * serta kartu scan TANPA kunci sebagai petunjuk saja (hasilnya bisa basi; yang
     * menentukan tetap pemindahan itu sendiri). Urutan: status mengunci, sedang
     * dipinjam, PO aktif. Penanda `mengunci_transaksi` dibaca langsung, bukan lewat
     * `isOwnedByProcess()`, karena status buatan Admin yang mengunci juga melarang.
     *
     * @param  bool  $lockStatus  true hanya di jalur berkunci (aset sudah dikunci eksklusif): baris
     *                            `master_statuses` dibaca dengan kunci bersama sehingga selalu terkini
     *                            walau snapshot transaksi sudah terbentuk; relasi yang dimuat diabaikan
     * @return string|null salah satu `AssetTransferException::REASON_*`
     */
    public function blockingReason(Asset $asset, bool $lockStatus = false): ?string
    {
        // Jalur tanpa kunci memakai status yang sudah dimuat (daftar F01, satu kueri untuk banyak
        // baris); jalur terkunci selalu membaca baris terkini dengan kunci bersama.
        if ($lockStatus) {
            $status = MasterStatus::withTrashed()->whereKey($asset->master_status_id)->sharedLock()->firstOrFail();
        } else {
            $status = $asset->relationLoaded('status')
                ? $asset->status
                : MasterStatus::withTrashed()->findOrFail($asset->master_status_id);
        }

        if ($status->mengunci_transaksi) {
            return AssetTransferException::REASON_STATUS_LOCKED;
        }

        if ($asset->is_on_loan) {
            return AssetTransferException::REASON_ON_LOAN;
        }

        if ($this->conditions->isInActivePurchaseOrder($asset)) {
            return AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER;
        }

        return null;
    }

    /**
     * Inti pemindahan satu aset; dipakai ulang Pemindahan Massal di 5.3
     * (`kind = massal` dan `transfer_batch_id`).
     *
     * @throws AssetTransferException
     */
    protected function moveOne(
        Asset $asset,
        string $toLocationId,
        string $reasonId,
        string $expectedLocationId,
        User $by,
        bool $auditPeriodConfirmed,
        AssetTransferKind $kind,
        ?string $batchId,
    ): AssetTransfer {
        $transfer = DB::transaction(function () use ($asset, $toLocationId, $reasonId, $expectedLocationId, $by, $auditPeriodConfirmed, $kind, $batchId): AssetTransfer {
            /** @var Asset $locked */
            $locked = Asset::query()->lockForUpdate()->findOrFail($asset->getKey());

            // Tak peka huruf: aturan `uuid` menerima huruf besar, UUID tersimpan huruf kecil.
            if (strtolower((string) $locked->location_id) !== strtolower($expectedLocationId)) {
                throw AssetTransferException::staleLocation($locked->id, $expectedLocationId, $locked->location_id);
            }

            $blocking = $this->blockingReason($locked, lockStatus: true);

            if ($blocking !== null) {
                throw AssetTransferException::forBlockingReason($blocking, $locked);
            }

            $to = $this->lockRoom($locked->tenant_id, $toLocationId);

            if (! $this->isUsableRoom($to, $locked->tenant_id)) {
                throw AssetTransferException::destinationUnavailable($locked->id);
            }

            if ($to->isUnknownPlaceholderRoom()) {
                throw AssetTransferException::destinationPlaceholder($locked->id);
            }

            if ($to->id === $locked->location_id) {
                throw AssetTransferException::sameLocation($locked->id);
            }

            $reason = $this->lockActiveReason($locked, $reasonId);

            $periodId = $this->conditions->runningAuditPeriodId($locked->tenant_id);

            if ($periodId !== null && ! $auditPeriodConfirmed) {
                throw AssetTransferException::auditConfirmationRequired($locked->id);
            }

            $transfer = new AssetTransfer([
                'asset_id' => $locked->id,
                'from_location_id' => $locked->location_id,
                'to_location_id' => $to->id,
                'master_transfer_reason_id' => $reason->id,
                'kind' => $kind,
                'transfer_batch_id' => $batchId,
                'during_audit_period' => $periodId !== null,
                'stock_opname_period_id' => $periodId,
                'is_cancellation' => false,
                'cancels_transfer_id' => null,
                'created_by' => $by->id,
            ]);
            // Tenant riwayat selalu tenant asetnya (ADR-0001), bukan tebakan konteks.
            $transfer->tenant_id = $locked->tenant_id;
            $transfer->save();

            Asset::unlocking(['location_id'], function () use ($locked, $to, $by): void {
                $locked->location_id = $to->id;
                $locked->updated_by = $by->id;
                $locked->save();
            });

            return $transfer;
        });

        $asset->refresh();
        $asset->unsetRelation('location');

        return $transfer;
    }

    /**
     * Koreksi pemindahan (SCR-F09, BR-143, G-84, checkpoint 5.2): membuat baris
     * pembatalan dan mengembalikan aset ke Ruangan asal baris yang dikoreksi.
     * Baris asal TIDAK diubah (hanya-tambah, S-04); riwayat lama tetap utuh.
     *
     * Dalam satu transaksi dengan urutan kunci baku (G-70) -- aset (eksklusif) ->
     * baris pemindahan terbaru aset (eksklusif, lewat kunci utama) -> Ruangan asal
     * (bersama) -> baris status aset (bersama) -> Alasan (bersama). Aturan penolakan satu-satunya ada di {@see self::correctionBlockingReason()};
     * UNIQUE `cancels_transfer_id` hanya lapis terakhir bila kunci aset terlewat.
     * Isi baris pembatalan: `kind` disalin dari baris asal, `from` = lokasi aset
     * sekarang (= `to` baris asal), `to` = `from` baris asal, `transfer_batch_id`
     * kosong. Divisi Pengelola, nomor aset, status, dan komponen Tipe B tidak
     * disentuh (BR-140, BR-149, G-75).
     *
     * SYARAT PEMANGGIL (G-123): pembacaan "terbaru" di bawah tanpa kunci aman karena kunci
     * aset diambil PERTAMA dan snapshot REPEATABLE READ baru terbentuk setelahnya. Karena itu
     * method ini TIDAK boleh dipanggil di dalam transaksi luar yang sudah melakukan pembacaan
     * sebelum kunci aset; bila dilanggar, urutan T1 R1->R2, T2 R2->R3, T3 R3->R2 bisa lolos
     * dari semua penjaga. (`moveOne` juga tidak sepenuhnya aman di transaksi luar: ia dipakai
     * {@see self::moveMany()} yang membentuk snapshot batch; baris status kini dibaca berkunci,
     * selebihnya mengikuti syarat pemanggil di sana.)
     *
     * @throws AssetTransferException
     */
    public function cancelTransfer(AssetTransfer $transfer, string $reasonId, User $by, bool $auditPeriodConfirmed = false): AssetTransfer
    {
        $cancellation = DB::transaction(function () use ($transfer, $reasonId, $by, $auditPeriodConfirmed): AssetTransfer {
            /** @var Asset $locked */
            $locked = Asset::query()->lockForUpdate()->findOrFail($transfer->asset_id);

            // Pemindahan terbaru: urutan satu-satunya ada di Asset::transfers(). Dibaca TANPA
            // kunci (kunci aset sudah menyerialkan semua penulis riwayat aset ini), lalu barisnya
            // dikunci lewat kunci utama. `transfers()->lockForUpdate()->first()` akan menahan
            // kunci next-key pada indeks (tenant_id, asset_id, created_at) dan menutup celah
            // sisip aset tetangga (G-118, dibuktikan M14).
            $latestId = $locked->transfers()->value('id');

            /** @var AssetTransfer|null $latest */
            $latest = $latestId === null ? null : AssetTransfer::query()->whereKey($latestId)->lockForUpdate()->first();

            // Ruangan asal dibaca dari baris yang dikunci bersama, lalu dipakai aturan tunggal.
            $transfer->setRelation('fromLocation', $this->lockRoom($locked->tenant_id, $transfer->from_location_id));
            $transfer->unsetRelation('cancellation');

            $blocking = $this->correctionBlockingReason($transfer, $locked, $latest, lockStatus: true);

            if ($blocking !== null) {
                throw AssetTransferException::forCorrectionReason($blocking, $locked, $transfer->id);
            }

            $reason = $this->lockActiveReason($locked, $reasonId, $transfer->id);

            $periodId = $this->conditions->runningAuditPeriodId($locked->tenant_id);

            if ($periodId !== null && ! $auditPeriodConfirmed) {
                throw AssetTransferException::auditConfirmationRequired($locked->id, $transfer->id);
            }

            $cancellation = new AssetTransfer([
                'asset_id' => $locked->id,
                'from_location_id' => $locked->location_id,
                'to_location_id' => $transfer->from_location_id,
                'master_transfer_reason_id' => $reason->id,
                'kind' => $transfer->kind,
                'transfer_batch_id' => null,
                'during_audit_period' => $periodId !== null,
                'stock_opname_period_id' => $periodId,
                'is_cancellation' => true,
                'cancels_transfer_id' => $transfer->id,
                'created_by' => $by->id,
            ]);
            $cancellation->tenant_id = $locked->tenant_id;

            try {
                $cancellation->save();
            } catch (UniqueConstraintViolationException $e) {
                if (! self::isCancellationUniqueViolation($e)) {
                    throw $e;
                }

                throw AssetTransferException::alreadyCancelled($locked->id, $transfer->id);
            }

            Asset::unlocking(['location_id'], function () use ($locked, $transfer, $by): void {
                $locked->location_id = $transfer->from_location_id;
                $locked->updated_by = $by->id;
                $locked->save();
            });

            return $cancellation;
        });

        if ($transfer->relationLoaded('asset')) {
            $transfer->asset->refresh();
        }

        $transfer->unsetRelation('cancellation');

        return $cancellation;
    }

    /**
     * Apakah pelanggaran unik ini milik UNIQUE `cancels_transfer_id` (koreksi ganda). Pelanggaran
     * unik lain tidak boleh disamarkan sebagai `already_cancelled`. MySQL menyebut nama indeks
     * (`asset_transfers_cancels_transfer_id_unique`); SQLite menyebut kolomnya.
     */
    public static function isCancellationUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'asset_transfers_cancels_transfer_id_unique')
            || str_contains($message, 'cancels_transfer_id');
    }

    /**
     * Alasan baris riwayat ini tidak boleh dikoreksi, atau null bila boleh (BR-143,
     * G-84). Satu-satunya sumber aturan koreksi: dipakai {@see self::cancelTransfer()}
     * pada aset yang SUDAH terkunci, dan dipakai SCR-F01 TANPA kunci sebagai petunjuk
     * (hasilnya bisa basi; yang menentukan tetap pembatalan itu sendiri). Urutan:
     *
     *  1. baris pembatalan tidak dapat dikoreksi (`cancellation_not_correctable`);
     *  2. bukan pemindahan terbaru aset -- `$latest` memakai urutan
     *     {@see Asset::transfers()} -- `already_cancelled` bila sudah ada pembatalan
     *     atasnya, selain itu `transfer_not_latest`;
     *  3. lokasi aset sekarang bukan tujuan baris ini (`transfer_not_latest`, penjaga);
     *  4. larangan pindah yang dibagi: {@see self::blockingReason()};
     *  5. Ruangan asal nonaktif/dibuang/bukan Ruangan tenant ini (`origin_unavailable`)
     *     atau placeholder "Tidak Diketahui" (`origin_placeholder`). Lokasi Utama induk
     *     yang nonaktif tidak ikut menyaring (sama dengan tujuan pindah, G-112).
     *
     * Ruangan asal dibaca dari relasi `fromLocation` (beserta `parent`) pada `$transfer`;
     * jalur terkunci memasangnya dari bacaan berkunci bersama sebelum memanggil ini.
     *
     * @param  AssetTransfer|null  $latest  pemindahan terbaru aset ini (baris pertama `Asset::transfers()`)
     * @param  bool  $lockStatus  true hanya di jalur berkunci, lihat {@see self::blockingReason()}
     * @return string|null salah satu `AssetTransferException::REASON_*`
     */
    public function correctionBlockingReason(AssetTransfer $transfer, Asset $asset, ?AssetTransfer $latest, bool $lockStatus = false): ?string
    {
        if ($transfer->is_cancellation) {
            return AssetTransferException::REASON_CANCELLATION_NOT_CORRECTABLE;
        }

        if ($latest === null || $latest->id !== $transfer->id) {
            $cancelled = $transfer->relationLoaded('cancellation')
                ? $transfer->cancellation !== null
                : AssetTransfer::query()->where('cancels_transfer_id', $transfer->id)->exists();

            return $cancelled
                ? AssetTransferException::REASON_ALREADY_CANCELLED
                : AssetTransferException::REASON_TRANSFER_NOT_LATEST;
        }

        if (strtolower((string) $asset->location_id) !== strtolower($transfer->to_location_id)) {
            return AssetTransferException::REASON_TRANSFER_NOT_LATEST;
        }

        $blocking = $this->blockingReason($asset, $lockStatus);

        if ($blocking !== null) {
            return $blocking;
        }

        $origin = $transfer->getRelationValue('fromLocation');

        if (! $this->isUsableRoom($origin, $asset->tenant_id)) {
            return AssetTransferException::REASON_ORIGIN_UNAVAILABLE;
        }

        if ($origin->isUnknownPlaceholderRoom()) {
            return AssetTransferException::REASON_ORIGIN_PLACEHOLDER;
        }

        return null;
    }

    /**
     * Baca satu Ruangan (termasuk yang sudah dibuang, supaya penolakannya bisa
     * dibedakan) dengan kunci BERSAMA, agar tidak dinonaktifkan di tengah
     * transaksi. Pembuangan tetap celah yang diketahui (G-66).
     */
    protected function lockRoom(string $tenantId, string $locationId): ?Location
    {
        return Location::query()
            ->withTrashed()
            ->where('tenant_id', $tenantId)
            ->whereKey($locationId)
            ->sharedLock()
            ->first();
    }

    /**
     * Ruangan yang boleh dituju atau dikembalikan: level Ruangan, aktif, belum
     * dibuang, di tenant yang sama (BR-139). Satu predikat untuk tujuan pindah dan
     * Ruangan asal koreksi.
     *
     * @phpstan-assert-if-true Location $room
     */
    protected function isUsableRoom(?Location $room, string $tenantId): bool
    {
        return $room !== null
            && $room->tenant_id === $tenantId
            && $room->isRoom()
            && $room->is_active
            && ! $room->trashed();
    }

    /**
     * Alasan Pemindahan aktif di tenant aset, dikunci bersama (BR-141).
     *
     * @throws AssetTransferException
     */
    protected function lockActiveReason(Asset $locked, string $reasonId, ?string $transferId = null): TransferReason
    {
        /** @var TransferReason|null $reason */
        $reason = TransferReason::query()
            ->where('tenant_id', $locked->tenant_id)
            ->whereKey($reasonId)
            ->sharedLock()
            ->first();

        if ($reason === null || ! $reason->is_active) {
            throw AssetTransferException::reasonUnavailable($locked->id, $transferId);
        }

        return $reason;
    }
}
