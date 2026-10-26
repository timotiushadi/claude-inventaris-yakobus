<?php

namespace App\Support\Scheduling;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\IntervalDefinitionException;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Menghitung tenggat berikutnya Item Anak Tipe A (BR-35), checkpoint 4.5a.
 * Sejak checkpoint 6.2a kelas ini SATU-SATUNYA mesin interval, dipakai bersama
 * Item Anak Tipe A dan Jadwal Pemeliharaan Aset (BR-169, G-210): rumus tenggat
 * ({@see self::next()}), jangkar ({@see self::deriveAnchor()},
 * {@see self::rederiveAnchor()}), dan normalisasi definisi
 * ({@see self::normalizeDefinition()}). Jangan menulis aturan interval kedua.
 *
 * Fungsi murni: tanpa database dan tanpa model; hanya tanggal (jam dibuang).
 * Semua tanggal masukan adalah tanggal murni menurut kalender WIB
 * ({@see FiscalCalendar::TIMEZONE}); penulis yang
 * memanggilnya wajib menentukan "hari ini" dan tanggal bayar dalam WIB, kelas
 * ini tidak mengubah zona.
 *
 * Aturannya:
 *
 * - `Once`: tidak ada tenggat berikutnya (null).
 * - Hari dan minggu: dasar (tenggat lama atau tanggal bayar, menurut basis)
 *   ditambah N hari / 7N hari.
 * - Bulan dan tahun, basis `DueDate`: tenggat berikutnya jatuh di jangkar
 *   (`anchor_day`, dan `anchor_month` untuk tahun) N bulan/tahun setelah
 *   tenggat lama. Hari jangkar dijepit ke hari terakhir bulan tujuan, tetapi
 *   jangkarnya sendiri tidak bergeser dan tidak dirantai dari tanggal yang
 *   sudah dijepit: 31 Jan menjadi 28 Feb lalu 31 Mar (bukan 28 Mar); 29 Feb
 *   2028 menjadi 28 Feb 2029 lalu 29 Feb 2032 (N=4). Jangkar kosong dipahami
 *   sebagai hari/bulan dari tenggat lama (hanya benar bila tenggat itu belum
 *   pernah dijepit; penulis wajib menyimpan jangkar dari tenggat pertama,
 *   lihat {@see self::deriveAnchor()}).
 * - Bulan dan tahun, basis `PaidDate`: dasar = tanggal bayar ditambah N
 *   bulan/tahun dengan jepit akhir bulan (tanpa jangkar). Basis ini boleh
 *   memundurkan tenggat bila dibayar lebih awal (17 Mar, bayar 1 Mar, +6
 *   bulan = 1 Sep).
 * - Tanggal tetap: hasil = kemunculan jangkar PERTAMA yang SETELAH dasar
 *   secara ketat, lalu maju (N-1) bulan/tahun. Dasar = tenggat lama (basis
 *   `DueDate`) atau yang lebih akhir dari tanggal bayar dan tenggat lama
 *   (basis `PaidDate`; bayar lebih awal tidak memundurkan tenggat). Jangkar
 *   31 di April dijepit ke 30 tanpa menggeser jangkarnya.
 */
final class DueDateCalculator
{
    public const MIN_INTERVAL = 1;

    public const MAX_INTERVAL = 100;

    /** Batas langkah {@see self::nextAfter()}: lebih dari jumlah hari 2000..2099 (36.525), jadi tidak terjangkau data sah. */
    public const MAX_CATCH_UP_STEPS = 40000;

    /**
     * @throws InvalidArgumentException bila nilai interval atau jangkar tidak sah
     */
    public function next(
        IntervalType $type,
        int $value,
        IntervalBasis $basis,
        CarbonImmutable $dueDate,
        CarbonImmutable $paidDate,
        ?int $anchorDay = null,
        ?int $anchorMonth = null,
    ): ?CarbonImmutable {
        if ($type === IntervalType::Once) {
            return null;
        }

        if ($value < self::MIN_INTERVAL || $value > self::MAX_INTERVAL) {
            throw new InvalidArgumentException('Nilai interval harus antara '.self::MIN_INTERVAL.' dan '.self::MAX_INTERVAL.", diterima [{$value}].");
        }

        $due = $dueDate->startOfDay();
        $paid = $paidDate->startOfDay();

        return match ($type) {
            IntervalType::Day => ($basis === IntervalBasis::PaidDate ? $paid : $due)->addDays($value),
            IntervalType::Week => ($basis === IntervalBasis::PaidDate ? $paid : $due)->addDays(7 * $value),
            IntervalType::Month => $basis === IntervalBasis::PaidDate
                ? $paid->addMonthsNoOverflow($value)
                : $this->clampDay($due->startOfMonth()->addMonthsNoOverflow($value), $this->optionalDay($anchorDay) ?? $due->day),
            IntervalType::Year => $basis === IntervalBasis::PaidDate
                ? $paid->addYearsNoOverflow($value)
                : $this->clampDay(
                    $due->startOfYear()->month($this->optionalMonth($anchorMonth) ?? $due->month)->addYearsNoOverflow($value),
                    $this->optionalDay($anchorDay) ?? $due->day,
                ),
            IntervalType::FixedMonthly => $this->fixedMonthly($value, $this->fixedBase($basis, $due, $paid), $this->requireDay($anchorDay)),
            IntervalType::FixedYearly => $this->fixedYearly(
                $value,
                $this->fixedBase($basis, $due, $paid),
                $this->requireDay($anchorDay),
                $this->requireMonth($anchorMonth),
            ),
        };
    }

    /**
     * Tenggat berikutnya yang STRICT setelah `$recordedDate` (pengejaran, K4 6.3a): seperti
     * {@see self::next()}, lalu maju periode demi periode selama hasilnya belum setelah tanggal
     * pencatatan. Dipakai pencatat pemeliharaan, supaya jadwal yang terlambat beberapa periode
     * tidak menghasilkan tenggat di masa lalu (invarian `next_due_at > last_maintained_at`, G-223).
     *
     * Basis `DueDate`: periode berjalan = `$dueDate`; tiap langkah memakai jangkar yang sama
     * (jepit akhir bulan tidak dirantai, lihat {@see self::next()}). Basis `PaidDate`: tanggal
     * pencatatan adalah tanggal bayar dan hasil pertama sudah setelahnya, jadi tidak ada langkah
     * tambahan. `Once` menghasilkan null. Aturan interval tetap satu sumber di kelas ini (G-216).
     *
     * @param  int  $maxSteps  batas langkah pengejaran (parameter supaya batas bisa diuji)
     *
     * @throws IntervalDefinitionException bila hasil melewati rentang 2000..2099 atau langkah melebihi batas
     * @throws InvalidArgumentException bila nilai interval atau jangkar tidak sah
     */
    public function nextAfter(
        IntervalType $type,
        int $value,
        IntervalBasis $basis,
        CarbonImmutable $dueDate,
        CarbonImmutable $recordedDate,
        ?int $anchorDay = null,
        ?int $anchorMonth = null,
        int $maxSteps = self::MAX_CATCH_UP_STEPS,
    ): ?CarbonImmutable {
        $next = $this->next($type, $value, $basis, $dueDate, $recordedDate, $anchorDay, $anchorMonth);

        if ($next === null) {
            return null;
        }

        $steps = 0;

        while (! $next->greaterThan($recordedDate->startOfDay())) {
            if (++$steps > $maxSteps) {
                throw IntervalDefinitionException::dateUnreachable();
            }

            $next = $this->next($type, $value, $basis, $next, $recordedDate, $anchorDay, $anchorMonth);
        }

        if (! FiscalCalendar::isWithinSupportedRange($next->toDateString())) {
            throw IntervalDefinitionException::dateUnreachable();
        }

        return $next;
    }

    /**
     * Jangkar yang harus disimpan penulis dari tenggat pertama supaya
     * `due_date` selalu jatuh di jangkar: tanggal tetap bulanan dan bulan
     * menyimpan hari; tanggal tetap tahunan dan tahun menyimpan hari dan
     * bulan; selain itu tidak ada jangkar.
     *
     * @return array{day: ?int, month: ?int}
     */
    public function deriveAnchor(IntervalType $type, CarbonImmutable $dueDate): array
    {
        return match ($type) {
            IntervalType::FixedMonthly, IntervalType::Month => ['day' => $dueDate->day, 'month' => null],
            IntervalType::FixedYearly, IntervalType::Year => ['day' => $dueDate->day, 'month' => $dueDate->month],
            default => ['day' => null, 'month' => null],
        };
    }

    /**
     * Jangkar baru saat tenggat atau jenis interval berubah (K-2, D-1).
     *
     * - Tenggat berubah: jangkar diturunkan dari tenggat baru ({@see self::deriveAnchor()}).
     * - Hanya jenis berubah: jangkar baru berangkat dari PERIODE TERAKHIR
     *   (`$periodDue`). Hari jangkar lama dipertahankan bila jenis lama punya
     *   jangkar (bulanan 31 -> tahunan tetap hari 31); selain itu hari diturunkan
     *   dari `$periodDue`. Bulan selalu dari `$periodDue`. Jenis baru tanpa
     *   jangkar menghasilkan [null, null].
     * - Hari jangkar lama (`$oldAnchorDay`) dipertahankan apa pun jenis lamanya
     *   selama terisi (perilaku 4.5a); penulis yang membuat baris baru selalu
     *   mengirim `$dueChanged = true`.
     *
     * @return array{day: ?int, month: ?int}
     */
    public function rederiveAnchor(
        IntervalType $newType,
        CarbonImmutable $periodDue,
        ?int $oldAnchorDay,
        bool $dueChanged,
    ): array {
        $anchor = $this->deriveAnchor($newType, $periodDue);

        if ($dueChanged) {
            return $anchor;
        }

        return [
            'day' => $anchor['day'] === null ? null : ($oldAnchorDay ?? $anchor['day']),
            'month' => $anchor['month'],
        ];
    }

    /**
     * Definisi interval yang dinormalkan: "sekali saja" tanpa nilai dan basis;
     * selain itu nilai 1..100 dan basis wajib.
     *
     * Jenis tidak dikenal (bukan salah satu {@see IntervalType}) melempar
     * `ValueError` seperti `IntervalType::from()`; penulis menjaganya lewat
     * aturan `Rule::enum` di request.
     *
     * @return array{0: IntervalType, 1: int|null, 2: IntervalBasis|null}
     *
     * @throws IntervalDefinitionException
     */
    public function normalizeDefinition(mixed $type, mixed $value, mixed $basis): array
    {
        if ($type === null || $type === '') {
            throw IntervalDefinitionException::invalidInterval();
        }

        $type = $type instanceof IntervalType ? $type : IntervalType::from((string) $type);

        if ($type === IntervalType::Once) {
            return [$type, null, null];
        }

        if (! is_numeric($value) || (int) $value != $value
            || (int) $value < self::MIN_INTERVAL || (int) $value > self::MAX_INTERVAL) {
            throw IntervalDefinitionException::invalidInterval();
        }

        if ($basis === null || $basis === '') {
            throw IntervalDefinitionException::basisRequired();
        }

        return [$type, (int) $value, $basis instanceof IntervalBasis ? $basis : IntervalBasis::from((string) $basis)];
    }

    private function fixedBase(IntervalBasis $basis, CarbonImmutable $due, CarbonImmutable $paid): CarbonImmutable
    {
        return $basis === IntervalBasis::PaidDate && $paid->greaterThan($due) ? $paid : $due;
    }

    private function fixedMonthly(int $value, CarbonImmutable $base, int $anchorDay): CarbonImmutable
    {
        $month = $base->startOfMonth();
        $first = $this->clampDay($month, $anchorDay);

        if (! $first->greaterThan($base)) {
            $month = $month->addMonthNoOverflow();
        }

        return $this->clampDay($month->addMonthsNoOverflow($value - 1), $anchorDay);
    }

    private function fixedYearly(int $value, CarbonImmutable $base, int $anchorDay, int $anchorMonth): CarbonImmutable
    {
        $month = $base->startOfYear()->month($anchorMonth);
        $first = $this->clampDay($month, $anchorDay);

        if (! $first->greaterThan($base)) {
            $month = $month->addYearNoOverflow();
        }

        return $this->clampDay($month->addYearsNoOverflow($value - 1), $anchorDay);
    }

    /**
     * Hari jangkar di bulan `$firstOfMonth`, dijepit ke hari terakhir bulan itu.
     */
    private function clampDay(CarbonImmutable $firstOfMonth, int $anchorDay): CarbonImmutable
    {
        return $firstOfMonth->startOfMonth()->day(min($anchorDay, $firstOfMonth->daysInMonth));
    }

    private function optionalDay(?int $anchorDay): ?int
    {
        return $anchorDay === null ? null : $this->requireDay($anchorDay);
    }

    private function optionalMonth(?int $anchorMonth): ?int
    {
        return $anchorMonth === null ? null : $this->requireMonth($anchorMonth);
    }

    private function requireDay(?int $anchorDay): int
    {
        if ($anchorDay === null || $anchorDay < 1 || $anchorDay > 31) {
            throw new InvalidArgumentException('Jangkar hari wajib diisi dengan nilai 1 sampai 31.');
        }

        return $anchorDay;
    }

    private function requireMonth(?int $anchorMonth): int
    {
        if ($anchorMonth === null || $anchorMonth < 1 || $anchorMonth > 12) {
            throw new InvalidArgumentException('Jangkar bulan wajib diisi dengan nilai 1 sampai 12.');
        }

        return $anchorMonth;
    }
}
