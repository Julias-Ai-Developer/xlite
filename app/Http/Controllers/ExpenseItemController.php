<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\MonthlyBill;
use App\Models\ShoppingListItem;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseItemController extends Controller
{
    public function index(Request $request): Response
    {
        $household = CurrentHousehold::get($request);
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());

        return Inertia::render('ExpenseItems', ['household' => $household, 'items' => $household ? ExpenseItem::where('household_id', $household->id)->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed))->orderBy('name')->get(['id', 'name', 'default_type']) : []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household !== null, 403);
        abort_unless(HouseholdPermissions::allowedItems($household, $request->user()) === null, 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'default_type' => ['sometimes', Rule::in(['occasional', 'monthly', 'unspecified'])]]);
        $name = trim($data['name']);
        validator(['name' => mb_strtolower($name)], ['name' => [Rule::unique('expense_items', 'name_key')->where('household_id', $household->id)]], ['name.unique' => 'An item with this name already exists.'])->validate();
        $item = DB::transaction(function () use ($request, $household, $name, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            CurrentHousehold::verifyTarget($request, $household);
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'item_create') && HouseholdPermissions::allowedItems($household, $request->user()) === null, 403);

            if (($data['default_type'] ?? 'occasional') === 'monthly') {
                abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            }
            $item = ExpenseItem::create(['household_id' => $household->id, 'name' => $name, 'name_key' => mb_strtolower($name), 'default_type' => $data['default_type'] ?? 'occasional']);

            return $item;
        });

        if ($request->input('return_to') === 'expenses') {
            return back()->with('created_expense_item_id', $item->id);
        }

        return to_route('items.index');
    }

    public function update(Request $request, ExpenseItem $item): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household && $item->household_id === $household->id, 404);
        abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $item->id), 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'default_type' => ['sometimes', Rule::in(['occasional', 'monthly', 'unspecified'])]]);
        $name = trim($data['name']);
        validator(['name' => mb_strtolower($name)], ['name' => [Rule::unique('expense_items', 'name_key')->where('household_id', $household->id)->ignore($item->id)]], ['name.unique' => 'An item with this name already exists.'])->validate();
        DB::transaction(function () use ($request, $household, $item, $name, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'item_edit'), 403);
            $item = ExpenseItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $item->id), 404);
            $type = $data['default_type'] ?? $item->default_type;
            if ($type !== 'monthly' && $item->monthlyBill()->exists()) {
                throw ValidationException::withMessages(['default_type' => 'This item has a monthly bill and cannot be changed to another type.']);
            }
            if ($type === 'monthly' && $item->default_type !== 'monthly') {
                if (ShoppingListItem::where('expense_item_id', $item->id)->exists()) {
                    throw ValidationException::withMessages(['default_type' => 'This item has shopping records and cannot be changed to monthly.']);
                }
                abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            }
            $item->update(['name' => $name, 'name_key' => mb_strtolower($name), 'default_type' => $type]);
            Expense::withTrashed()->where('expense_item_id', $item->id)->update(['description' => $name]);
        });

        return to_route('items.index');
    }

    public function destroy(Request $request, ExpenseItem $item): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household && $item->household_id === $household->id, 404);
        abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $item->id), 404);
        DB::transaction(function () use ($request, $item, $household) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'item_delete'), 403);
            $item = ExpenseItem::where('household_id', $household->id)->whereKey($item->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $item->id), 404);
            if (Expense::withTrashed()->where('expense_item_id', $item->id)->exists() || MonthlyBill::where('expense_item_id', $item->id)->exists() || ShoppingListItem::where('expense_item_id', $item->id)->exists()) {
                throw ValidationException::withMessages(['item' => 'This item is used by an expense, including expenses in Trash.']);
            }
            $item->delete();
        });

        return to_route('items.index');
    }
}
