<?php

namespace App\Support\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonInterface;
use Illuminate\Validation\Rule;

/**
 * Aturan isian Item Anak Tipe A (FR-07, BR-35), checkpoint 4.5a, dipakai
 * ketiga FormRequest supaya angka batasnya tidak ditulis dua kali. Aturan
 * domain yang butuh keadaan baris (tenggat pertama terkunci, status aset,
 * tenggat aktif) ditegakkan penulisnya, bukan di sini.
 */
final class ChildItemRules
{
    public const NAME_MAX = 100;

    public const NOTE_MAX = 1000;

    /** Batas bawah tanggal yang masuk akal; mencegah tahun 0001 dan luapan perhitungan. */
    public const DATE_AFTER = '1999-12-31';

    /** Batas atas teknis: tanggal harus sebelum ini, supaya perhitungan interval tidak meluap. */
    public const DATE_BEFORE = '2100-01-01';

    /** Biaya: paling banyak 16 digit bulat dan 2 digit desimal (kolom decimal(18,2)), tidak negatif. */
    public const COST_PATTERN = '/^\d{1,16}(\.\d{1,2})?$/';

    /**
     * Apakah tanggal berada di rentang yang didukung (setelah 1999, sebelum 2100).
     * Penulis memakainya untuk tanggal hasil hitung (tenggat berikutnya).
     */
    public static function withinRange(CarbonInterface $date): bool
    {
        return $date->toDateString() > self::DATE_AFTER && $date->toDateString() < self::DATE_BEFORE;
    }

    /**
     * Definisi kewajiban. Pada pembuatan semuanya wajib; pada perubahan yang
     * tidak dikirim berarti tidak diubah (penulis menggabungkannya dengan nilai
     * tersimpan dan memeriksa hasil akhirnya). `type` dan `asset_id` tidak
     * pernah diterima untuk perubahan.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function definition(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:'.self::NAME_MAX],
            'is_active' => ['sometimes', 'boolean'],
            'interval_type' => [$presence, Rule::enum(IntervalType::class)],
            // "Sekali saja" tidak memakai nilai dan basis; yang terkirim dibuang.
            'interval_value' => ['exclude_if:interval_type,'.IntervalType::Once->value, 'nullable', 'integer', 'between:'.DueDateCalculator::MIN_INTERVAL.','.DueDateCalculator::MAX_INTERVAL],
            'interval_basis' => ['exclude_if:interval_type,'.IntervalType::Once->value, 'nullable', Rule::in(array_column(IntervalBasis::cases(), 'value'))],
            'due_date' => [$presence, 'date_format:Y-m-d', 'after:'.self::DATE_AFTER, 'before:'.self::DATE_BEFORE],
        ];
    }

    /**
     * Hanya Tipe A di checkpoint 4.5a; Tipe B (4.5b) ditolak dengan pesan jelas.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function typeA(): array
    {
        return ['type' => ['sometimes', Rule::in([ChildItemType::A->value])]];
    }

    /**
     * Tanggal bayar: format sah, setelah 1999, tidak melewati hari ini WIB.
     * Satu definisi untuk penuntasan dan pratinjau tenggat berikutnya.
     *
     * @return array<int, string>
     */
    public static function paidDate(): array
    {
        return ['required', 'date_format:Y-m-d', 'after:'.self::DATE_AFTER, 'before_or_equal:'.FiscalCalendar::today()->toDateString()];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function settlement(): array
    {
        return [
            'period_due_date' => ['required', 'date_format:Y-m-d', 'after:'.self::DATE_AFTER],
            'paid_date' => self::paidDate(),
            'confirm_paid_date' => ['nullable', 'string'],
            'cost' => ['nullable', 'regex:'.self::COST_PATTERN],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
        ];
    }
}
