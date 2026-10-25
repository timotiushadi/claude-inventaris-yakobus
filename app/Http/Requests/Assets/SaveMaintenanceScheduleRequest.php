<?php

namespace App\Http\Requests\Assets;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Support\Assets\FiscalCalendar;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Scheduling\DueDateCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isian Simpan Jadwal Pemeliharaan (checkpoint 6.2a, FR-12 Jalur A): satu
 * formulir untuk membuat dan mengubah (`PUT`). Wewenang diputuskan middleware
 * `can:manageMaintenanceSchedule,asset`; aturan domain (status aset, tanggal
 * terakhir tidak melewati hari ini) ditegakkan {@see MaintenanceScheduleEditor}.
 * Tidak ada isian Jenis Pekerjaan (jadwal tidak memuatnya, B1). Pesan khusus
 * dipasang per request, bukan di blok `custom` global.
 */
class SaveMaintenanceScheduleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'interval_type' => ['required', Rule::enum(IntervalType::class)],
            // "Sekali saja" tidak memakai nilai dan basis; yang terkirim dibuang.
            'interval_value' => ['exclude_if:interval_type,'.IntervalType::Once->value, 'nullable', 'integer', 'between:'.DueDateCalculator::MIN_INTERVAL.','.DueDateCalculator::MAX_INTERVAL],
            'interval_basis' => ['exclude_if:interval_type,'.IntervalType::Once->value, 'nullable', Rule::in(array_column(IntervalBasis::cases(), 'value'))],
            'next_due_at' => ['required', 'date_format:Y-m-d', 'after:'.FiscalCalendar::DATE_AFTER, 'before:'.FiscalCalendar::DATE_BEFORE],
            'last_maintained_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:'.FiscalCalendar::DATE_AFTER, 'before:'.FiscalCalendar::DATE_BEFORE],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'next_due_at.after' => __('validation.custom.maintenance_schedule.next_due_after'),
            'next_due_at.before' => __('validation.custom.maintenance_schedule.next_due_before'),
            'next_due_at.date_format' => __('validation.custom.maintenance_schedule.next_due_format'),
            'last_maintained_at.after' => __('validation.custom.maintenance_schedule.last_after'),
            'last_maintained_at.before' => __('validation.custom.maintenance_schedule.last_before'),
            'last_maintained_at.date_format' => __('validation.custom.maintenance_schedule.last_format'),
        ];
    }
}
