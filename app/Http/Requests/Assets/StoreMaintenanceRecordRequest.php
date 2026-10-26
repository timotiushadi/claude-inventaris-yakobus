<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\ChildItems\ChildItemRules;
use App\Support\Assets\FiscalCalendar;
use App\Support\Maintenance\MaintenancePhotoFiles;
use App\Support\Maintenance\MaintenanceRecorder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isian Catat Pemeliharaan Internal (checkpoint 6.3a, FR-12 Jalur A). Wewenang diputuskan middleware
 * `can:recordMaintenance,asset`; aturan domain (status aset, Jenis Pekerjaan aktif, tanggal tidak
 * melewati hari ini, jadwal) ditegakkan {@see MaintenanceRecorder}. Multipart (foto). Pesan khusus
 * dipasang per request, bukan di blok `custom` global.
 */
class StoreMaintenanceRecordRequest extends FormRequest
{
    public const NOTE_MAX = 2000;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'maintenance_date' => ['required', 'date_format:Y-m-d', 'after:'.FiscalCalendar::DATE_AFTER, 'before:'.FiscalCalendar::DATE_BEFORE],
            'master_work_type_id' => ['required', 'string'],
            'cost' => ['nullable', 'regex:'.ChildItemRules::COST_PATTERN],
            'condition_note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
            'photo_before' => MaintenancePhotoFiles::uploadRules(),
            'photo_after' => MaintenancePhotoFiles::uploadRules(),
            'update_schedule' => ['sometimes', 'boolean'],
            'expected_next_due_at' => [
                Rule::requiredIf(fn (): bool => $this->boolean('update_schedule')),
                'nullable',
                'date_format:Y-m-d',
            ],
        ];
    }

    /**
     * Batas ukuran foto dalam MB, atau dalam KB bila konfigurasi di bawah 1 MB (jangan pernah menulis "0 MB").
     */
    public function photoSizeMessage(): string
    {
        $maxKb = (int) config('inventory.maintenance_photo.max_kb');

        return $maxKb >= 1024
            ? __('validation.custom.maintenance_record.photo_size', ['max' => intdiv($maxKb, 1024)])
            : __('validation.custom.maintenance_record.photo_size_kb', ['max' => $maxKb]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'maintenance_date.required' => __('validation.custom.maintenance_record.date_required'),
            'maintenance_date.after' => __('validation.custom.maintenance_record.date_out_of_range'),
            'maintenance_date.before' => __('validation.custom.maintenance_record.date_out_of_range'),
            'maintenance_date.date_format' => __('validation.custom.maintenance_record.date_out_of_range'),
            'master_work_type_id.required' => __('validation.custom.maintenance_record.work_type_unavailable'),
            'cost.regex' => __('validation.custom.maintenance_record.cost_invalid'),
            'condition_note.max' => __('validation.custom.maintenance_record.note_too_long', ['max' => self::NOTE_MAX]),
            'photo_before.mimes' => __('validation.custom.maintenance_record.photo_type'),
            'photo_after.mimes' => __('validation.custom.maintenance_record.photo_type'),
            'photo_before.max' => $this->photoSizeMessage(),
            'photo_after.max' => $this->photoSizeMessage(),
            'photo_before.file' => __('validation.custom.maintenance_record.photo_type'),
            'photo_after.file' => __('validation.custom.maintenance_record.photo_type'),
            'expected_next_due_at.required' => __('validation.custom.maintenance_record.schedule_changed'),
            'expected_next_due_at.date_format' => __('validation.custom.maintenance_record.schedule_changed'),
        ];
    }
}
