<?php

use App\Http\Controllers\Auth\TenantSelectionController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('tenant-select', [TenantSelectionController::class, 'index'])->name('tenant.selection');
    Route::post('tenant-select', [TenantSelectionController::class, 'store'])->name('tenant.selection.store');

    Route::inertia('dashboard', 'dashboard')->name('dashboard')->middleware('tenant');
});

require __DIR__.'/settings.php';
