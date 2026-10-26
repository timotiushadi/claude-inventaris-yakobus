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
}
