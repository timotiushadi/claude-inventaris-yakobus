<?php

namespace App\Http\Controllers;

use App\Http\Requests\Users\ChangeUserRoleRequest;
use App\Http\Requests\Users\GrantUserRoleRequest;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Authorization\AdminReach;
use App\Support\Authorization\TenantRoleAssignment;
use App\Support\Authorization\UserAccessPolicy;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-M03 Beri Akses per Gereja dan bagian "Cabut Role" / "Ganti Role" dari
 * SCR-M04/SCR-M05, checkpoint 3.8. Penulisan sesungguhnya (kedua tabel
 * sekaligus, riwayat, flush AbilityResolver) sudah dikerjakan
 * {@see TenantRoleAssignment} sejak sebelum checkpoint ini -- kontroler ini
 * cuma menyambungkannya ke layar dan memastikan wewenang tenant sasaran
 * (AdminReach) sudah diperiksa duluan.
 */
class UserRoleController extends Controller
{
    public function __construct(
        protected AdminReach $adminReach,
        protected UserAccessPolicy $policy,
        protected TenantRoleAssignment $assignment,
    ) {}

    /**
     * Dibuka sesudah bikin akun baru (redirect dari UserController::store())
     * maupun lewat tombol "Tambah Akses" di Detail Pengguna -- keputusan
     * sesi ini: SCR-M03 boleh dibuka ulang, bukan cuma sekali di alur bikin
     * akun (UF-14 di UI Blueprint tidak melarangnya).
     */
    public function create(User $user): Response
    {
        $actor = request()->user();
        $reachableTenants = $this->adminReach->tenants($actor);
        $grantedTenantIds = $user->userTenantRoles()->pluck('tenant_id');
        $addableTenants = $reachableTenants->whereNotIn('id', $grantedTenantIds)->values();

        return Inertia::render('users/roles/create', [
            'targetUser' => ['id' => $user->id, 'name' => $user->name],
            'hasReach' => $reachableTenants->isNotEmpty(),
            'addableTenants' => $addableTenants
                ->map(fn (Tenant $tenant): array => ['id' => $tenant->id, 'code' => $tenant->code, 'name' => $tenant->name])
                ->all(),
            'assignableRoles' => $this->adminReach->assignableRoles()
                ->map(fn (Role $role): array => ['id' => $role->id, 'name' => $role->name])
                ->all(),
        ]);
    }

    public function store(GrantUserRoleRequest $request, User $user): RedirectResponse
    {
        $tenant = Tenant::query()->where('id', $request->validated('tenant_id'))->firstOrFail();
        $role = Role::query()->where('id', $request->validated('role_id'))->firstOrFail();

        $this->assignment->grant($user, $tenant, $role, request()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.users.flash.role_granted')]);

        return to_route('users.show', $user);
    }

    /**
     * Dialog Ganti Role per baris di SCR-M05 (ADR-0002: satu baris, riwayat
     * mencatat "diganti", bukan cabut-lalu-beri).
     */
    public function update(ChangeUserRoleRequest $request, User $user, Tenant $tenant): RedirectResponse
    {
        $role = Role::query()->where('id', $request->validated('role_id'))->firstOrFail();

        $this->assignment->changeRole($user, $tenant, $role, request()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.users.flash.role_changed')]);

        return to_route('users.show', $user);
    }

    /**
     * Cabut Role (SCR-M04): hanya tenant ini yang terpengaruh, tenant lain
     * tidak ikut hilang (FR-21 Pencabutan).
     */
    public function destroy(User $user, Tenant $tenant): RedirectResponse
    {
        abort_unless($this->policy->manageRoleIn(request()->user(), $tenant), 403);

        $this->assignment->revoke($user, $tenant, request()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.users.flash.role_revoked')]);

        return to_route('users.show', $user);
    }
}
