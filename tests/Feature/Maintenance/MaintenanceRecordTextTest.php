<?php

namespace Tests\Feature\Maintenance;

use App\Exceptions\MaintenanceRecordException;
use Illuminate\Support\Facades\Lang;
use ReflectionClass;
use Tests\TestCase;

/**
 * Checkpoint 6.3a (R29) -- kunci teks pencatatan pemeliharaan ada di `lang/id` (ADR-0010):
 * setiap alasan penolakan punya teks, dan kunci flash tersedia.
 */
class MaintenanceRecordTextTest extends TestCase
{
    public function test_every_rejection_reason_has_a_user_text(): void
    {
        $reasons = array_filter(
            (new ReflectionClass(MaintenanceRecordException::class))->getConstants(),
            fn (string $name): bool => str_starts_with($name, 'REASON_'),
            ARRAY_FILTER_USE_KEY,
        );

        $this->assertNotEmpty($reasons);

        foreach ($reasons as $reason) {
            $key = "validation.custom.maintenance_record.{$reason}";
            $this->assertTrue(Lang::has($key), $key);
            $this->assertNotSame($key, __($key));
        }

        foreach (['rejected', 'date_required', 'note_too_long', 'photo_type', 'photo_size', 'photo_size_kb'] as $extra) {
            $this->assertTrue(Lang::has("validation.custom.maintenance_record.{$extra}"), $extra);
        }
    }

    public function test_the_flash_keys_exist(): void
    {
        foreach (['ui.maintenance_record.flash.saved', 'ui.maintenance_record.flash.schedule_changed'] as $key) {
            $this->assertTrue(Lang::has($key), $key);
            $this->assertNotSame($key, __($key));
        }
    }

    /**
     * Checkpoint 6.3b: placeholder tab Riwayat Pemeliharaan sudah dihapus (tab sungguhan menggantikannya) dan
     * seluruh kunci teks tab/dialog ada di `lang/id` (ADR-0010).
     */
    public function test_the_old_history_placeholder_is_gone_and_the_screen_keys_exist(): void
    {
        $this->assertFalse(Lang::has('ui.asset_detail.placeholder.maintenance_history'));
        $this->assertTrue(Lang::has('ui.asset_detail.placeholder.depreciation_history'), 'Tab fase lain tetap placeholder.');

        foreach ([
            'title', 'empty', 'empty_readonly', 'empty_no_work_types', 'limit_note', 'no_work_types', 'actions.record',
            'row.cost', 'row.note', 'row.photo_before', 'row.photo_after', 'row.open_photo_before', 'row.open_photo_after',
            'row.recorded_at', 'row.recorded_by',
            'form.title', 'form.description', 'form.error_title', 'form.maintenance_date', 'form.work_type',
            'form.work_type_placeholder', 'form.cost_optional', 'form.note_optional', 'form.photo_before', 'form.photo_after',
            'form.photo_choose', 'form.photo_replace', 'form.photo_remove', 'form.photo_compressing',
            'form.photo_compressed_note', 'form.photo_hint', 'form.update_schedule', 'form.update_schedule_current',
            'form.update_schedule_hint', 'form.cancel', 'form.save', 'form.saving',
        ] as $suffix) {
            $key = "ui.maintenance_record.{$suffix}";
            $this->assertTrue(Lang::has($key), $key);
            $this->assertNotSame($key, __($key), $key);
        }
    }
}
