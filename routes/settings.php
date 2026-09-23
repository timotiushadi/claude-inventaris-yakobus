<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth'])->group(function () {
    // Tanpa RequirePassword: SCR-A05 di UI Blueprint tidak mensyaratkan
    // konfirmasi kata sandi tambahan sebelum masuk halaman ini, konsisten
    // dengan PRD-10 yang sudah menerima risiko sesi terbuka untuk identitas
    // akun (SCR-A04). Konfirmasi kata sandi sebagai layar tersendiri
    // (SCR-A10) belum masuk checkpoint manapun di ROADMAP §20.
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
