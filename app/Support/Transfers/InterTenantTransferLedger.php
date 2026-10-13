<?php

namespace App\Support\Transfers;

use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantGrantException;
use App\Exceptions\InterTenantTransferException;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\InterTenantGrantValuation;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferCounter;
use App\Models\InterTenantTransferStep;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\FiscalCalendar;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Satu-satunya penulis Buku Perpindahan Antar Tenant `inter_tenant_transfers` beserta
 * langkah dan penghitung nomornya (ADR-0012 butir 6, 8, 10; G-153, G-158..G-162),
 * checkpoint 5.5a. Perubahan kolom proses di luar kelas ini ditolak penjaga di
 * {@see InterTenantTransfer}. Tidak memakai observer/listener: pemanggilnya
 * (pencatat dan pengembali peminjaman, perintah backfill) memanggilnya langsung di
 * dalam transaksi mereka sendiri (G-161).
 *
 * Pinjam (5.5a), Hibah sisi ASAL (5.6a: {@see self::recordGrantRequested()},
 * {@see self::recordGrantClosedAtOrigin()}, {@see self::recordGrantCancelled()}, dipanggil
 * `InterTenantGrantor` di dalam transaksinya), dan Hibah sisi TUJUAN (5.6b:
 * {@see self::recordGrantDraftOpened()}, {@see self::recordGrantDraftDiscarded()},
 * {@see self::recordGrantReceived()}, dipanggil `InterTenantGrantReceiver` dan `AssetFinalizer`). Nomor Hibah memakai
 * penghitung dan format yang sama dengan Pinjam (`{KODE}-BP-{tahun}-{4 digit}`, default arsitek). Hanya peminjaman
 * ke Peminjam "Internal" (`borrowers.internal_tenant_id` terisi) yang masuk Buku;
 * Peminjam biasa dijawab `null` tanpa menyentuh tabel.
 *
 * Aturan umum:
 *  - Tenant asal = tenant aktif = tenant aset; tenant tujuan = `internal_tenant_id`
 *    Peminjam. Tidak pernah menulis atas nama tenant lain (event `creating`).
 *  - Nomor `{KODE_TENANT_ASAL}-BP-{tahun}-{4 digit}`; tahun diambil dari TANGGAL
 *    PENCATATAN (hari ini WIB), BUKAN `loan_date` (G-153, G-161), jadi pinjam mundur dan
 *    backfill tidak melahirkan nomor di tahun lampau. Di atas 9999 per tahun nomor
 *    melebar jadi lima digit, tidak berhenti.
 *  - Langkah Pinjam ditulis berpasangan: Diajukan + Berjalan saat peminjaman dicatat,
 *    Dikembalikan + Selesai saat dikembalikan; status induk selalu sama dengan langkah
 *    terakhir. "Tertahan" tidak pernah ditulis (G-157, {@see TransferLedgerState}).
 *  - `item_description` = nama Jenis Barang, ditambah `name_note` dalam kurung bila ada
 *    (default arsitek, G-160/G-165). `from_room_text` = "{nomor ruangan} · {nama}" saat
 *    kejadian; `to_room_text` kosong untuk Pinjam.
 *
 * Urutan kunci baku (G-161): aset (kunci pemanggil) -> baris peminjaman -> penghitung
 * (eksklusif) -> INSERT Buku -> INSERT langkah. Pembacaan baris Buku yang sudah ada
 * dilakukan TANPA kunci rentang indeks (aset sudah terkunci lebih dulu) lalu dikunci
 * lewat kunci utama -- pelajaran G-123/M14c; pelanggaran UNIQUE `asset_loan_id`
 * (lapis terakhir) dipetakan, bukan 500.
 *
 * Pola penerbit nomor (G-67, G-70): pemanggil yang menulis di dalam transaksi WAJIB
 * memanggil {@see self::prepare()} DI LUAR transaksi lebih dulu, supaya baris penghitung
 * sudah ada dan transaksi langsung mengunci baris yang ada (tanpa jalur INSERT IGNORE
 * yang membuat dua penunggu saling deadlock).
 */
class InterTenantTransferLedger
{
    /**
     * Urutan langkah Pinjam.
     *
     * @var list<InterTenantTransferStatus>
     */
    public const PINJAM_STEPS = [
        InterTenantTransferStatus::Diajukan,
        InterTenantTransferStatus::Berjalan,
        InterTenantTransferStatus::Dikembalikan,
        InterTenantTransferStatus::Selesai,
    ];

    public function __construct(protected TenantContext $context) {}

    /**
     * Pastikan baris penghitung tenant aktif untuk tahun pencatatan sudah ada. Dipanggil
     * DI LUAR transaksi (autocommit, nilai 0, tidak menghabiskan nomor). Murah; boleh
     * dipanggil tanpa syarat sebelum setiap pencatatan peminjaman (G-161 butir 3).
     * `$year` null = tahun berjalan menurut kalender WIB.
     */
    public function prepare(?int $year = null): void
    {
        $year ??= $this->recordingYear();

        $exists = InterTenantTransferCounter::query()->where('year', $year)->exists();

        if (! $exists) {
            $this->insertCounterRow($year);
        }
    }

    /**
     * Catat peminjaman yang BARU dibuat: induk Pinjam + langkah Diajukan dan Berjalan.
     * Dipanggil `AssetLoanRecorder` di dalam transaksinya, sesudah baris peminjaman dibuat
     * dan sebelum `is_on_loan` dinyalakan. Kegagalan di sini MENGGAGALKAN pencatatan (satu
     * transaksi, ADR-0012 butir 8). `null` bila Peminjam bukan Internal.
     *
     * @throws InterTenantTransferException
     */
    public function recordLoanOpened(Asset $asset, AssetLoan $loan, Borrower $borrower, User $by): ?InterTenantTransfer
    {
        if ($borrower->internal_tenant_id === null) {
            return null;
        }

        $this->assertInTransaction();

        $now = now();

        return $this->createRow($asset, $loan, $borrower, InterTenantTransferStatus::Berjalan, $by->id, false, [
            [InterTenantTransferStatus::Diajukan, $by->id, $now],
            [InterTenantTransferStatus::Berjalan, $by->id, $now],
        ]);
    }

    /**
     * Catat pengembalian: langkah Dikembalikan + Selesai pada baris Buku peminjaman itu.
     * Dipanggil `AssetLoanReturner` di dalam transaksinya sesudah baris peminjaman diisi.
     *
     * TOLERAN dan TIDAK PERNAH menggagalkan pengembalian (G-86: kembali SELALU boleh,
     * G-161 butir 2): seluruh pekerjaan berjalan di savepoint sendiri, dan kegagalan
     * biasa dicatat sebagai peringatan lalu dijawab `null` (ketidakcocokan Buku dan
     * peminjaman nanti tampil sebagai "Tertahan", G-157). Satu-satunya yang dilempar
     * ulang: kegagalan proses basis data (deadlock/batas tunggu kunci), karena InnoDB
     * sudah membatalkan transaksi korban seluruhnya.
     *
     * Peminjaman tanpa baris Buku (dicatat sebelum Buku lahir) tetap dibuatkan barisnya,
     * lengkap dengan empat langkah dan `backfilled_at`; Diajukan dan Berjalan memakai waktu
     * dan pelaku pencatatan peminjaman aslinya. Baris yang sudah Selesai tidak disentuh.
     */
    public function recordLoanReturned(Asset $asset, AssetLoan $loan, Borrower $borrower, User $by): ?InterTenantTransfer
    {
        try {
            return DB::transaction(fn (): ?InterTenantTransfer => $this->closeLoan($asset, $loan, $borrower, $by));
        } catch (Throwable $e) {
            if (ConcurrencyFailure::detects($e)) {
                throw $e;
            }

            Log::warning('Buku Perpindahan Antar Tenant gagal dicatat saat pengembalian; pengembalian tetap berjalan.', [
                'loan_id' => $loan->id,
                'asset_id' => $asset->id,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Isi mundur satu peminjaman Internal (ADR-0012 butir 9, G-162) sebagai SATU transaksi,
     * dipakai perintah backfill dan test konkurensi. Hanya id yang dibaca DI LUAR transaksi
     * (untuk tahu aset mana yang dikunci); seluruh pembacaan lain terjadi di
     * {@see self::ensureForOpenLoan()} SESUDAH aset terkunci (G-123).
     */
    public function backfillLoan(string $loanId): ?InterTenantTransfer
    {
        $assetId = AssetLoan::query()->whereKey($loanId)->value('asset_id');

        if ($assetId === null) {
            return null;
        }

        return DB::transaction(fn (): ?InterTenantTransfer => $this->ensureForOpenLoan((string) $assetId, $loanId));
    }

    /**
     * Isi mundur satu peminjaman Internal yang masih terbuka: induk Pinjam Berjalan + langkah
     * Diajukan dan Berjalan dengan waktu dan pelaku pencatatan peminjaman aslinya,
     * `backfilled_at` terisi. Idempoten: baris yang sudah ada dikembalikan apa adanya
     * (`wasRecentlyCreated` false; true hanya untuk baris yang baru dibuat di sini). Wajib di
     * dalam transaksi pemanggil. Aset dikunci LEBIH DULU; baris peminjaman, "masih terbuka",
     * dan Peminjam (apakah Internal) dibaca ulang sesudahnya, dan `null` bila ternyata sudah
     * ditutup atau Peminjam bukan Internal. Urutan kunci: aset -> baris peminjaman -> penghitung.
     * Pemanggil tidak boleh membaca aset/peminjaman/Peminjam di transaksi yang sama sebelum
     * memanggil ini (snapshot REPEATABLE READ akan basi).
     *
     * @throws InterTenantTransferException
     */
    public function ensureForOpenLoan(string $assetId, string $loanId): ?InterTenantTransfer
    {
        $this->assertInTransaction();

        /** @var Asset $lockedAsset */
        $lockedAsset = Asset::query()->lockForUpdate()->findOrFail($assetId);

        /** @var AssetLoan|null $lockedLoan */
        $lockedLoan = AssetLoan::query()->whereKey($loanId)->lockForUpdate()->first();

        if ($lockedLoan === null || $lockedLoan->actual_return_date !== null) {
            return null;
        }

        $borrower = Borrower::query()->withTrashed()->find($lockedLoan->borrower_id);

        if ($borrower === null || $borrower->internal_tenant_id === null) {
            return null;
        }

        $existing = $this->lockExisting($lockedLoan);

        if ($existing !== null) {
            return $existing;
        }

        $opened = $lockedLoan->created_at ?? now();

        return $this->createRow(
            $lockedAsset,
            $lockedLoan,
            $borrower,
            InterTenantTransferStatus::Berjalan,
            $lockedLoan->created_by,
            true,
            [
                [InterTenantTransferStatus::Diajukan, $lockedLoan->created_by, $opened],
                [InterTenantTransferStatus::Berjalan, $lockedLoan->created_by, $opened],
            ],
        );
    }

    /**
     * Catat pengajuan hibah (langkah Diajukan, BA draft). Aset asal TIDAK disentuh. Dipanggil
     * `InterTenantGrantor::request()` di dalam transaksinya, SESUDAH aset terkunci dan larangan
     * diperiksa; urutan kunci: aset -> status -> penghitung -> INSERT Buku -> langkah. Pelanggaran
     * UNIQUE `open_grant_asset_id` (hibah aktif kedua; lapis terakhir) dipetakan ke
     * `grant_already_open`, pelanggaran unik lain dilempar ulang.
     *
     * @throws InterTenantGrantException
     * @throws InterTenantTransferException
     */
    public function recordGrantRequested(Asset $locked, Tenant $target, User $by): InterTenantTransfer
    {
        $this->assertInTransaction();

        $locked->loadMissing(['item', 'location']);

        $transfer = new InterTenantTransfer([
            'transfer_number' => $this->nextNumber(),
            'type' => InterTenantTransferType::Hibah,
            'status' => InterTenantTransferStatus::Diajukan,
            'from_tenant_id' => $this->context->id(),
            'to_tenant_id' => $target->id,
            'from_asset_id' => $locked->id,
            'from_asset_number' => $locked->asset_number,
            'from_room_text' => $this->describeRoom($locked),
            'item_description' => $this->describeItem($locked),
            'ba_status' => GrantBaStatus::Draft,
            'created_by' => $by->id,
        ]);

        try {
            $transfer->save();
        } catch (UniqueConstraintViolationException $e) {
            if (self::isOpenGrantUniqueViolation($e)) {
                throw InterTenantGrantException::grantAlreadyOpen($locked->id);
            }

            throw $e;
        }

        $this->insertGrantStep($transfer, InterTenantTransferStatus::Diajukan, $by->id, now());

        return $transfer;
    }

    /**
     * Catat BA final: potret nilai dari aset asal (keadaan SAAT INI, dibaca dari baris terkunci),
     * langkah Ditutup di Asal, lalu baris Buku diperbarui (status, BA final, ruangan dan uraian
     * diperbarui ke keadaan saat itu). Pemasangan status Dihibahkan pada aset BUKAN di sini
     * (`AssetStatusChanger`, dipanggil Grantor sesudahnya). Baris Buku dan aset sudah terkunci
     * pemanggil; status Buku dibaca ulang dari baris terkunci itu.
     *
     * @throws InterTenantGrantException
     */
    public function recordGrantClosedAtOrigin(InterTenantTransfer $locked, Asset $lockedAsset, string $baNumber, string $documentPath, User $by): InterTenantTransfer
    {
        $this->assertInTransaction();
        $this->assertGrantTransition($locked, InterTenantTransferStatus::DitutupDiAsal);

        $lockedAsset->loadMissing(['item', 'location']);

        try {
            (new InterTenantGrantValuation([
                'inter_tenant_transfer_id' => $locked->id,
                'from_tenant_id' => $locked->from_tenant_id,
                'to_tenant_id' => $locked->to_tenant_id,
                'purchase_price' => $lockedAsset->purchase_price,
                'other_costs' => $lockedAsset->other_costs,
                'acquisition_value' => $lockedAsset->acquisition_value,
                'acquired_day' => $lockedAsset->acquired_day,
                'acquired_month' => $lockedAsset->acquired_month,
                'acquired_year' => $lockedAsset->acquired_year,
                'useful_life_years' => $lockedAsset->useful_life_years,
                'tax_group' => $lockedAsset->tax_group?->value,
                'book_value_accounting' => $lockedAsset->book_value_accounting,
                'book_value_tax' => $lockedAsset->book_value_tax,
            ]))->save();
        } catch (UniqueConstraintViolationException) {
            throw InterTenantGrantException::alreadyClosed($locked->id);
        }

        $this->insertGrantStep($locked, InterTenantTransferStatus::DitutupDiAsal, $by->id, now());

        $roomText = $this->describeRoom($lockedAsset);
        $itemText = $this->describeItem($lockedAsset);

        InterTenantTransfer::unlocking(
            ['status', 'ba_number', 'ba_status', 'document_path', 'from_room_text', 'item_description'],
            function () use ($locked, $baNumber, $documentPath, $roomText, $itemText): void {
                $locked->status = InterTenantTransferStatus::DitutupDiAsal;
                $locked->ba_number = $baNumber;
                $locked->ba_status = GrantBaStatus::Final;
                $locked->document_path = $documentPath;
                $locked->from_room_text = $roomText;
                $locked->item_description = $itemText;
                $locked->save();
            },
        );

        return $locked;
    }

    /**
     * Catat pembatalan hibah (hanya selama Diajukan): langkah Dibatalkan, status akhir, dan alasan.
     * Kondisi "Dalam Proses" lepas sendiri (rumus turunan dari status). Baris Buku sudah terkunci pemanggil.
     *
     * @throws InterTenantGrantException
     */
    public function recordGrantCancelled(InterTenantTransfer $locked, string $reason, User $by): InterTenantTransfer
    {
        $this->assertInTransaction();
        $this->assertGrantTransition($locked, InterTenantTransferStatus::Dibatalkan);

        $this->insertGrantStep($locked, InterTenantTransferStatus::Dibatalkan, $by->id, now());

        InterTenantTransfer::unlocking(['status', 'cancel_reason'], function () use ($locked, $reason): void {
            $locked->status = InterTenantTransferStatus::Dibatalkan;
            $locked->cancel_reason = $reason;
            $locked->save();
        });

        return $locked;
    }

    /**
     * Tautkan draft penerima ke catatan Buku (sisi TUJUAN, tombol Terima): `to_draft_id` terisi, sehingga
     * baris menjadi Tertahan sampai draft difinalkan atau dibuang (G-171 butir 6). Baris Buku sudah
     * terkunci pemanggil dan status dibaca dari baris terkunci itu. Idempoten bila sudah menunjuk draft ini.
     *
     * @throws InterTenantGrantException
     */
    public function recordGrantDraftOpened(InterTenantTransfer $locked, AssetDraft $draft): InterTenantTransfer
    {
        $this->assertInTransaction();
        $this->assertAwaitingReceipt($locked);

        if ($locked->to_draft_id === $draft->id) {
            return $locked;
        }

        InterTenantTransfer::unlocking(['to_draft_id'], function () use ($locked, $draft): void {
            $locked->to_draft_id = $draft->id;
            $locked->save();
        });

        return $locked;
    }

    /**
     * Kosongkan `to_draft_id` saat draft penerima DIBUANG tanpa difinalkan (sisi TUJUAN), supaya baris
     * tidak Tertahan selamanya (utang PR-2, G-176 butir 9e). Tidak menulis apa pun bila sudah kosong atau
     * bila Buku sudah bukan Ditutup di Asal (draft yang tersisa tidak lagi menjadi hak Buku itu).
     */
    public function recordGrantDraftDiscarded(InterTenantTransfer $locked): InterTenantTransfer
    {
        $this->assertInTransaction();

        if ($locked->to_draft_id === null || $locked->status !== InterTenantTransferStatus::DitutupDiAsal) {
            return $locked;
        }

        InterTenantTransfer::unlocking(['to_draft_id'], function () use ($locked): void {
            $locked->to_draft_id = null;
            $locked->save();
        });

        return $locked;
    }

    /**
     * Catat penerimaan hibah (sisi TUJUAN): langkah `terbit_di_tujuan` + `selesai` ditulis BERPASANGAN
     * (cap waktu sama; status `terbit_di_tujuan` tidak pernah disimpan sebagai status induk, G-176 butir 9e),
     * lalu induk -> `selesai` dengan `to_asset_id`, `to_asset_number`, `to_room_text` (cuplikan ruangan aset
     * baru) dan `to_draft_id` dikosongkan. Dipanggil `AssetFinalizer` di dalam transaksi finalisasi yang sama
     * dengan INSERT aset baru dan DELETE draft; baris Buku sudah terkunci pemanggil. Aset baru harus milik
     * tenant tujuan = tenant aktif (S2). UNIQUE `to_asset_id` dan UNIQUE langkah (lapis terakhir) dipetakan ke
     * `grant_already_received`, bukan 500.
     *
     * @throws InterTenantGrantException
     * @throws InterTenantTransferException
     */
    public function recordGrantReceived(InterTenantTransfer $locked, Asset $newAsset, string $actorId): InterTenantTransfer
    {
        $this->assertInTransaction();
        $this->assertAwaitingReceipt($locked);

        if ($newAsset->tenant_id !== $locked->to_tenant_id || $locked->to_tenant_id !== $this->context->id()) {
            throw InterTenantTransferException::grantRuleViolated('aset hasil hibah harus milik tenant tujuan, yang juga tenant aktif');
        }

        $newAsset->loadMissing('location');
        $roomText = $this->describeRoom($newAsset);
        $now = now();

        try {
            $this->insertStep($locked, InterTenantTransferStatus::TerbitDiTujuan, $actorId, $now);
            $this->insertStep($locked, InterTenantTransferStatus::Selesai, $actorId, $now);

            InterTenantTransfer::unlocking(
                ['status', 'to_asset_id', 'to_asset_number', 'to_room_text', 'to_draft_id'],
                function () use ($locked, $newAsset, $roomText): void {
                    $locked->status = InterTenantTransferStatus::Selesai;
                    $locked->to_asset_id = $newAsset->id;
                    $locked->to_asset_number = $newAsset->asset_number;
                    $locked->to_room_text = $roomText;
                    $locked->to_draft_id = null;
                    $locked->save();
                },
            );
        } catch (UniqueConstraintViolationException $e) {
            if (self::isStepUniqueViolation($e) || self::isToAssetUniqueViolation($e)) {
                throw InterTenantGrantException::alreadyReceived($locked->id);
            }

            throw $e;
        }

        return $locked;
    }

    /**
     * Hibah harus Ditutup di Asal dan belum diterima.
     *
     * @throws InterTenantGrantException
     */
    public function assertAwaitingReceipt(InterTenantTransfer $locked): void
    {
        if ($locked->type !== InterTenantTransferType::Hibah) {
            throw InterTenantGrantException::notAGrant($locked->id);
        }

        if ($locked->to_tenant_id !== $this->context->id()) {
            throw InterTenantGrantException::notDestinationTenant($locked->id);
        }

        if ($locked->status === InterTenantTransferStatus::DitutupDiAsal) {
            return;
        }

        throw $locked->status === InterTenantTransferStatus::Selesai
            ? InterTenantGrantException::alreadyReceived($locked->id)
            : InterTenantGrantException::notAwaitingReceipt($locked->id);
    }

    /**
     * Apakah pelanggaran unik ini milik UNIQUE (catatan, langkah). MySQL menyebut
     * `inter_tenant_transfer_steps.itt_steps_transfer_step_unique`; SQLite menyebut kolom-kolomnya.
     */
    public static function isStepUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'itt_steps_transfer_step_unique') || str_contains($message, 'inter_tenant_transfer_steps.inter_tenant_transfer_id');
    }

    /**
     * Apakah pelanggaran unik ini milik UNIQUE `to_asset_id`. MySQL menyebut
     * `inter_tenant_transfers.itt_to_asset_id_unique`; SQLite menyebut `inter_tenant_transfers.to_asset_id`.
     */
    public static function isToAssetUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'inter_tenant_transfers.itt_to_asset_id_unique') || str_contains($message, 'inter_tenant_transfers.to_asset_id');
    }

    /**
     * Peta transisi dipetakan ke konflik yang dapat ditampilkan, bukan galat pemrograman.
     *
     * @throws InterTenantGrantException
     */
    protected function assertGrantTransition(InterTenantTransfer $locked, InterTenantTransferStatus $to): void
    {
        if ($locked->type !== InterTenantTransferType::Hibah) {
            throw InterTenantGrantException::notAGrant($locked->id);
        }

        if (in_array($to, $locked->status->allowedNext(InterTenantTransferType::Hibah), true)) {
            return;
        }

        throw $locked->status === InterTenantTransferStatus::Dibatalkan
            ? InterTenantGrantException::alreadyCancelled($locked->id)
            : InterTenantGrantException::alreadyClosed($locked->id);
    }

    /**
     * Langkah Hibah sisi asal; pelanggaran UNIQUE (catatan, langkah) dipetakan ke konflik.
     *
     * @throws InterTenantGrantException
     */
    protected function insertGrantStep(InterTenantTransfer $transfer, InterTenantTransferStatus $step, string $actorId, CarbonInterface $occurredAt): void
    {
        try {
            $this->insertStep($transfer, $step, $actorId, $occurredAt);
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), 'itt_steps_transfer_step_unique') && ! str_contains($e->getMessage(), 'inter_tenant_transfer_steps.inter_tenant_transfer_id')) {
                throw $e;
            }

            throw $step === InterTenantTransferStatus::Dibatalkan
                ? InterTenantGrantException::alreadyCancelled($transfer->id)
                : InterTenantGrantException::alreadyClosed($transfer->id);
        }
    }

    /**
     * Apakah pelanggaran unik ini milik UNIQUE kolom turunan `open_grant_asset_id`. MySQL menyebut
     * `inter_tenant_transfers.itt_open_grant_asset_unique`; SQLite menyebut
     * `inter_tenant_transfers.open_grant_asset_id`.
     */
    public static function isOpenGrantUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'inter_tenant_transfers.itt_open_grant_asset_unique')
            || str_contains($message, 'inter_tenant_transfers.open_grant_asset_id');
    }

    /**
     * Isi pekerjaan {@see self::recordLoanReturned()} di dalam savepoint-nya.
     */
    protected function closeLoan(Asset $asset, AssetLoan $loan, Borrower $borrower, User $by): ?InterTenantTransfer
    {
        $transfer = $this->lockExisting($loan);

        if ($transfer === null) {
            if ($borrower->internal_tenant_id === null) {
                return null;
            }

            $opened = $loan->created_at ?? now();
            $now = now();

            return $this->createRow($asset, $loan, $borrower, InterTenantTransferStatus::Selesai, $loan->created_by, true, [
                [InterTenantTransferStatus::Diajukan, $loan->created_by, $opened],
                [InterTenantTransferStatus::Berjalan, $loan->created_by, $opened],
                [InterTenantTransferStatus::Dikembalikan, $by->id, $now],
                [InterTenantTransferStatus::Selesai, $by->id, $now],
            ]);
        }

        if ($transfer->type !== InterTenantTransferType::Pinjam) {
            throw InterTenantTransferException::notALoanRow();
        }

        $now = now();
        $missing = array_values(array_filter(
            self::PINJAM_STEPS,
            fn (InterTenantTransferStatus $step): bool => $step->pinjamRank() > $transfer->status->pinjamRank(),
        ));

        if ($missing === []) {
            return $transfer;
        }

        foreach ($missing as $step) {
            $this->insertStep($transfer, $step, $by->id, $now);
        }

        InterTenantTransfer::unlocking(['status'], function () use ($transfer): void {
            $transfer->status = InterTenantTransferStatus::Selesai;
            $transfer->save();
        });

        return $transfer;
    }

    /**
     * Baris Buku peminjaman ini, dikunci eksklusif lewat kunci utama. Dibaca lebih dulu
     * TANPA kunci (aset sudah terkunci pemanggil), karena kunci pada indeks UNIQUE
     * `asset_loan_id` untuk baris yang belum ada menjadi kunci rentang yang menahan
     * sisipan peminjaman lain (G-123, M14c).
     */
    protected function lockExisting(AssetLoan $loan): ?InterTenantTransfer
    {
        $id = InterTenantTransfer::query()->where('asset_loan_id', $loan->getKey())->value('id');

        if ($id === null) {
            return null;
        }

        return InterTenantTransfer::query()->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * Buat induk + langkahnya. Penghitung dikunci lebih dulu; pelanggaran UNIQUE
     * `asset_loan_id` dipetakan ke `already_recorded`, pelanggaran unik lain dilempar ulang.
     *
     * @param  list<array{0: InterTenantTransferStatus, 1: string, 2: CarbonInterface}>  $steps
     *
     * @throws InterTenantTransferException
     */
    protected function createRow(
        Asset $asset,
        AssetLoan $loan,
        Borrower $borrower,
        InterTenantTransferStatus $finalStatus,
        string $createdBy,
        bool $backfilled,
        array $steps,
    ): InterTenantTransfer {
        $asset->loadMissing(['item', 'location']);

        $transfer = new InterTenantTransfer([
            'transfer_number' => $this->nextNumber(),
            'type' => InterTenantTransferType::Pinjam,
            'status' => $finalStatus,
            'from_tenant_id' => $this->context->id(),
            'to_tenant_id' => (string) $borrower->internal_tenant_id,
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $loan->id,
            'from_asset_number' => $asset->asset_number,
            'from_room_text' => $this->describeRoom($asset),
            'to_room_text' => null,
            'item_description' => $this->describeItem($asset),
            'created_by' => $createdBy,
            'backfilled_at' => $backfilled ? now() : null,
        ]);

        try {
            $transfer->save();
        } catch (UniqueConstraintViolationException $e) {
            if (self::isLoanUniqueViolation($e)) {
                throw InterTenantTransferException::alreadyRecorded($loan->id);
            }

            throw $e;
        }

        foreach ($steps as [$step, $actorId, $occurredAt]) {
            $this->insertStep($transfer, $step, $actorId, $occurredAt);
        }

        return $transfer;
    }

    protected function insertStep(InterTenantTransfer $transfer, InterTenantTransferStatus $step, string $actorId, CarbonInterface $occurredAt): void
    {
        (new InterTenantTransferStep([
            'inter_tenant_transfer_id' => $transfer->id,
            'from_tenant_id' => $transfer->from_tenant_id,
            'to_tenant_id' => $transfer->to_tenant_id,
            'step' => $step,
            'actor_id' => $actorId,
            'occurred_at' => $occurredAt,
        ]))->save();
    }

    /**
     * Apakah pelanggaran unik ini milik UNIQUE `asset_loan_id`. MySQL menyebut
     * `inter_tenant_transfers.itt_asset_loan_id_unique`; SQLite menyebut
     * `inter_tenant_transfers.asset_loan_id`. Pelanggaran unik lain (mis. nomor) tidak
     * boleh disamarkan.
     */
    public static function isLoanUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'inter_tenant_transfers.itt_asset_loan_id_unique')
            || str_contains($message, 'inter_tenant_transfers.asset_loan_id');
    }

    /**
     * Teks ruangan saat kejadian: "{nomor ruangan} · {nama}", atau hanya nama bila ruangan
     * belum bernomor (tanpa " · " di depan).
     */
    protected function describeRoom(Asset $asset): string
    {
        $room = $asset->location;
        $name = $room->name;

        return $room->room_number === null || $room->room_number === '' ? $name : "{$room->room_number} · {$name}";
    }

    /**
     * Nama Jenis Barang, ditambah `name_note` dalam kurung bila ada; dipotong 255.
     */
    protected function describeItem(Asset $asset): string
    {
        $name = $asset->item->name;
        $note = $asset->name_note === null ? '' : trim($asset->name_note);

        return Str::limit($note === '' ? $name : "{$name} ({$note})", 255, '');
    }

    /**
     * Nomor perpindahan berikutnya milik tenant aktif untuk tahun pencatatan. Wajib di
     * dalam transaksi.
     */
    protected function nextNumber(): string
    {
        $year = $this->recordingYear();
        $counter = $this->lockCounter($year);

        $counter->last_number++;
        $counter->save();

        return sprintf('%s-BP-%d-%04d', $this->context->tenant()->code, $year, $counter->last_number);
    }

    /**
     * Tahun pencatatan = tahun hari ini menurut kalender WIB (G-153), bukan `loan_date`.
     */
    protected function recordingYear(): int
    {
        return FiscalCalendar::now()->year;
    }

    /**
     * Ambil baris penghitung dengan `FOR UPDATE`. Kunci diambil lebih dulu; hanya bila
     * baris belum ada (jalur cadangan) baris dibuat lalu dikunci ulang.
     */
    protected function lockCounter(int $year): InterTenantTransferCounter
    {
        $counter = InterTenantTransferCounter::query()->where('year', $year)->lockForUpdate()->first();

        if ($counter !== null) {
            return $counter;
        }

        $this->insertCounterRow($year);

        return InterTenantTransferCounter::query()->where('year', $year)->lockForUpdate()->firstOrFail();
    }

    /**
     * Buat baris penghitung lewat INSERT IGNORE: dua pemanggil pertama yang berlomba tidak
     * boleh saling menjatuhkan lewat pelanggaran UNIQUE. Id dibuat di sini karena insert
     * massal melewati event `creating`.
     */
    protected function insertCounterRow(int $year): void
    {
        InterTenantTransferCounter::query()->withoutGlobalScopes()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->context->id(),
            'year' => $year,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @throws InterTenantTransferException
     */
    protected function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw InterTenantTransferException::notInTransaction();
        }
    }
}
