<?php

namespace App\Support\Maintenance;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\IntervalDefinitionException;
use App\Exceptions\MaintenanceRecordException;
use App\Exceptions\MaintenanceScheduleException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterStatus;
use App\Models\User;
use App\Support\Assets\FiscalCalendar;
use App\Support\Scheduling\DueDateCalculator;
use App\Support\Transfers\InterTenantGrantor;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis definisi Jadwal Pemeliharaan (DD-47, BR-169, FR-12
 * Jalur A, checkpoint 6.2a): buat-atau-ubah dalam satu `save()`, termasuk
 * menonaktifkan lewat `is_active`. Tidak ada hapus; "tandai terpelihara"
 * milik 6.3. `next_due_at` dan `last_maintained_at` hanya ditulis di dalam
 * {@see AssetMaintenanceSchedule::unlocking()}.
 *
 * Urutan kunci (sama dengan `ChildItemEditor` dan `AssetStatusChanger`): baris
 * aset (`lockForUpdate`), status dibaca dari baris terkunci itu, lalu baris
 * jadwal. Baris jadwal dicari TANPA kunci (`value('id')`) dan baru dikunci lewat
 * kunci utama bila ada: `where('asset_id')->lockForUpdate()` pada baris yang belum
 * ada memasang gap lock di UNIQUE `ams_asset_unique`, dan dua pembuat untuk aset
 * BERBEDA (kunci aset hanya menyerialkan aset yang SAMA) bisa saling deadlock
 * (1213; pelajaran sekelas M14c: baca tanpa kunci rentang, kunci lewat kunci
 * utama, M63). Kunci aset menyerialkan dua pembuat untuk aset yang sama; UNIQUE
 * tetap lapis terakhir (konflik 409-setara, {@see MaintenanceScheduleException::conflict()}),
 * ditangkap DI LUAR transaksi.
 *
 * Arti `PUT` (kontrak untuk 6.3): kunci yang TIDAK dikirim = tidak berubah
 * (`is_active`, `last_maintained_at`); `null` yang dikirim eksplisit pada
 * `last_maintained_at` = dikosongkan.
 *
 * Aturan: interval lewat mesin bersama {@see DueDateCalculator::normalizeDefinition()}
 * (G-210); `next_due_at` wajib dan di rentang 2000..2099; `last_maintained_at`
 * opsional dan tidak melewati hari ini WIB (string `Y-m-d`, bukan cast `date`);
 * jangkar diturunkan dari `next_due_at` bila tanggal atau jenis berubah
 * ({@see DueDateCalculator::rederiveAnchor()}), dengan periode terakhir =
 * `next_due_at` tersimpan bila hanya jenis yang berubah. Aset berstatus milik
 * proses menolak penulisan. PO aktif TIDAK menghalangi dan jadwal tidak
 * berubah otomatis saat status aset berubah, KECUALI hibah: BA final menonaktifkan jadwal aset asal
 * lewat {@see self::deactivateForGrant()} (G-227, 6.2d). Jadwal maju karena pekerjaan lewat DUA jalan sah, keduanya
 * berinti {@see self::advanceLocked()}: pencatatan pemeliharaan internal {@see self::applyMaintenance()} (6.3a) dan
 * PO yang Ditutup dengan kotak "Perbarui jadwal aset PO ini" {@see self::applyVendorCompletion()} (6.11e, Q-G4 = C).
 * Keadaan jatuh tempo tidak dihitung di sini (rumus satu sumber di 6.4).
 */
class MaintenanceScheduleEditor
{
    /** Alasan jadwal tidak dimajukan karena pekerjaan vendor ({@see self::vendorCompletionBlockingReason()}, 6.11e). */
    public const SKIP_NO_ACTIVE_SCHEDULE = 'no_active_schedule';

    public const SKIP_UNREPAIRABLE = 'unrepairable';

    public const SKIP_OLDER_THAN_LAST = 'older_than_last';

    public const SKIP_SCHEDULE_UNREACHABLE = 'schedule_unreachable';

    public const SKIP_ASSET_LOCKED = 'asset_locked';

    public function __construct(protected DueDateCalculator $calculator) {}

    /**
     * @param  array<string, mixed>  $data  `validated()` SaveMaintenanceScheduleRequest
     *
     * @throws MaintenanceScheduleException
     */
    public function save(Asset $asset, array $data, User $by): AssetMaintenanceSchedule
    {
        // Masukan murni diperiksa sebelum kunci apa pun diambil.
        [$type, $value, $basis] = $this->definition($data['interval_type'] ?? null, $data['interval_value'] ?? null, $data['interval_basis'] ?? null);
        $due = $this->requiredDate($data['next_due_at'] ?? null, 'next_due_at');
        $lastSent = array_key_exists('last_maintained_at', $data);
        $last = $this->lastMaintained($data['last_maintained_at'] ?? null);

        try {
            return DB::transaction(function () use ($asset, $data, $by, $type, $value, $basis, $due, $last, $lastSent): AssetMaintenanceSchedule {
                $locked = Asset::query()->lockForUpdate()->findOrFail($asset->id);
                $status = MasterStatus::withTrashed()->findOrFail($locked->master_status_id);

                // Tanpa kunci rentang pada UNIQUE `asset_id` (gap lock): baca id, lalu kunci lewat kunci utama.
                $scheduleId = AssetMaintenanceSchedule::query()->where('asset_id', $locked->id)->value('id');
                $schedule = $scheduleId === null ? null : AssetMaintenanceSchedule::query()->lockForUpdate()->whereKey($scheduleId)->firstOrFail();

                if ($status->isOwnedByProcess()) {
                    // Keputusan pemilik 25 Okt 2026: jadwal pada aset milik proses BOLEH dinonaktifkan, dan hanya itu.
                    if ($schedule === null || ! array_key_exists('is_active', $data) || (bool) $data['is_active']) {
                        throw MaintenanceScheduleException::assetLocked($status->name);
                    }

                    if ($schedule->is_active) {
                        $schedule->is_active = false;
                        $schedule->updated_by = $by->id;
                        $schedule->save();
                    }

                    return $schedule;
                }

                $this->assertDueAfterLast($due, $lastSent ? $last : $schedule?->last_maintained_at);

                if ($schedule === null) {
                    $anchor = $this->calculator->rederiveAnchor($type, $due, null, true);

                    return AssetMaintenanceSchedule::unlocking(['next_due_at', 'last_maintained_at'], fn (): AssetMaintenanceSchedule => AssetMaintenanceSchedule::create([
                        'asset_id' => $locked->id,
                        'interval_type' => $type,
                        'interval_value' => $value,
                        'interval_basis' => $basis,
                        'anchor_day' => $anchor['day'],
                        'anchor_month' => $anchor['month'],
                        'last_maintained_at' => $last?->toDateString(),
                        'next_due_at' => $due->toDateString(),
                        'is_active' => (bool) ($data['is_active'] ?? true),
                        'created_by' => $by->id,
                        'updated_by' => $by->id,
                    ]));
                }

                $dueChanged = $due->toDateString() !== $schedule->next_due_at?->toDateString();
                $typeChanged = $type !== $schedule->interval_type;

                if ($dueChanged || $typeChanged) {
                    $anchor = $this->calculator->rederiveAnchor(
                        $type,
                        $dueChanged ? $due : FiscalCalendar::parseDate($schedule->next_due_at->toDateString()),
                        $schedule->anchor_day,
                        $dueChanged,
                    );
                    $schedule->anchor_day = $anchor['day'];
                    $schedule->anchor_month = $anchor['month'];
                }

                $schedule->interval_type = $type;
                $schedule->interval_value = $value;
                $schedule->interval_basis = $basis;
                $schedule->is_active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $schedule->is_active;
                $schedule->updated_by = $by->id;

                AssetMaintenanceSchedule::unlocking(['next_due_at', 'last_maintained_at'], function () use ($schedule, $due, $last, $lastSent): void {
                    $schedule->next_due_at = $due;
                    if ($lastSent) {
                        $schedule->last_maintained_at = $last;
                    }

                    $schedule->save();
                });

                return $schedule;
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! self::isAssetUniqueViolation($e)) {
                throw $e;
            }

            throw MaintenanceScheduleException::conflict();
        }
    }

    /**
     * Menonaktifkan jadwal aset yang BARU SAJA berstatus Dihibahkan (keputusan pemilik 25 Okt 2026,
     * G-227; checkpoint 6.2d; ADR-0012 Klarifikasi b). Satu-satunya pemanggil adalah
     * {@see InterTenantGrantor::closeAtOrigin()}, SESUDAH
     * `AssetStatusChanger::markGrantedInterTenant()` dan di transaksi yang sama; metode ini tidak
     * membuka transaksi sendiri dan menolak dipanggil di luarnya.
     *
     * Tanpa pemeriksaan kapabilitas (G-222 butir 1 tidak bersyarat; unggah BA final sudah dijaga
     * kapabilitasnya sendiri). Hanya `is_active` dan `updated_by` yang berubah; kolom tanggal dan
     * interval tidak disentuh (tanpa {@see AssetMaintenanceSchedule::unlocking()}). Idempoten: jadwal
     * yang tidak ada atau sudah nonaktif tidak ditulis ulang. Tidak ada pemulihan saat hibah batal:
     * pembatalan hanya mungkin sebelum BA final (G-92).
     *
     * Urutan kunci: aset dikunci ulang (transaksi yang sama, tanpa tunggu baru), status dibaca dari
     * baris terkunci itu, id jadwal dicari TANPA kunci, lalu dikunci lewat kunci utama (bukan
     * `where('asset_id')->lockForUpdate()`: gap lock pada UNIQUE, pelajaran M63). Pencarian tanpa kunci
     * aman karena pernyataan pertama transaksi hibah adalah kunci aset dan tidak ada bacaan tanpa kunci
     * sebelumnya (snapshot InnoDB dibentuk pada bacaan tanpa kunci pertama). Jangan menambah bacaan tanpa
     * kunci sebelum kunci aset, dan jangan memanggil closeAtOrigin di dalam transaksi luar yang sudah membaca.
     *
     * @param  Asset  $lockedAsset  aset yang sudah dikunci pemanggil di transaksi ini
     * @return bool true bila jadwal dinonaktifkan; false bila tidak ada jadwal atau sudah nonaktif
     *
     * @throws \LogicException di luar transaksi, atau aset belum berstatus Dihibahkan
     */
    public function deactivateForGrant(Asset $lockedAsset, User $by): bool
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Penonaktifan jadwal karena hibah wajib dipanggil di dalam transaksi hibah.');
        }

        $asset = Asset::query()->lockForUpdate()->findOrFail($lockedAsset->id);
        $status = MasterStatus::withTrashed()->findOrFail($asset->master_status_id);

        if (! $status->is_system || $status->code !== MasterStatus::CODE_GRANTED) {
            throw new \LogicException('Jadwal hanya dinonaktifkan karena hibah setelah aset berstatus Dihibahkan.');
        }

        // Tanpa kunci rentang pada UNIQUE `asset_id` (gap lock): baca id, lalu kunci lewat kunci utama.
        $scheduleId = AssetMaintenanceSchedule::query()->where('asset_id', $asset->id)->value('id');

        if ($scheduleId === null) {
            return false;
        }

        $schedule = AssetMaintenanceSchedule::query()->lockForUpdate()->whereKey($scheduleId)->firstOrFail();

        if (! $schedule->is_active) {
            return false;
        }

        $schedule->is_active = false;
        $schedule->updated_by = $by->id;
        $schedule->save();

        return true;
    }

    /**
     * Memajukan jadwal aset karena satu pemeliharaan dicatat (checkpoint 6.3a, kotak "Perbarui jadwal",
     * K2). Satu-satunya pemanggil adalah {@see MaintenanceRecorder::record()}, di transaksi yang sama
     * dan SEBELUM baris catatan disisipkan; metode ini menolak dipanggil di luar transaksi.
     *
     * Aturan: jadwal harus ada dan aktif (`no_active_schedule`); `$expectedNextDueAt` harus sama
     * dengan `next_due_at` TERKUNCI (`schedule_changed`: jadwal diubah pihak lain sejak dialog dibuka);
     * tanggal catat tidak boleh lebih awal dari `last_maintained_at` tersimpan (`older_than_last`, G-223).
     * Rumus HANYA lewat {@see DueDateCalculator::nextAfter()} (G-216): basis `paid` memakai tanggal
     * catat sebagai tanggal bayar (G-224 f); basis `due` memakai periode = `next_due_at` tersimpan,
     * jangkar tidak berubah dan tidak dirantai, lalu mengejar sampai setelah tanggal catat (K4).
     * Jenis `once` (K3 B'): `last_maintained_at` = tanggal catat, `next_due_at` = null, `is_active` =
     * false, sehingga tidak pernah ada jadwal aktif ber-tenggat null. `last_maintained_at` dan
     * `next_due_at` ditulis di dalam {@see AssetMaintenanceSchedule::unlocking()}; interval, jangkar,
     * dan basis tidak disentuh.
     *
     * Urutan kunci sama dengan {@see self::save()}: aset (`lockForUpdate`, kunci ulang tanpa tunggu
     * baru), status dari baris terkunci, id jadwal dicari TANPA kunci lalu dikunci lewat kunci utama
     * (bukan `where('asset_id')->lockForUpdate()`: gap lock, M63). Aman karena pernyataan pertama
     * transaksi pencatat adalah kunci aset dan tidak ada bacaan tanpa kunci sebelumnya (snapshot InnoDB,
     * M66b): jangan menambah bacaan tanpa kunci sebelum kunci aset.
     *
     * @param  Asset  $lockedAsset  aset yang sudah dikunci pemanggil di transaksi ini
     * @param  string  $date  `Y-m-d`, sudah divalidasi pemanggil (rentang, tidak melewati hari ini)
     * @param  string|null  $expectedNextDueAt  `Y-m-d` yang dilihat pengguna saat membuka dialog
     *
     * @throws MaintenanceRecordException
     * @throws \LogicException di luar transaksi
     */
    public function applyMaintenance(Asset $lockedAsset, string $date, ?string $expectedNextDueAt, User $by): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Pembaruan jadwal karena pemeliharaan wajib dipanggil di dalam transaksi pencatat.');
        }

        $asset = Asset::query()->lockForUpdate()->findOrFail($lockedAsset->id);
        $status = MasterStatus::withTrashed()->findOrFail($asset->master_status_id);

        if ($status->isOwnedByProcess()) {
            throw MaintenanceRecordException::assetLocked($asset->id, $status->name);
        }

        // Tanpa kunci rentang pada UNIQUE `asset_id` (gap lock): baca id, lalu kunci lewat kunci utama.
        $scheduleId = AssetMaintenanceSchedule::query()->where('asset_id', $asset->id)->value('id');
        $schedule = $scheduleId === null ? null : AssetMaintenanceSchedule::query()->lockForUpdate()->whereKey($scheduleId)->firstOrFail();

        if ($schedule === null || ! $schedule->is_active) {
            throw MaintenanceRecordException::noActiveSchedule($asset->id);
        }

        $storedNext = $schedule->next_due_at?->toDateString();

        if ($expectedNextDueAt === null || $expectedNextDueAt !== $storedNext) {
            throw MaintenanceRecordException::scheduleChanged($asset->id, $expectedNextDueAt, $storedNext);
        }

        $storedLast = $schedule->last_maintained_at?->toDateString();

        if ($storedLast !== null && $date < $storedLast) {
            throw MaintenanceRecordException::olderThanLast($asset->id);
        }

        if (! $this->advanceLocked($schedule, $date, $by)) {
            throw MaintenanceRecordException::scheduleUnreachable($asset->id);
        }
    }

    /**
     * Memajukan jadwal satu aset karena pekerjaan vendor selesai, saat PO Ditutup dengan kotak "Perbarui jadwal aset PO ini"
     * (checkpoint 6.11e, Q-G4 = C, Q-I1 sampai Q-I6). Satu-satunya pemanggil adalah {@see VendorCompletionScheduleAdvancer}, di
     * dalam transaksi Ditutup; menolak dipanggil di luar transaksi. Tanpa pemeriksaan kapabilitas: wewenangnya Unggah Konfirmasi
     * (Q-I6 = A), diperiksa di rute.
     *
     * Aset yang tidak boleh dimajukan DILEWATI (bukan pengecualian): hasilnya kode alasan
     * {@see self::vendorCompletionBlockingReason()}. Rumus dan tulisan sama dengan {@see self::applyMaintenance()} lewat
     * {@see self::advanceLocked()}.
     *
     * Urutan kunci sama dengan {@see self::applyMaintenance()}: aset (kunci ulang, sudah dipegang transaksi Ditutup), status tanpa
     * kunci, id jadwal TANPA kunci lalu dikunci lewat kunci utama (M63). Jangan menambah bacaan tanpa kunci sebelum kunci aset di
     * transaksi pemanggil (M66b).
     *
     * @param  Asset  $lockedAsset  aset yang sudah dikunci pemanggil di transaksi ini
     * @param  string  $date  `Y-m-d` tanggal selesai vendor menurut WIB
     * @param  bool  $unrepairable  baris kerja vendor ditandai "Tidak dapat diperbaiki"
     * @return array{reason: string|null, previous: string|null} `reason` null bila dimajukan, selain itu salah satu `SKIP_*`; `previous` = `next_due_at` baris jadwal TERKUNCI sebelum tulisan (null bila tidak ada jadwal atau tenggat), dipakai pemanggil untuk mencocokkan yang dibekukan dialog (Q-I5 = A)
     *
     * @throws \LogicException di luar transaksi
     */
    public function applyVendorCompletion(Asset $lockedAsset, string $date, User $by, bool $unrepairable): array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Pembaruan jadwal karena pekerjaan vendor wajib dipanggil di dalam transaksi Ditutup.');
        }

        $asset = Asset::query()->lockForUpdate()->findOrFail($lockedAsset->id);
        $status = MasterStatus::withTrashed()->findOrFail($asset->master_status_id);

        // Tanpa kunci rentang pada UNIQUE `asset_id` (gap lock): baca id, lalu kunci lewat kunci utama.
        $scheduleId = AssetMaintenanceSchedule::query()->where('asset_id', $asset->id)->value('id');
        $schedule = $scheduleId === null ? null : AssetMaintenanceSchedule::query()->lockForUpdate()->whereKey($scheduleId)->firstOrFail();
        // Dibaca SEBELUM tulisan: advanceLocked() mengubah baris yang sama.
        $previous = $schedule?->next_due_at?->toDateString();

        $reason = $this->vendorCompletionBlockingReason($schedule, $unrepairable, $status, $date);

        if ($reason !== null || $schedule === null) {
            return ['reason' => $reason ?? self::SKIP_NO_ACTIVE_SCHEDULE, 'previous' => $previous];
        }

        return ['reason' => $this->advanceLocked($schedule, $date, $by) ? null : self::SKIP_SCHEDULE_UNREACHABLE, 'previous' => $previous];
    }

    /**
     * Alasan jadwal TIDAK dimajukan karena pekerjaan vendor selesai pada `$date`, atau null bila akan dimajukan. FUNGSI MURNI
     * (tanpa kueri, tanpa tulis) dan satu sumber bagi penulis (atas baris terkunci) dan payload dialog (petunjuk, bisa basi).
     * Urutan: tidak ada jadwal aktif (jadwal aktif tanpa tenggat = data rusak, diperlakukan sama) -> "Tidak dapat diperbaiki"
     * (Q-I3 = B) -> pemeliharaan terakhir lebih baru (Q-I4 = A; tanggal sama tetap dimajukan) -> rumus keluar rentang ->
     * status aset milik proses (hanya pertahanan). Urutan ini SENGAJA berbeda dari {@see self::applyMaintenance()} (yang memeriksa
     * status aset lebih dulu dan melempar): di sini hasilnya alasan yang dibaca pengguna, jadi sebab yang paling menjelaskan
     * (jadwal dan hasil kerja) didahulukan.
     *
     * @return string|null salah satu `SKIP_*`, atau null
     */
    public function vendorCompletionBlockingReason(?AssetMaintenanceSchedule $schedule, bool $unrepairable, MasterStatus $status, string $date): ?string
    {
        if ($schedule === null || ! $schedule->is_active || $schedule->next_due_at === null) {
            return self::SKIP_NO_ACTIVE_SCHEDULE;
        }

        if ($unrepairable) {
            return self::SKIP_UNREPAIRABLE;
        }

        $storedLast = $schedule->last_maintained_at?->toDateString();

        if ($storedLast !== null && $date < $storedLast) {
            return self::SKIP_OLDER_THAN_LAST;
        }

        if (! $this->projectNextDue($schedule, $date)['reachable']) {
            return self::SKIP_SCHEDULE_UNREACHABLE;
        }

        return $status->isOwnedByProcess() ? self::SKIP_ASSET_LOCKED : null;
    }

    /**
     * Tenggat sesudah pekerjaan pada `$date`. Murni. Rumus HANYA {@see DueDateCalculator::nextAfter()} (G-216): basis `paid`
     * memakai `$date` sebagai tanggal bayar, basis `due` berangkat dari `next_due_at` tersimpan. "Sekali saja" = tanpa tenggat.
     * `reachable` false = hasil di luar rentang tanggal yang didukung (K4).
     *
     * @return array{reachable: bool, next: CarbonImmutable|null}
     */
    protected function projectNextDue(AssetMaintenanceSchedule $schedule, string $date): array
    {
        [$type, $value, $basis] = $this->calculator->normalizeDefinition($schedule->interval_type, $schedule->interval_value, $schedule->interval_basis);

        if ($type === IntervalType::Once) {
            return ['reachable' => true, 'next' => null];
        }

        try {
            $next = $this->calculator->nextAfter(
                $type,
                (int) $value,
                $basis ?? IntervalBasis::DueDate,
                FiscalCalendar::parseDate((string) $schedule->next_due_at?->toDateString()),
                FiscalCalendar::parseDate($date),
                $schedule->anchor_day,
                $schedule->anchor_month,
            );
        } catch (IntervalDefinitionException) {
            return ['reachable' => false, 'next' => null];
        }

        return ['reachable' => true, 'next' => $next];
    }

    /**
     * Inti memajukan jadwal yang SUDAH dikunci pemanggil: `last_maintained_at` = `$date`, `next_due_at` = hasil rumus; jenis `once`
     * (K3 B') menjadi tanpa tenggat dan nonaktif. Interval, jangkar, dan basis tidak disentuh. Satu tulisan untuk
     * {@see self::applyMaintenance()} dan {@see self::applyVendorCompletion()}.
     *
     * @return bool false bila tenggat berikutnya di luar rentang (tidak ada yang ditulis)
     */
    protected function advanceLocked(AssetMaintenanceSchedule $locked, string $date, User $by): bool
    {
        ['reachable' => $reachable, 'next' => $next] = $this->projectNextDue($locked, $date);

        if (! $reachable) {
            return false;
        }

        AssetMaintenanceSchedule::unlocking(['next_due_at', 'last_maintained_at'], function () use ($locked, $date, $next, $by): void {
            $locked->last_maintained_at = CarbonImmutable::parse($date);
            $locked->next_due_at = $next === null ? null : CarbonImmutable::parse($next->toDateString());
            // Jadwal "sekali saja" selesai setelah dikerjakan (K3 B'): tidak pernah aktif tanpa tenggat.
            $locked->is_active = $next !== null;
            $locked->updated_by = $by->id;
            $locked->save();
        });

        return true;
    }

    /**
     * Tenggat berikutnya harus STRICT setelah pemeliharaan terakhir (keputusan pemilik 25 Okt 2026, G-223;
     * tafsir "sama tidak diterima" adalah penafsiran arsitek). Nilai efektif: yang dikirim, atau yang
     * tersimpan bila `last_maintained_at` tidak dikirim. Dibandingkan sebagai string `Y-m-d`.
     *
     * @throws MaintenanceScheduleException
     */
    protected function assertDueAfterLast(CarbonImmutable $due, ?\DateTimeInterface $last): void
    {
        if ($last !== null && $due->toDateString() <= $last->format('Y-m-d')) {
            throw MaintenanceScheduleException::dueNotAfterLast();
        }
    }

    /**
     * Apakah pelanggaran unik ini milik UNIQUE `asset_id`. MySQL menyebut
     * `asset_maintenance_schedules.ams_asset_unique`; SQLite menyebut
     * `asset_maintenance_schedules.asset_id`.
     */
    public static function isAssetUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'asset_maintenance_schedules.ams_asset_unique')
            || str_contains($message, 'asset_maintenance_schedules.asset_id');
    }

    /**
     * @return array{0: IntervalType, 1: int|null, 2: IntervalBasis|null}
     *
     * @throws MaintenanceScheduleException
     */
    protected function definition(mixed $type, mixed $value, mixed $basis): array
    {
        try {
            return $this->calculator->normalizeDefinition($type, $value, $basis);
        } catch (IntervalDefinitionException $e) {
            throw match ($e->reason) {
                IntervalDefinitionException::REASON_INVALID_INTERVAL => MaintenanceScheduleException::invalidInterval(),
                IntervalDefinitionException::REASON_BASIS_REQUIRED => MaintenanceScheduleException::basisRequired(),
                default => $e,
            };
        }
    }

    /**
     * @throws MaintenanceScheduleException
     */
    protected function requiredDate(mixed $value, string $field): CarbonImmutable
    {
        $date = is_string($value) ? FiscalCalendar::parseStrictDate($value) : null;

        if ($date === null || ! FiscalCalendar::isWithinSupportedRange($date->toDateString())) {
            throw MaintenanceScheduleException::dateOutOfRange($field);
        }

        return $date;
    }

    /**
     * @throws MaintenanceScheduleException
     */
    protected function lastMaintained(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $this->requiredDate($value, 'last_maintained_at');

        if ($date->toDateString() > FiscalCalendar::today()->toDateString()) {
            throw MaintenanceScheduleException::lastInFuture();
        }

        return $date;
    }
}
