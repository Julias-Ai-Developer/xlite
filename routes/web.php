<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseItemController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\HouseholdInvitationController;
use App\Http\Controllers\HouseholdMemberPermissionController;
use App\Http\Controllers\HouseholdOwnershipController;
use App\Http\Controllers\HouseholdPeopleController;
use App\Http\Controllers\HouseholdSettingsController;
use App\Http\Controllers\MonthlyBillController;
use App\Http\Controllers\OfflineExpenseController;
use App\Http\Controllers\ShoppingListController;
use App\Http\Controllers\SystemHouseholdController;
use App\Http\Middleware\RequireHousehold;
use App\Http\Middleware\RequireHouseholdModule;
use App\Http\Middleware\RequireHouseholdPermission;
use App\Support\HouseholdLanding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if (! $request->user()) {
        return to_route('login');
    }
    if (! $request->user()->households()->exists()) {
        return to_route($request->user()->is_system_admin ? 'admin.households.index' : 'household.settings');
    }

    return to_route(HouseholdLanding::route($request));
})->name('home');

Route::get('invitations/{token}', [HouseholdInvitationController::class, 'show'])->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('offline-expenses/context', [OfflineExpenseController::class, 'context']);
    Route::post('offline-expenses', [OfflineExpenseController::class, 'store']);
    Route::get('admin/households', [SystemHouseholdController::class, 'index'])->name('admin.households.index');
    Route::middleware(RequireHousehold::class)->group(function () {
        Route::get('bills', [MonthlyBillController::class, 'index'])->middleware(RequireHouseholdModule::class.':bills')->name('bills.index');
        Route::post('bills', [MonthlyBillController::class, 'save'])->middleware(RequireHouseholdModule::class.':bills')->name('bills.store');
        Route::put('bills/{bill}', [MonthlyBillController::class, 'save'])->middleware(RequireHouseholdModule::class.':bills')->name('bills.update');
        Route::patch('bills/{bill}/end', [MonthlyBillController::class, 'end'])->middleware(RequireHouseholdModule::class.':bills')->name('bills.end');
        Route::post('bills/{bill}/payments', [MonthlyBillController::class, 'pay'])->middleware(RequireHouseholdPermission::class.':bill_pay')->name('bills.pay');
        Route::get('shopping/items/{item}/history', [ShoppingListController::class, 'history'])->middleware(RequireHouseholdModule::class.':shopping')->name('shopping.history');
        Route::get('shopping', [ShoppingListController::class, 'index'])->middleware(RequireHouseholdModule::class.':shopping')->name('shopping.index');
        Route::post('shopping', [ShoppingListController::class, 'save'])->middleware(RequireHouseholdPermission::class.':shopping_manage')->name('shopping.store');
        Route::put('shopping/{shopping}', [ShoppingListController::class, 'save'])->middleware(RequireHouseholdPermission::class.':shopping_manage')->name('shopping.update');
        Route::post('shopping/{shopping}/buy', [ShoppingListController::class, 'buy'])->middleware(RequireHouseholdPermission::class.':shopping_buy')->name('shopping.buy');
        Route::delete('shopping/{shopping}', [ShoppingListController::class, 'destroy'])->middleware(RequireHouseholdPermission::class.':shopping_manage')->name('shopping.destroy');
        Route::get('items', [ExpenseItemController::class, 'index'])->middleware(RequireHouseholdModule::class.':items')->name('items.index');
        Route::post('items', [ExpenseItemController::class, 'store'])->middleware(RequireHouseholdPermission::class.':item_create')->name('items.store');
        Route::put('items/{item}', [ExpenseItemController::class, 'update'])->middleware(RequireHouseholdPermission::class.':item_edit')->name('items.update');
        Route::delete('items/{item}', [ExpenseItemController::class, 'destroy'])->middleware(RequireHouseholdPermission::class.':item_delete')->name('items.destroy');
        Route::get('trash', [ExpenseController::class, 'trash'])->middleware(RequireHouseholdModule::class.':trash')->name('trash.index');
        Route::get('expenses/history', [ExpenseController::class, 'history'])->middleware(RequireHouseholdModule::class.':expenses')->name('expenses.history');
        Route::get('expenses', [ExpenseController::class, 'index'])->middleware(RequireHouseholdModule::class.':expenses')->name('expenses.index');
        Route::post('expenses', [ExpenseController::class, 'store'])->middleware(RequireHouseholdPermission::class.':expense_create')->name('expenses.store');
        Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->middleware(RequireHouseholdPermission::class.':expense_edit')->name('expenses.update');
        Route::post('expenses/{expense}/restore', [ExpenseController::class, 'restore'])->middleware(RequireHouseholdPermission::class.':expense_restore')->name('expenses.restore');
        Route::delete('expenses/{expense}/permanent', [ExpenseController::class, 'forceDelete'])->middleware(RequireHouseholdModule::class.':trash')->name('expenses.force-delete');
        Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware(RequireHouseholdPermission::class.':expense_trash')->name('expenses.destroy');
        Route::get('dashboard', DashboardController::class)->middleware(RequireHouseholdModule::class.':dashboard')->name('dashboard');
    });
    Route::get('household', HouseholdSettingsController::class)->middleware(RequireHouseholdModule::class.':household')->name('household.settings');
    Route::get('people', [HouseholdPeopleController::class, 'index'])->name('people.index');
    Route::post('households/{household}/roles', [HouseholdPeopleController::class, 'saveRole'])->name('households.roles.store');
    Route::put('households/{household}/roles/{role}', [HouseholdPeopleController::class, 'saveRole'])->name('households.roles.update');
    Route::delete('households/{household}/roles/{role}', [HouseholdPeopleController::class, 'deleteRole'])->name('households.roles.destroy');
    Route::delete('households/{household}/people/{member}', [HouseholdPeopleController::class, 'removeMember'])->name('households.people.remove');
    Route::delete('households/{household}/membership', [HouseholdController::class, 'leave'])->name('households.leave');
    Route::put('households/{household}/people/{member}', [HouseholdPeopleController::class, 'updateMember'])->name('households.people.update');
    Route::post('households', [HouseholdController::class, 'store'])->name('households.store');
    Route::post('households/{household}/select', [HouseholdController::class, 'select'])->name('households.select');
    Route::post('households/{household}/invitations', [HouseholdInvitationController::class, 'store'])->name('invitations.store');
    Route::delete('households/{household}/invitations/{invitation}', [HouseholdInvitationController::class, 'revoke'])->name('invitations.revoke');
    Route::post('invitations/{token}/accept', [HouseholdInvitationController::class, 'accept'])->name('invitations.accept');
    Route::put('households/{household}/members/{member}/permissions', [HouseholdMemberPermissionController::class, 'update'])->name('households.members.permissions');
    Route::post('households/{household}/transfer', [HouseholdOwnershipController::class, 'transfer'])->name('households.transfer');
});

require __DIR__.'/settings.php';
