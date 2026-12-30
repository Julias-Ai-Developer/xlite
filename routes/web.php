<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseItemController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\HouseholdInvitationController;
use App\Http\Controllers\HouseholdOwnershipController;
use App\Http\Controllers\HouseholdSettingsController;
use App\Http\Controllers\SystemHouseholdController;
use App\Http\Middleware\RequireHousehold;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::get('invitations/{token}', [HouseholdInvitationController::class, 'show'])->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('admin/households', [SystemHouseholdController::class, 'index'])->name('admin.households.index');
    Route::middleware(RequireHousehold::class)->group(function () {
        Route::get('items', [ExpenseItemController::class, 'index'])->name('items.index');
        Route::post('items', [ExpenseItemController::class, 'store'])->name('items.store');
        Route::put('items/{item}', [ExpenseItemController::class, 'update'])->name('items.update');
        Route::delete('items/{item}', [ExpenseItemController::class, 'destroy'])->name('items.destroy');
        Route::get('trash', [ExpenseController::class, 'trash'])->name('trash.index');
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::post('expenses/{expense}/restore', [ExpenseController::class, 'restore'])->name('expenses.restore');
        Route::delete('expenses/{expense}/permanent', [ExpenseController::class, 'forceDelete'])->name('expenses.force-delete');
        Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        Route::get('dashboard', DashboardController::class)->name('dashboard');
    });
    Route::get('household', HouseholdSettingsController::class)->name('household.settings');
    Route::post('households', [HouseholdController::class, 'store'])->name('households.store');
    Route::post('households/{household}/select', [HouseholdController::class, 'select'])->name('households.select');
    Route::post('households/{household}/invitations', [HouseholdInvitationController::class, 'store'])->name('invitations.store');
    Route::delete('households/{household}/invitations/{invitation}', [HouseholdInvitationController::class, 'revoke'])->name('invitations.revoke');
    Route::post('invitations/{token}/accept', [HouseholdInvitationController::class, 'accept'])->name('invitations.accept');
    Route::post('households/{household}/transfer', [HouseholdOwnershipController::class, 'transfer'])->name('households.transfer');
});

require __DIR__.'/settings.php';
