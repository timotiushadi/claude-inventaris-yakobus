<?php

namespace App\Support\WorkSessions;

use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionEventType;
use App\Enums\WorkSessionState;
use App\Exceptions\VendorWorkException;
use App\Exceptions\WorkSessionException;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionEvent;
use App\Support\Assets\FiscalCalendar;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\VendorWork\VendorWorkCrosscheck;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

/**
 * SATU-SATUNYA penulis `work_sessions` dan `work_session_events` (ADR-0013 butir 18, G-198..G-202, checkpoint 6.7a), dan
 * sekaligus implementasi {@see WorkSessionTerminator} (G-200, G-288) yang dipanggil di dalam transaksi Batal PO. Buka,
 * Tutup, Terbitkan Ulang, penutupan `otomatis`, dan pengisian `first_work_at` (atas permintaan penulis pengerjaan 6.8)
 * hanya lewat kelas ini. Keadaan batas 60 hari TIDAK ditulis oleh penjadwal: ia dihitung saat dibaca
 * ({@see WorkSessionTiming}, `WorkSessionBuilder`) dan sesi yang SUDAH lewat batas ditulis `otomatis` begitu disentuh jalur
 * di sini (Q-2): `closed_at` = waktu batas (00:00 WIB D+60), `closed_by` kosong, apa pun jalur yang menyentuhnya.
 *
 * Urutan kunci (ADR-0013 butir 18, dibuktikan M107-M115):
 *  - BUKA (token dibangkitkan DI LUAR transaksi): PO EKSKLUSIF lewat kunci utama sebagai PERNYATAAN PERTAMA -> status PO ->
 *    Mitra dibaca TANPA kunci -> sesi lama dicari TANPA kunci lewat slot lalu dikunci lewat kunci utama -> INSERT.
 *    UNIQUE slot dilanggar ditangkap DI LUAR transaksi sebagai `session_already_open`.
 *  - TUTUP / TERBITKAN ULANG / TUTUP OTOMATIS: sesi (kunci utama) saja; Terbitkan Ulang membaca status PO tanpa kunci.
 *  - BATAL PO ({@see self::terminateForCancellation()}) dan tulisan vendor 6.8: sesi dikunci PALING AKHIR sebagai anak PO,
 *    sesudah aset -> PO -> baris PO yang sudah dikunci inti `PurchaseOrderLifecycle`.
 *  - DILARANG: `where('purchase_order_id'|'open_purchase_order_id')->lockForUpdate()` (kunci rentang/gap, M14c/M63); id sesi
 *    dicari TANPA kunci lalu dikunci lewat KUNCI UTAMA. Dijaga `WorkSessionLockPatternGuardTest`.
 *
 * SYARAT PEMANGGIL: pintu publik ({@see self::open()}, {@see self::close()}, {@see self::reissueLink()}) dipanggil sebagai
 * transaksi TERLUAR (hanya dari controller; syarat docblock, bukan penjaga kode, pola G-235) dan jangan dari transaksi luar yang
 * sudah membaca (snapshot REPEATABLE READ). Token TIDAK PERNAH masuk log, konteks pengecualian, atau konteks
 * `ConcurrencyFailure::attempt()`. Setiap jalur penutupan MENGOSONGKAN `open_purchase_order_id` dan menulis event `closed`.
 */
class WorkSessionManager implements WorkSessionTerminator
{
    /**
     * Status PO yang mengizinkan sesi kerja vendor dibuka, tautannya diterbitkan ulang, dan vendor masuk (DA-13-1). SATU
     * sumber aturan: dipakai {@see self::open()}, {@see self::reissueLink()}, {@see self::signIn()}, dan petunjuk layar
     * petugas ({@see WorkSessionScreenPayload}, G-320); jangan menulis daftar kedua.
     *
     * @var list<PurchaseOrderStatus>
     */
    public const SESSION_PO_STATUSES = [PurchaseOrderStatus::Terbit, PurchaseOrderStatus::DalamPengerjaan];

    /**
     * Apakah status PO ini mengizinkan sesi kerja (murni, tanpa query). Menerima nilai apa adanya (null / tak dikenal = tidak).
     */
    public static function statusAllowsSessions(mixed $status): bool
    {
        return in_array($status, self::SESSION_PO_STATUSES, true);
    }

    /**
     * Buka Sesi Kerja baru untuk PO (SCR-G09 > Buka Sesi, BR-39, BR-40): hanya PO Terbit/Dalam Pengerjaan (DA-13-1) dengan Mitra
     * Vendor/Keduanya aktif dan belum dibuang (Q9, hanya untuk sesi BARU). Satu sesi terbuka per PO (G-202): sesi lama yang masih
     * berlaku = `session_already_open`; sesi lama yang sudah lewat batas ditulis `otomatis` dulu di transaksi yang sama (DA-13-1);
     * sesi lama yang ditutup petugas tidak menghalangi (Q8: SPK yang sama boleh dipakai lagi). Membuka sesi BUKAN transisi PO:
     * status dan revisi PO tidak berubah.
     *
     * @param  string|null  $sessionDate  `Y-m-d` rencana tanggal kerja, informasi saja (DA-13-9)
     *
     * @throws WorkSessionException
     * @throws ModelNotFoundException PO tidak terlihat di tenant aktif
     */
    public function open(PurchaseOrder $order, string $spkNumber, ?string $sessionDate, User $by, CarbonInterface $now): IssuedWorkSessionLink
    {
        $orderId = (string) $order->getKey();
        $spkNumber = trim($spkNumber);

        if ($spkNumber === '' || mb_strlen($spkNumber) > 100) {
            throw new InvalidArgumentException('Nomor SPK wajib terisi dan paling banyak 100 karakter; FormRequest seharusnya menolaknya lebih dulu.');
        }

        if ($sessionDate !== null && (FiscalCalendar::parseStrictDate($sessionDate) === null || ! FiscalCalendar::isWithinSupportedRange($sessionDate))) {
            throw new InvalidArgumentException('Tanggal sesi harus Y-m-d yang sah antara 2000-01-01 dan 2099-12-31; FormRequest seharusnya menolaknya lebih dulu.');
        }

        // Token dibangkitkan DI LUAR transaksi (tanpa query di dalam kunci). Kode tenant dari baris PO yang terlihat.
        $token = WorkSessionToken::generate($this->tenantCode((string) $order->tenant_id));
        $issuedAt = CarbonImmutable::instance($now)->utc();

        try {
            $session = DB::transaction(function () use ($orderId, $spkNumber, $sessionDate, $by, $now, $token, $issuedAt): WorkSession {
                // Pernyataan PERTAMA transaksi: PO EKSKLUSIF lewat kunci utama.
                /** @var PurchaseOrder $locked */
                $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

                if (! self::statusAllowsSessions($locked->status)) {
                    throw WorkSessionException::poStatusNotAllowed($orderId, $locked->status->value);
                }

                // Mitra dibaca TANPA kunci (tak berubah selagi PO terkunci kecuali oleh Admin Mitra; Q9 hanya untuk sesi baru).
                $mitra = Partner::query()->withTrashed()->find($locked->mitra_id);

                if ($mitra === null || ! $mitra->isEligibleForPurchaseOrder()) {
                    throw WorkSessionException::mitraUnavailable($orderId, (string) $locked->mitra_id);
                }

                // Sesi lama dicari TANPA kunci lewat slot, lalu dikunci lewat KUNCI UTAMA dan diperiksa ulang.
                $oldId = $this->findOpenSessionId($orderId);

                if (is_string($oldId)) {
                    $old = WorkSession::query()->lockForUpdate()->find($oldId);

                    if ($old !== null && $old->open_purchase_order_id === $orderId && $old->closed_at === null) {
                        if (WorkSessionTiming::evaluate($old, $now)->state !== WorkSessionState::Expired) {
                            throw WorkSessionException::sessionAlreadyOpen($orderId);
                        }

                        $this->closeLocked($old, WorkSessionCloseReason::Otomatis, null, $now);
                    }
                }

                $session = new WorkSession([
                    'purchase_order_id' => $orderId,
                    'spk_number' => $spkNumber,
                    'session_date' => $sessionDate,
                    'token_hash' => $token->hash(),
                    'token_issued_at' => $issuedAt,
                    'token_issued_by' => $by->id,
                    'opened_by' => $by->id,
                    'open_purchase_order_id' => $orderId,
                ]);
                $session->created_at = $issuedAt;
                $session->updated_at = $issuedAt;
                $session->save();

                $this->recordEvent($session, WorkSessionEventType::Opened, $by, null, $issuedAt);

                return $session;
            }, 1);
        } catch (UniqueConstraintViolationException $e) {
            // Lapis terakhir (G-202): UNIQUE slot. Ditangkap DI LUAR transaksi.
            if (self::isOpenSlotViolation($e)) {
                throw WorkSessionException::sessionAlreadyOpen($orderId);
            }

            throw $e;
        }

        return new IssuedWorkSessionLink($session, $token);
    }

    /**
     * Tutup sesi atas nama petugas (BR-47). Sesi dikunci lewat kunci utama sebagai pernyataan pertama; sudah tertutup =
     * `session_closed`; sudah lewat batas = ditulis `otomatis`, di-commit, LALU `session_closed` dilempar DI LUAR transaksi
     * (Q-2; baris tersimpan walau jawabannya 409). Tanpa syarat status PO (sesi PO Selesai tetap boleh ditutup).
     *
     * @throws WorkSessionException
     * @throws ModelNotFoundException
     */
    public function close(WorkSession $session, User $by, CarbonInterface $now): WorkSession
    {
        $sessionId = (string) $session->getKey();

        [$closed, $autoClosed] = DB::transaction(function () use ($sessionId, $by, $now): array {
            $locked = $this->lockSession($sessionId);

            if ($locked->closed_at !== null) {
                throw WorkSessionException::sessionClosed($sessionId, $locked->purchase_order_id);
            }

            $effective = $this->closeLocked($locked, WorkSessionCloseReason::Petugas, $by, $now);

            return [$locked, $effective === WorkSessionCloseReason::Otomatis];
        }, 1);

        if ($autoClosed) {
            throw WorkSessionException::sessionClosed($sessionId, $closed->purchase_order_id);
        }

        return $closed;
    }

    /**
     * Terbitkan ulang tautan pada sesi yang sama (ADR-0013 butir 7, Q5): token lama mati seketika; umur sesi, SPK, jangkar,
     * dan slot tidak berubah. Aturan tertutup/habis seperti {@see self::close()}; status PO (dibaca tanpa kunci) harus Terbit
     * atau Dalam Pengerjaan. TIDAK memeriksa Mitra (Q9: tautan hilang tetap boleh diterbitkan ulang walau Mitra nonaktif).
     *
     * @throws WorkSessionException
     * @throws ModelNotFoundException
     */
    public function reissueLink(WorkSession $session, User $by, CarbonInterface $now): IssuedWorkSessionLink
    {
        $sessionId = (string) $session->getKey();
        $token = WorkSessionToken::generate($this->tenantCode((string) $session->tenant_id));
        $issuedAt = CarbonImmutable::instance($now)->utc();

        $result = DB::transaction(function () use ($sessionId, $by, $now, $token, $issuedAt): WorkSession|string {
            $locked = $this->lockSession($sessionId);

            if ($locked->closed_at !== null) {
                throw WorkSessionException::sessionClosed($sessionId, $locked->purchase_order_id);
            }

            if (WorkSessionTiming::evaluate($locked, $now)->state === WorkSessionState::Expired) {
                $this->closeLocked($locked, WorkSessionCloseReason::Otomatis, null, $now);

                return $locked->purchase_order_id;
            }

            // Status PO dibaca TANPA kunci: sesi sudah terkunci; membaca PO tidak menambah kunci apa pun.
            $status = PurchaseOrder::query()->whereKey($locked->purchase_order_id)->value('status');

            if (! self::statusAllowsSessions($status)) {
                throw WorkSessionException::poStatusNotAllowed((string) $locked->purchase_order_id, $status instanceof PurchaseOrderStatus ? $status->value : 'tidak diketahui');
            }

            WorkSession::unlocking(['token_hash', 'token_issued_at', 'token_issued_by'], function () use ($locked, $token, $issuedAt, $by): void {
                $locked->forceFill([
                    'token_hash' => $token->hash(),
                    'token_issued_at' => $issuedAt,
                    'token_issued_by' => $by->id,
                ])->save();
            });

            $this->recordEvent($locked, WorkSessionEventType::LinkReissued, $by, null, $issuedAt);

            return $locked;
        }, 1);

        // Sesi habis ditulis `otomatis` dan di-commit; jawabannya tetap penolakan (DI LUAR transaksi).
        if (is_string($result)) {
            throw WorkSessionException::sessionClosed($sessionId, $result);
        }

        return new IssuedWorkSessionLink($result, $token);
    }

    /**
     * Tulis penutupan `otomatis` bila sesi sudah lewat batas (ADR-0013 butir 5, 18): transaksi PENDEK SENDIRI yang hanya
     * mengunci sesi lewat kunci utama dan selesai sebelum pemanggil mengunci apa pun. Benar bila menulis.
     */
    public function closeIfExpired(WorkSession $session, CarbonInterface $now): bool
    {
        $sessionId = (string) $session->getKey();

        return DB::transaction(function () use ($sessionId, $now): bool {
            $locked = $this->lockSession($sessionId);

            if ($locked->closed_at !== null || WorkSessionTiming::evaluate($locked, $now)->state !== WorkSessionState::Expired) {
                return false;
            }

            $this->closeLocked($locked, WorkSessionCloseReason::Otomatis, null, $now);

            return true;
        }, 1);
    }

    /**
     * Masuk ke Portal dengan token (checkpoint 6.7b, ADR-0013 butir 8, 9, 18): transaksi PENDEK SENDIRI yang mengunci HANYA sesi
     * lewat kunci utama sebagai pernyataan pertama (urutan tutup/terbitkan ulang/tutup otomatis); status PO dibaca TANPA kunci
     * (pola {@see self::reissueLink()}). Pemeriksaan ulang atas baris terkunci, berurutan: (1) sidik berbeda = `invalid`
     * (token lama atas sesi tertutup TIDAK boleh bocor sebagai varian); (2) sudah tertutup = `closed`; (3) sudah
     * lewat batas = ditulis `otomatis` lalu `closed`; (4) PO bukan Terbit/Dalam Pengerjaan = `invalid`; (5) event `signed_in`
     * (pelaku kosong, `ip_hash` = IP VENDOR dari permintaan). TenantContext WAJIB sudah terpasang pemanggil (tenant sesi,
     * `remember: false`). Dipanggil sebagai transaksi TERLUAR (syarat docblock).
     */
    public function signIn(WorkSession $session, #[SensitiveParameter] string $presentedHash, CarbonInterface $now): WorkSessionSignInResult
    {
        $sessionId = (string) $session->getKey();

        return DB::transaction(function () use ($sessionId, $presentedHash, $now): WorkSessionSignInResult {
            /** @var WorkSession|null $locked */
            $locked = WorkSession::query()->lockForUpdate()->find($sessionId);

            if ($locked === null || ! hash_equals($locked->token_hash, $presentedHash)) {
                return WorkSessionSignInResult::invalid();
            }

            $anchor = WorkSessionTiming::evaluate($locked, $now)->anchor;

            if ($locked->closed_at !== null) {
                return $locked->closed_reason === null
                    ? WorkSessionSignInResult::invalid()
                    : WorkSessionSignInResult::closed($locked->closed_reason, $anchor);
            }

            if (WorkSessionTiming::evaluate($locked, $now)->state === WorkSessionState::Expired) {
                $this->closeLocked($locked, WorkSessionCloseReason::Otomatis, null, $now);

                return WorkSessionSignInResult::closed(WorkSessionCloseReason::Otomatis, $anchor);
            }

            // Status PO dibaca TANPA kunci: sesi sudah terkunci; membaca PO tidak menambah kunci apa pun.
            $status = PurchaseOrder::query()->whereKey($locked->purchase_order_id)->value('status');

            if (! self::statusAllowsSessions($status)) {
                return WorkSessionSignInResult::invalid();
            }

            $this->recordEvent($locked, WorkSessionEventType::SignedIn, null, null, CarbonImmutable::instance($now)->utc());

            return WorkSessionSignInResult::signedIn();
        }, 1);
    }

    /**
     * Kirim hasil pekerjaan (SCR-H06, checkpoint 6.8a, ADR-0013 butir 19, Q-6.8-4, Q-6.8-6): jalur penutupan `dikirim`
     * (`closed_by` kosong, slot dikosongkan, event `closed`/`dikirim`). Transaksi mengunci HANYA sesi lewat kunci utama sebagai
     * pernyataan pertama (urutan tutup/terbitkan ulang). Pemeriksaan ulang atas baris terkunci: sidik beda, sudah tertutup, atau status PO
     * (dibaca TANPA kunci) bukan Terbit/Dalam Pengerjaan = `session_ended`; sudah lewat batas = ditulis `otomatis`, di-commit, LALU
     * `session_ended` dilempar DI LUAR transaksi (Q-2). Sesudahnya baris kerja PO dibaca dengan bacaan biasa (snapshot dibentuk SESUDAH
     * kunci sesi, pelajaran M66b): ada aset berjalan (sesi mana pun) = `work_in_progress`; sesi ini belum menyelesaikan satu aset pun =
     * `nothing_to_submit`. Ringkasan silang berasal dari snapshot yang sama. Dipanggil sebagai transaksi TERLUAR (syarat docblock).
     *
     * @throws VendorWorkException `session_ended`, `work_in_progress`, `nothing_to_submit`
     */
    public function submit(WorkSession $session, #[SensitiveParameter] string $presentedHash, CarbonInterface $now): WorkSessionSubmitResult
    {
        $sessionId = (string) $session->getKey();
        $orderId = (string) $session->purchase_order_id;

        $result = DB::transaction(function () use ($sessionId, $orderId, $presentedHash, $now): WorkSessionSubmitResult|bool {
            /** @var WorkSession|null $locked */
            $locked = WorkSession::query()->lockForUpdate()->find($sessionId);

            if ($locked === null || ! hash_equals($locked->token_hash, $presentedHash) || $locked->closed_at !== null) {
                throw VendorWorkException::sessionEnded($orderId, $sessionId);
            }

            if (WorkSessionTiming::evaluate($locked, $now)->state === WorkSessionState::Expired) {
                $this->closeLocked($locked, WorkSessionCloseReason::Otomatis, null, $now);

                return true;
            }

            // Status PO dibaca TANPA kunci: sesi sudah terkunci; membaca PO tidak menambah kunci apa pun.
            if (! self::statusAllowsSessions(PurchaseOrder::query()->whereKey($orderId)->value('status'))) {
                throw VendorWorkException::sessionEnded($orderId, $sessionId);
            }

            $summary = VendorWorkCrosscheck::forOrder($orderId, $sessionId);

            $blocking = self::submitBlockingReason($summary);

            if ($blocking === VendorWorkException::REASON_WORK_IN_PROGRESS) {
                throw VendorWorkException::workInProgress($orderId, $sessionId);
            }

            if ($blocking === VendorWorkException::REASON_NOTHING_TO_SUBMIT) {
                throw VendorWorkException::nothingToSubmit($orderId, $sessionId);
            }

            $this->closeLocked($locked, WorkSessionCloseReason::Dikirim, null, $now);

            return new WorkSessionSubmitResult($locked, $summary);
        }, 1);

        // Sesi habis ditulis `otomatis` dan di-commit; jawabannya tetap penolakan (DI LUAR transaksi).
        if ($result === true) {
            throw VendorWorkException::sessionEnded($orderId, $sessionId);
        }

        return $result;
    }

    /**
     * Alasan Kirim ditolak menurut ringkasan silang (FUNGSI MURNI, tanpa query; satu sumber dengan {@see self::submit()} dan
     * petunjuk layar H06, M5): ada aset berjalan (sesi mana pun) = `work_in_progress`; sesi ini belum menyelesaikan satu aset pun =
     * `nothing_to_submit`; selain itu null. Urutan pemeriksaan: berjalan lebih dulu.
     *
     * @param  array{in_progress: int, finished_in_session: int}|array<string, mixed>  $summary  ringkasan {@see VendorWorkCrosscheck}
     */
    public static function submitBlockingReason(array $summary): ?string
    {
        if ((int) $summary['in_progress'] > 0) {
            return VendorWorkException::REASON_WORK_IN_PROGRESS;
        }

        return (int) $summary['finished_in_session'] === 0 ? VendorWorkException::REASON_NOTHING_TO_SUBMIT : null;
    }

    /**
     * Isi `first_work_at` SEKALI atas permintaan penulis pengerjaan vendor (6.8, ADR-0013 butir 18, 19). SYARAT PEMANGGIL
     * (docblock, bukan penjaga): sesi SUDAH dikunci lewat kunci utama di transaksi pemanggil, sesudah aset -> PO -> baris PO ->
     * status, dan `$lockedSession` dibaca dari baris terkunci itu. Sesi tertutup atau sudah lewat batas = `session_closed`.
     * Panggilan kedua mempertahankan nilai pertama.
     *
     * @throws WorkSessionException
     * @throws LogicException di luar transaksi
     */
    public function recordFirstWork(WorkSession $lockedSession, CarbonInterface $at): void
    {
        if (DB::transactionLevel() < 1) {
            throw WorkSessionException::notInTransaction(__METHOD__);
        }

        if ($lockedSession->closed_at !== null || WorkSessionTiming::evaluate($lockedSession, $at)->state === WorkSessionState::Expired) {
            throw WorkSessionException::sessionClosed((string) $lockedSession->getKey(), $lockedSession->purchase_order_id);
        }

        if ($lockedSession->first_work_at !== null) {
            return;
        }

        WorkSession::unlocking(['first_work_at'], function () use ($lockedSession, $at): void {
            $lockedSession->forceFill(['first_work_at' => CarbonImmutable::instance($at)->utc()])->save();
        });
    }

    /**
     * Penutup sesi saat PO dibatalkan (G-200, G-288, Q-1 = A): dipanggil inti {@see PurchaseOrderLifecycle} SATU kali di dalam
     * transaksi Batal, SESUDAH aset -> PO -> baris PO terkunci; sesi dikunci TERAKHIR lewat kunci utama sebagai anak PO.
     * `closed_by` = pembatal (sesi yang sudah lewat batas ditulis `otomatis`, Q-2). Tidak ada sesi terbuka = tidak melakukan apa pun.
     */
    public function terminateForCancellation(PurchaseOrder $order, User $by): void
    {
        if (DB::transactionLevel() < 1) {
            throw WorkSessionException::notInTransaction(__METHOD__);
        }

        $orderId = (string) $order->getKey();

        // Dicari TANPA kunci lewat slot (tanpa kunci rentang), lalu dikunci lewat KUNCI UTAMA.
        $sessionId = $this->findOpenSessionId($orderId);

        if (! is_string($sessionId)) {
            return;
        }

        $locked = WorkSession::query()->lockForUpdate()->find($sessionId);

        if ($locked === null || $locked->open_purchase_order_id !== $orderId || $locked->closed_at !== null) {
            return;
        }

        $this->closeLocked($locked, WorkSessionCloseReason::PoDibatalkan, $by, CarbonImmutable::now('UTC'));
    }

    /**
     * SATU-SATUNYA jalur penutupan. Sesi WAJIB sudah dikunci pemanggil dan belum tertutup. Bila menurut
     * {@see WorkSessionTiming} sudah lewat batas, yang ditulis selalu `otomatis` dengan `closed_at` = waktu batas dan `closed_by`
     * kosong (Q-2), apa pun alasan yang diminta; selain itu `closed_at` = `$now`, `closed_by` = pelaku untuk `petugas` dan
     * `po_dibatalkan`. Mengosongkan slot dan menulis event `closed`.
     *
     * @return WorkSessionCloseReason alasan yang SEBENARNYA ditulis
     *
     * @throws WorkSessionException
     */
    protected function closeLocked(WorkSession $locked, WorkSessionCloseReason $reason, ?User $by, CarbonInterface $now): WorkSessionCloseReason
    {
        if (DB::transactionLevel() < 1) {
            throw WorkSessionException::notInTransaction(__METHOD__);
        }

        if ($locked->closed_at !== null) {
            throw WorkSessionException::sessionClosed((string) $locked->getKey(), $locked->purchase_order_id);
        }

        $expired = WorkSessionTiming::evaluate($locked, $now)->state === WorkSessionState::Expired;

        if ($reason === WorkSessionCloseReason::Otomatis && ! $expired) {
            throw new LogicException('Penutupan otomatis hanya untuk sesi yang sudah lewat batas.');
        }

        $effective = $expired ? WorkSessionCloseReason::Otomatis : $reason;
        $closedAt = $expired ? WorkSessionTiming::deadlineInstant($locked) : CarbonImmutable::instance($now)->utc();
        $actor = in_array($effective, [WorkSessionCloseReason::Petugas, WorkSessionCloseReason::PoDibatalkan], true) ? $by : null;

        WorkSession::unlocking(['closed_at', 'closed_reason', 'closed_by', 'open_purchase_order_id'], function () use ($locked, $effective, $closedAt, $actor): void {
            $locked->forceFill([
                'closed_at' => $closedAt,
                'closed_reason' => $effective,
                'closed_by' => $actor?->id,
                'open_purchase_order_id' => null,
            ])->save();
        });

        $this->recordEvent($locked, WorkSessionEventType::Closed, $actor, $effective, CarbonImmutable::instance($now)->utc());

        return $effective;
    }

    /**
     * Tulis satu event jejak (hanya-tambah). `ip_hash` = HMAC-SHA256 kunci aplikasi atas IP permintaan; IP mentah dan token
     * tidak pernah disimpan (ADR-0013 butir 15, DA-13-10). Di CLI, antrean, dan test `request()->ip()` bernilai 127.0.0.1 (bukan
     * null), jadi hash tetap terisi. KECUALI event `closed` beralasan `otomatis`: IP milik pemicu (permintaan yang kebetulan
     * menyentuh sesi), bukan pelaku, jadi `ip_hash` = NULL (default arsitek, pemilik belum konfirmasi).
     */
    protected function recordEvent(WorkSession $session, WorkSessionEventType $type, ?User $actor, ?WorkSessionCloseReason $reason, CarbonInterface $at): void
    {
        $ip = $reason === WorkSessionCloseReason::Otomatis ? null : request()->ip();

        $event = new WorkSessionEvent([
            'work_session_id' => $session->id,
            'type' => $type,
            'closed_reason' => $reason,
            'actor_user_id' => $actor?->id,
            'ip_hash' => is_string($ip) && $ip !== '' ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
        ]);
        $event->tenant_id = $session->tenant_id;
        $event->created_at = Carbon::instance($at)->utc();
        $event->save();
    }

    /**
     * Id sesi terbuka milik PO ini lewat slot, dibaca TANPA kunci (kunci rentang/gap pada UNIQUE dilarang, M14c/M63); pemanggil
     * mengunci barisnya lewat KUNCI UTAMA dan memeriksa ulang. `protected` supaya test dapat melewati pencarian ini untuk
     * membuktikan lapis terakhir (UNIQUE) dengan penulis sungguhan.
     */
    protected function findOpenSessionId(string $orderId): ?string
    {
        $id = WorkSession::query()->where('open_purchase_order_id', $orderId)->value('id');

        return is_string($id) ? $id : null;
    }

    /**
     * Apakah pelanggaran UNIQUE ini milik slot "satu sesi terbuka per PO" (MySQL: nama indeks; SQLite: nama kolom)?
     */
    public static function isOpenSlotViolation(UniqueConstraintViolationException $e): bool
    {
        return str_contains($e->getMessage(), 'ws_open_po_unique') || str_contains($e->getMessage(), 'work_sessions.open_purchase_order_id');
    }

    /**
     * Kunci sesi lewat KUNCI UTAMA sebagai pernyataan pertama transaksi. Sesi tenant lain / tidak ada = `ModelNotFoundException`.
     */
    private function lockSession(string $sessionId): WorkSession
    {
        /** @var WorkSession */
        return WorkSession::query()->lockForUpdate()->findOrFail($sessionId);
    }

    private function tenantCode(string $tenantId): string
    {
        return (string) Tenant::query()->whereKey($tenantId)->valueOrFail('code');
    }
}
