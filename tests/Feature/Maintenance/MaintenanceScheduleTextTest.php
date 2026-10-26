<?php

namespace Tests\Feature\Maintenance;

use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Checkpoint 6.2b -- kunci teks tab Jadwal Pemeliharaan (SCR-C15): kunci baru
 * ada, placeholder lama sudah dihapus, dan alasan terkunci menyebut bahwa
 * jadwal aktif tetap dapat dinonaktifkan (G-226).
 */
class MaintenanceScheduleTextTest extends TestCase
{
    public function test_the_old_schedule_placeholder_is_gone_and_the_new_keys_exist(): void
    {
        $this->assertFalse(Lang::has('ui.asset_detail.placeholder.schedule'));

        foreach ([
            'ui.maintenance_schedule.empty',
            'ui.maintenance_schedule.empty_readonly',
            'ui.maintenance_schedule.title',
            'ui.maintenance_schedule.category_hint.missing',
            'ui.maintenance_schedule.category_hint.present',
            'ui.maintenance_schedule.actions.create',
            'ui.maintenance_schedule.actions.edit',
            'ui.maintenance_schedule.actions.deactivate',
            'ui.maintenance_schedule.form.interval_types.fixed_yearly',
            'ui.maintenance_schedule.deactivate.confirm',
        ] as $key) {
            $this->assertTrue(Lang::has($key), $key);
            $this->assertNotSame($key, __($key));
        }
    }

    public function test_the_locked_reason_tells_that_an_active_schedule_can_still_be_deactivated(): void
    {
        $this->assertStringContainsString(
            'tetap dapat dinonaktifkan',
            __('validation.custom.maintenance_schedule.asset_locked'),
        );
    }
}
