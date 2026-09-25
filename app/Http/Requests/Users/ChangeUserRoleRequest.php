<?php

namespace App\Http\Requests\Users;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Authorization\AdminReach;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Dialog Ganti Role per baris di Detail Pengguna (SCR-M05), checkpoint 3.8.
 * Rute membawa {user} dan {tenant} -- baris yang diganti adalah pasangan
 * itu, bukan input form (satu pengguna cuma punya satu baris per tenant,
 * ADR-0002). Wewenang: tenant sasaran wajib dalam jangkauan Admin yang
 * mengisi form ini (AdminReach), sama seperti GrantUserRoleRequest.
 *
 * Role baru wajib beda dari role sekarang (UI Blueprint: "pilihan role saat
 * ini tidak dapat dipilih ulang") -- ganti ke role yang sama tidak berarti
 * apa-apa selain menulis baris riwayat "diganti" yang menyesatkan.
 */
class ChangeUserRoleRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role_id' => ['required', 'uuid', 'exists:roles,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tenant = $this->route('tenant');
            $targetUser = $this->route('user');

            if (! $tenant instanceof Tenant || ! $targetUser instanceof User) {
                return;
            }

            /** @var User $actor */
            $actor = $this->user();

            if (! app(AdminReach::class)->hasReachOver($actor, $tenant)) {
                $validator->errors()->add(
                    'role_id',
                    __('ui.users.role_grant.errors.tenant_out_of_reach'),
                );

                return;
            }

            $current = UserTenantRole::query()
                ->where('user_id', $targetUser->id)
                ->where('tenant_id', $tenant->id)
                ->first();

            if ($current === null) {
                $validator->errors()->add(
                    'role_id',
                    __('ui.users.role_change.errors.not_granted'),
                );

                return;
            }

            $roleId = $this->input('role_id');

            if (is_string($roleId) && $roleId === $current->role_id) {
                $validator->errors()->add(
                    'role_id',
                    __('ui.users.role_change.errors.same_role'),
                );
            }
        });
    }
}
