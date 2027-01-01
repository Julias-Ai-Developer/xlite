<?php

use App\Http\Controllers\Settings\CurrencyController;
use App\Http\Controllers\Settings\MultipleHouseholdsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Middleware\RequireHouseholdModule;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/currency', [CurrencyController::class, 'edit'])->middleware(RequireHouseholdModule::class.':household')->name('currency.edit');
    Route::patch('settings/currency', [CurrencyController::class, 'update'])->middleware(RequireHouseholdModule::class.':household')->name('currency.update');

    Route::get('settings/multiple-households', [MultipleHouseholdsController::class, 'edit'])->name('multiple-households.edit');
    Route::patch('settings/multiple-households', [MultipleHouseholdsController::class, 'update'])->name('multiple-households.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
