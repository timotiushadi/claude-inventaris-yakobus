<?php

namespace App\Http\Requests\Users;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Authorization\AdminReach;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Beri akses baru: satu baris pengguna-tenant-role (SCR-M03), checkpoint
 * 3.8. `tenant_id` dibatasi ke tenant tempat Admin yang mengisi form ini
 * SENDIRI memegang role Admin (AdminReach, PRD-10 § Jangkauan Admin) --
 * bukan cuma exists di tabel tenants, karena tenant sah yang di luar
 * jangkauannya tetap wajib ditolak di sini, bukan cuma disembunyikan dari
 * pilihan di layar.
 *
 * Pengguna yang sudah punya role di tenant itu ditolak dengan pesan yang
 * mengarahkan ke Ganti Role (FR-21, UI Blueprint ST-P2 U-74) -- diperiksa
 * di sini, bukan menangkap RoleAssignmentException dari
 * TenantRoleAssignment::grant() (lihat docblock pengecualian itu: layar ini
 * bertugas mencegah keadaan itu muncul).
 */
class GrantUserRoleRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'uuid', 'exists:tenants,id'],
            'role_id' => ['required', 'uuid', 'exists:roles,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tenantId = $this->input('tenant_id');
            $roleId = $this->input('role_id');

            if (! is_string($tenantId) || ! is_string($roleId)) {
                return;
            }

            $tenant = Tenant::query()->find($tenantId);
            $role = Role::query()->find($roleId);

            if ($tenant === null || $role === null) {
                return;
            }

            /** @var User $actor */
            $actor = $this->user();

            if (! app(AdminReach::class)->hasReachOver($actor, $tenant)) {
                $validator->errors()->add(
                    'tenant_id',
                    __('ui.users.role_grant.errors.tenant_out_of_reach'),
                );

                return;
            }

            $targetUser = $this->route('user');

            if (! $targetUser instanceof User) {
                return;
            }

            $alreadyGranted = UserTenantRole::query()
                ->where('user_id', $targetUser->id)
                ->where('tenant_id', $tenant->id)
                ->exists();

            if ($alreadyGranted) {
                $validator->errors()->add(
                    'tenant_id',
                    __('ui.users.role_grant.errors.already_granted'),
                );
            }
        });
    }
}
