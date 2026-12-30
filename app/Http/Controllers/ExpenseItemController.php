<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Support\CurrentHousehold;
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

        return Inertia::render('ExpenseItems', ['household' => $household, 'items' => $household ? ExpenseItem::where('household_id', $household->id)->orderBy('name')->get(['id', 'name']) : []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household !== null, 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $name = trim($data['name']);
        validator(['name' => mb_strtolower($name)], ['name' => [Rule::unique('expense_items', 'name_key')->where('household_id', $household->id)]], ['name.unique' => 'An item with this name already exists.'])->validate();
        $item = ExpenseItem::create(['household_id' => $household->id, 'name' => $name, 'name_key' => mb_strtolower($name)]);

        if ($request->input('return_to') === 'expenses') {
            return back()->with('created_expense_item_id', $item->id);
        }

        return to_route('items.index');
    }

    public function update(Request $request, ExpenseItem $item): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household && $item->household_id === $household->id, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $name = trim($data['name']);
        validator(['name' => mb_strtolower($name)], ['name' => [Rule::unique('expense_items', 'name_key')->where('household_id', $household->id)->ignore($item->id)]], ['name.unique' => 'An item with this name already exists.'])->validate();
        DB::transaction(function () use ($item, $name) {
            $item = ExpenseItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $item->update(['name' => $name, 'name_key' => mb_strtolower($name)]);
            Expense::withTrashed()->where('expense_item_id', $item->id)->update(['description' => $name]);
        });

        return to_route('items.index');
    }

    public function destroy(Request $request, ExpenseItem $item): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household && $item->household_id === $household->id, 404);
        DB::transaction(function () use ($item, $household) {
            $item = ExpenseItem::where('household_id', $household->id)->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if (Expense::withTrashed()->where('expense_item_id', $item->id)->exists()) {
                throw ValidationException::withMessages(['item' => 'This item is used by an expense, including expenses in Trash.']);
            }
            $item->delete();
        });

        return to_route('items.index');
    }
}
