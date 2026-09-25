<?php

namespace App\Http\Controllers;

use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\User;
use App\Models\UserIdentityEvent;
use App\Models\UserTenantRoleEvent;
use App\Support\Authorization\AdminReach;
use App\Support\Authorization\UserAccessPolicy;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-M01 Daftar Pengguna, SCR-M02 Form Pengguna, SCR-M05 Detail Pengguna
 * (checkpoint 3.8, FR-21). Wewenang dasar: `can:user-role.manage` di rute --
 * layar-layar ini tidak menyasar tenant tertentu, jadi AdminReach cuma
 * dipakai untuk MENYARING isi (baris role, tenant yang bisa ditambah),
 * bukan menolak akses ke layarnya sendiri (PRD-10 § Jangkauan Admin:
 * "Melihat daftar pengguna: seluruh akun terlihat").
 *
 * Nonaktifkan/Aktifkan Kembali (deactivate/reactivate, SCR-M04) beda --
 * keduanya butuh Admin berwenang di SELURUH tenant pengguna sasaran, jadi
 * diperiksa lewat {@see UserAccessPolicy::changeAccountStatus()} sendiri.
 */
class UserController extends Controller
{
    public function __construct(
        protected AdminReach $adminReach,
        protected UserAccessPolicy $policy,
    ) {}

    /**
     * SCR-M01 -- seluruh akun terlihat (akun tidak bertenant), tapi ringkasan
     * role tiap baris disaring ke tenant tempat Admin yang masuk SENDIRI
     * memegang role Admin (PRD-10 § Jangkauan Admin).
     */
    public function index(): Response
    {
        $actor = request()->user();
        $reachableTenantIds = $this->adminReach->tenants($actor)->pluck('id');

        $users = User::query()
            ->with(['userTenantRoles' => fn ($query) => $query
                ->whereIn('tenant_id', $reachableTenantIds)
                ->with(['tenant', 'role'])])
            ->orderBy('name')
            ->get();

        return Inertia::render('users/index', [
            'users' => $users->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'role_summary' => $user->userTenantRoles
                    ->map(fn ($row): string => "{$row->tenant->code} — {$row->role->name}")
                    ->implode(', '),
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('users/create');
    }

    /**
     * Akun baru selalu `must_change_password = true` (K-4) -- Admin yang
     * mengisi kata sandi sementara, bukan pengguna sendiri. Belum punya
     * akses ke tenant mana pun sampai diberi role lewat SCR-M03 (FR-21).
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = User::query()->create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('temporary_password'),
            'is_active' => $request->boolean('is_active', true),
            'must_change_password' => true,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.users.flash.created')]);

        return to_route('users.roles.create', $user);
    }

    public function edit(User $user): Response
    {
        return Inertia::render('users/edit', [
            'targetUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    /**
     * Perubahan nama/email dicatat ke user_identity_events dengan actor
     * Admin yang mengubah -- pola sama seperti ProfileController::update(),
     * cuma actor_id-nya beda (PRD-10 § Identitas Akun Sendiri, baris
     * terakhir: "Perubahan yang dilakukan Admin atas akun orang lain
     * dicatat dengan cara yang sama").
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $original = $user->only(['name', 'email']);
        $user->fill($request->validated());
        $changedFields = array_intersect(['name', 'email'], array_keys($user->getDirty()));

        if (in_array('email', $changedFields, true)) {
            $user->email_verified_at = null;
        }

        $user->save();

        foreach ($changedFields as $field) {
            UserIdentityEvent::create([
                'user_id' => $user->id,
                'field' => $field,
                'old_value' => (string) $original[$field],
                'new_value' => (string) $user->{$field},
                'actor_id' => request()->user()->id,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.users.flash.updated')]);

        return to_route('users.show', $user);
    }

    /**
     * SCR-M05 -- baris role dan riwayatnya disaring ke tenant dalam
     * jangkauan Admin yang masuk (PRD-10 § Jangkauan Admin: "Melihat baris
     * role pengguna: hanya baris di tenant tempat Admin itu sendiri
     * memegang role Admin").
     */
    public function show(User $user): Response
    {
        $actor = request()->user();
        $reachableTenants = $this->adminReach->tenants($actor);
        $reachableTenantIds = $reachableTenants->pluck('id');

        $user->load(['userTenantRoles' => fn ($query) => $query
            ->whereIn('tenant_id', $reachableTenantIds)
            ->with(['tenant', 'role'])]);

        $grantedTenantIds = $user->userTenantRoles->pluck('tenant_id');
        $addableTenants = $reachableTenants->whereNotIn('id', $grantedTenantIds)->values();

        $roleEvents = UserTenantRoleEvent::query()
            ->where('user_id', $user->id)
            ->whereIn('tenant_id', $reachableTenantIds)
            ->with(['tenant', 'role', 'actor'])
            ->orderByDesc('created_at')
            ->get();

        $identityEvents = UserIdentityEvent::query()
            ->where('user_id', $user->id)
            ->with('actor')
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('users/show', [
            'targetUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
            ],
            'roles' => $user->userTenantRoles->map(fn ($row): array => [
                'tenant_id' => $row->tenant_id,
                'tenant_code' => $row->tenant->code,
                'tenant_name' => $row->tenant->name,
                'role_id' => $row->role_id,
                'role_name' => $row->role->name,
                'granted_at' => $row->granted_at->translatedFormat('d M Y'),
            ])->values()->all(),
            'assignableRoles' => $this->adminReach->assignableRoles()
                ->map(fn ($role): array => ['id' => $role->id, 'name' => $role->name])
                ->all(),
            'addableTenants' => $addableTenants
                ->map(fn ($tenant): array => ['id' => $tenant->id, 'code' => $tenant->code, 'name' => $tenant->name])
                ->all(),
            'canChangeStatus' => $this->policy->changeAccountStatus($actor, $user),
            'roleEvents' => $roleEvents->map(fn (UserTenantRoleEvent $event): array => [
                'id' => $event->id,
                'event' => $event->event,
                'tenant_code' => $event->tenant->code,
                'role_name' => $event->role->name,
                'actor_name' => $event->actor->name,
                'created_at' => $event->created_at->translatedFormat('d M Y H:i'),
            ])->all(),
            'identityEvents' => $identityEvents->map(fn (UserIdentityEvent $event): array => [
                'id' => $event->id,
                'field' => $event->field,
                'old_value' => $event->old_value,
                'new_value' => $event->new_value,
                'actor_name' => $event->actor->name,
                'created_at' => $event->created_at->translatedFormat('d M Y H:i'),
            ])->all(),
        ]);
    }

    /**
     * SCR-M04 -- seluruh akses hilang sekaligus, akun tidak dihapus (FR-21
     * Pencabutan). Baris user_tenant_roles TIDAK dihapus -- is_active saja
     * yang dimatikan, karena TenantAccess dan AbilityResolver sudah menolak
     * akun nonaktif lebih dulu (fail closed), dan barisnya dibutuhkan utuh
     * supaya Aktifkan Kembali tidak perlu memberi ulang satu per satu.
     */
    public function deactivate(User $user): RedirectResponse
    {
        abort_unless($this->policy->changeAccountStatus(request()->user(), $user), 403);
        abort_if(! $user->is_active, 409, 'Akun ini sudah nonaktif.');

        $user->update(['is_active' => false]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.users.flash.deactivated')]);

        return to_route('users.show', $user);
    }

    public function reactivate(User $user): RedirectResponse
    {
        abort_unless($this->policy->changeAccountStatus(request()->user(), $user), 403);
        abort_if($user->is_active, 409, 'Akun ini sudah aktif.');

        $user->update(['is_active' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.users.flash.reactivated')]);

        return to_route('users.show', $user);
    }
}
