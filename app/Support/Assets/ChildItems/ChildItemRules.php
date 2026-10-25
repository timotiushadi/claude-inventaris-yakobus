<?php

namespace App\Support\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Support\Assets\FiscalCalendar;
use App\Support\Scheduling\DueDateCalculator;
use Carbon\CarbonInterface;
use Illuminate\Validation\Rule;

/**
 * Aturan isian Item Anak Tipe A (FR-07, BR-35, checkpoint 4.5a) dan Tipe B
 * (BR-63, checkpoint 4.5b), dipakai FormRequest supaya angka batasnya tidak ditulis dua kali. Aturan
 * domain yang butuh keadaan baris (tenggat pertama terkunci, status aset,
 * tenggat aktif) ditegakkan penulisnya, bukan di sini.
 */
final class ChildItemRules
{
    public const NAME_MAX = 100;

    public const NOTE_MAX = 1000;

    /** Batas bawah tanggal yang masuk akal; mencegah tahun 0001 dan luapan perhitungan. */
    public const DATE_AFTER = FiscalCalendar::DATE_AFTER;

    /** Batas atas teknis: tanggal harus sebelum ini, supaya perhitungan interval tidak meluap. */
    public const DATE_BEFORE = FiscalCalendar::DATE_BEFORE;

    /** Jumlah komponen Tipe B: bilangan bulat 1 sampai 999 (keputusan 4.5b). */
    public const QUANTITY_MIN = 1;

    public const QUANTITY_MAX = 999;

    /** Isian khusus Tipe A; ditolak pada Tipe B. */
    public const SCHEDULE_FIELDS = ['interval_type', 'interval_value', 'interval_basis', 'due_date'];

    /** Isian khusus Tipe B; ditolak pada Tipe A. */
    public const COMPONENT_FIELDS = ['quantity', 'master_unit_id', 'master_status_id'];

    /** Biaya: paling banyak 16 digit bulat dan 2 digit desimal (kolom decimal(18,2)), tidak negatif. */
    public const COST_PATTERN = '/^\d{1,16}(\.\d{1,2})?$/';

    /**
     * Apakah tanggal berada di rentang yang didukung (setelah 1999, sebelum 2100).
     * Penulis memakainya untuk tanggal hasil hitung (tenggat berikutnya).
     */
    public static function withinRange(CarbonInterface $date): bool
    {
        return FiscalCalendar::isWithinSupportedRange($date->toDateString());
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
     * Tipe baris yang dibuat; tidak dikirim berarti Tipe A (perilaku 4.5a).
     * Hanya pada pembuatan: tipe baris tersimpan tidak pernah berubah (BR-66).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function type(): array
    {
        return ['type' => ['sometimes', Rule::enum(ChildItemType::class)]];
    }

    /**
     * Tipe baris dari masukan Tambah; selain 'B' dianggap A (nilai tak sah
     * sudah ditolak aturan `type`).
     */
    public static function typeOf(mixed $input): ChildItemType
    {
        return $input === ChildItemType::B->value ? ChildItemType::B : ChildItemType::A;
    }

    /**
     * Komponen Fisik, Tipe B (FR-07, BR-63). Pada pembuatan nama, jumlah, dan
     * satuan wajib; status opsional (bawaan "Baik", dipilih penulis). Pada
     * perubahan yang tidak dikirim berarti tidak diubah, dan status tidak
     * pernah lewat sini (perubahan status ada di {@see ChildItemStatusChanger}).
     * Ketersediaan satuan/status (aktif, belum dibuang) ditegakkan penulis.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function component(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:'.self::NAME_MAX],
            'quantity' => [$presence, 'integer', 'between:'.self::QUANTITY_MIN.','.self::QUANTITY_MAX],
            'master_unit_id' => [$presence, 'string'],
            // Status awal hanya saat membuat; ubah status lewat jalurnya sendiri.
            'master_status_id' => $creating ? ['nullable', 'string'] : ['prohibited'],
            // Tipe B tidak punya penanda aktif/nonaktif (keputusan 4.5b): selalu aktif.
            'is_active' => ['prohibited'],
            ...self::prohibited(self::SCHEDULE_FIELDS),
        ];
    }

    /**
     * Isian khusus Tipe B pada Tipe A ditolak, bukan diabaikan: pencampuran
     * tipe tidak boleh lolos diam-diam. (Kebalikannya sudah ada di
     * {@see self::component()}.)
     *
     * @return array<string, array<int, string>>
     */
    public static function componentFieldsProhibited(): array
    {
        return self::prohibited(self::COMPONENT_FIELDS);
    }

    /**
     * Pesan `prohibited` khusus Item Anak (isian milik tipe lain). Dipasang di
     * `messages()` kedua request, bukan di `custom` global, supaya pesan
     * `prohibited` Master Data (mis. `is_active`) tidak ikut berubah.
     *
     * @return array<string, string>
     */
    public static function prohibitedMessages(): array
    {
        $wrongType = ':attribute tidak berlaku untuk tipe ini.';
        $messages = [];

        foreach ([...self::SCHEDULE_FIELDS, 'quantity', 'master_unit_id', 'is_active'] as $field) {
            $messages["{$field}.prohibited"] = $wrongType;
        }

        // Status komponen berubah lewat jalurnya sendiri, bukan lewat Ubah.
        $messages['master_status_id.prohibited'] = ':attribute tidak dapat diubah dari sini. Gunakan Ubah Status.';

        return $messages;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, array<int, string>>
     */
    private static function prohibited(array $fields): array
    {
        return array_fill_keys($fields, ['prohibited']);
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
