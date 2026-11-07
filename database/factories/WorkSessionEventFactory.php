<?php

namespace Database\Factories;

use App\Enums\WorkSessionEventType;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji jejak Sesi Kerja Vendor, TIDAK lewat penulis. Dibuat di tenant milik sesinya.
 *
 * @extends Factory<WorkSessionEvent>
 */
class WorkSessionEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_session_id' => WorkSession::factory(),
            'tenant_id' => fn (array $attributes): string => WorkSession::query()
                ->withoutGlobalScopes()->whereKey($attributes['work_session_id'])->valueOrFail('tenant_id'),
            'type' => WorkSessionEventType::Opened,
            'closed_reason' => null,
            'actor_user_id' => User::factory(),
            'ip_hash' => null,
        ];
    }
}
