<?php

use App\Http\Controllers\Auth\TenantSelectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\TasksController;
use Illuminate\Support\Facades\Route;

// Root diarahkan langsung ke SCR-A01 Login — tidak ada lagi halaman welcome
// bawaan starter kit. Middleware `guest` di route `login` (Fortify) yang
// melempar pengguna yang sudah masuk ke `fortify.home` (SCR-A02).
Route::redirect('/', '/login')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('tenant-select', [TenantSelectionController::class, 'index'])->name('tenant.selection');
    Route::post('tenant-select', [TenantSelectionController::class, 'store'])->name('tenant.selection.store');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('tenant');

    // SCR-B02 Tugas Saya (checkpoint 2.12) -- can:task.view menahan akses
    // langsung ke URL bagi Bendahara/Sekretariat/Romo dengan 403 (SCR-A06),
    // bukan cuma menyembunyikan menu/slot bottom nav (AC-09, N-01).
    Route::get('tasks', [TasksController::class, 'index'])->name('tasks.index')->middleware(['tenant', 'can:task.view']);

    // Halaman pintu masuk Master Data (checkpoint 3.1). Wewenangnya turunan
    // dari layar-layar master di bawahnya, jadi diperiksa di kontroler lewat
    // MasterDataCatalog, bukan satu kapabilitas `can:` di sini.
    Route::get('master-data', [MasterDataController::class, 'index'])->name('master-data.index')->middleware('tenant');
});

require __DIR__.'/settings.php';
