<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserTenantRole>
 */
class UserTenantRoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tenant_id' => Tenant::factory(),
            'role_id' => Role::factory(),
            'granted_at' => now(),
            'granted_by' => User::factory(),
        ];
    }
}
