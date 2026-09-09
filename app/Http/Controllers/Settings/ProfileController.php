<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(): Response
    {
        // Tanpa prop `status`: satu-satunya pemakainya adalah spanduk verifikasi
        // email, yang dihapus bersama fiturnya (ADR-0008). Notifikasi hasil aksi
        // memakai Inertia::flash('toast', …).
        return Inertia::render('settings/profile');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    // Tidak ada destroy(). FR-21: "Hapus pengguna TIDAK tersedia — pengguna yang
    // pernah bertransaksi atau menandatangani dokumen wajib tetap terbaca namanya."
    // Penonaktifan akun nanti lewat kolom is_active, bukan penghapusan baris (ADR-0008).
}
