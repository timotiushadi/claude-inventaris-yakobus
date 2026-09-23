<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\UserIdentityEvent;
use App\Support\Tenancy\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(protected TenantAccess $tenantAccess) {}

    /**
     * Show the user's profile settings page.
     */
    public function edit(): Response
    {
        // Tanpa prop `status`: satu-satunya pemakainya adalah spanduk verifikasi
        // email, yang dihapus bersama fiturnya (ADR-0008). Notifikasi hasil aksi
        // memakai Inertia::flash('toast', …).
        $user = request()->user();

        return Inertia::render('settings/profile', [
            // Baca saja -- pindah tenant bukan urusan SCR-A04, itu milik
            // SCR-A03 (checkpoint 2.7).
            'tenants' => $this->tenantAccess->grantedTenantsWithRole($user)
                ->map(fn ($tenant) => [
                    'id' => $tenant->id,
                    'code' => $tenant->code,
                    'name' => $tenant->name,
                    'type' => $tenant->type,
                    'role_name' => $tenant->userTenantRoles->first()?->role?->name,
                ])->values(),
        ]);
    }

    /**
     * Update the user's profile information.
     *
     * Nama/email dapat diubah sendiri tanpa konfirmasi kata sandi (PRD-10 §
     * Identitas Akun Sendiri, H-16/U-18 -- risiko pengambilalihan lewat sesi
     * terbuka diterima secara sadar). Setiap field yang berubah dicatat satu
     * baris di user_identity_events -- field yang tidak berubah tidak
     * menghasilkan baris (docs/architecture/database-schema.md §6.9).
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated());

        $changedFields = array_intersect(['name', 'email'], array_keys($user->getDirty()));

        if (in_array('email', $changedFields, true)) {
            $user->email_verified_at = null;
        }

        $original = $user->getOriginal();
        $user->save();

        foreach ($changedFields as $field) {
            UserIdentityEvent::create([
                'user_id' => $user->id,
                'field' => $field,
                'old_value' => (string) $original[$field],
                'new_value' => (string) $user->{$field},
                'actor_id' => $user->id,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    // Tidak ada destroy(). FR-21: "Hapus pengguna TIDAK tersedia — pengguna yang
    // pernah bertransaksi atau menandatangani dokumen wajib tetap terbaca namanya."
    // Penonaktifan akun nanti lewat kolom is_active, bukan penghapusan baris (ADR-0008).
}
