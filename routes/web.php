<?php

use App\Http\Controllers\Auth\TenantSelectionController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Root diarahkan langsung ke SCR-A01 Login — tidak ada lagi halaman welcome
// bawaan starter kit. Middleware `guest` di route `login` (Fortify) yang
// melempar pengguna yang sudah masuk ke `fortify.home` (SCR-A02).
Route::redirect('/', '/login')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('tenant-select', [TenantSelectionController::class, 'index'])->name('tenant.selection');
    Route::post('tenant-select', [TenantSelectionController::class, 'store'])->name('tenant.selection.store');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('tenant');
});

require __DIR__.'/settings.php';
