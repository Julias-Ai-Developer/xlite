<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\ShoppingListItem;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use App\Support\MoneyAmount;
use App\Support\ResolveExpenseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShoppingListController extends Controller
{
    public function index(Request $request): Response
    {
        $household = CurrentHousehold::get($request);
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());

        $query = ShoppingListItem::where('shopping_list_items.household_id', $household->id)
            ->whereHas('item', fn ($q) => $q->where('default_type', '!=', 'monthly'))
            ->when($allowed !== null, fn ($q) => $q->whereIn('shopping_list_items.expense_item_id', $allowed));
        $groups = (clone $query)->join('expense_items', 'expense_items.id', '=', 'shopping_list_items.expense_item_id')
            ->select('shopping_list_items.expense_item_id', 'expense_items.name')
            ->selectRaw('MAX(CASE WHEN shopping_list_items.bought_at IS NULL THEN 1 ELSE 0 END) as has_active, SUM(CASE WHEN shopping_list_items.bought_at IS NULL THEN 1 ELSE 0 END) as active_count, SUM(CASE WHEN shopping_list_items.bought_at IS NOT NULL THEN 1 ELSE 0 END) as bought_count')
            ->groupBy('shopping_list_items.expense_item_id', 'expense_items.name')
            ->orderByDesc('has_active')->orderBy('expense_items.name')->orderBy('shopping_list_items.expense_item_id')
            ->toBase()->paginate(20)->withQueryString();
        $ranked = (clone $query)->whereIn('shopping_list_items.expense_item_id', $groups->getCollection()->pluck('expense_item_id'))
            ->select('shopping_list_items.*')->selectRaw('ROW_NUMBER() OVER (PARTITION BY shopping_list_items.expense_item_id ORDER BY CASE WHEN shopping_list_items.bought_at IS NULL THEN 0 ELSE 1 END, shopping_list_items.id DESC) as history_rank');
        $shopping = ShoppingListItem::query()->fromSub($ranked->toBase(), 'shopping_list_items')->where('history_rank', '<=', 20)
            ->with(['item:id,name', 'expense:id,amount,expense_date,deleted_at,description'])->orderBy('bought_at')->latest('id')->get();

        return Inertia::render('ShoppingList', [
            'household' => $household,
            'items' => ExpenseItem::where('household_id', $household->id)->where('default_type', '!=', 'monthly')->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('name')->get(['id', 'name']),
            'shopping' => $shopping,
            'shoppingSummaries' => $groups->getCollection()->map(fn ($group) => ['id' => $group->expense_item_id, 'active_count' => (int) $group->active_count, 'bought_count' => (int) $group->bought_count]),
            'shoppingPages' => ['current_page' => $groups->currentPage(), 'last_page' => $groups->lastPage(), 'links' => $groups->linkCollection()],
        ]);
    }

    public function history(Request $request, ExpenseItem $item): JsonResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household !== null, 403);
        CurrentHousehold::verifyTarget($request, $household);
        abort_unless($item->household_id === $household->id && $item->default_type !== 'monthly' && HouseholdPermissions::canAccessItem($household, $request->user(), $item->id), 404);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $rows = ShoppingListItem::where('household_id', $household->id)->where('expense_item_id', $item->id)
            ->with(['item:id,name', 'expense:id,amount,expense_date,deleted_at,description'])
            ->orderByRaw('CASE WHEN bought_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('id')->paginate(20);

        return response()->json(['entries' => $rows->items(), 'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]);
    }

    public function save(Request $request, ?ShoppingListItem $shopping = null): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        if ($shopping?->exists) {
            abort_unless($shopping->household_id === $household->id && HouseholdPermissions::canAccessItem($household, $request->user(), $shopping->expense_item_id), 404);
        }
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());
        $data = $request->validate(['expense_item_id' => ['nullable', 'required_without:expense_item_name', 'integer', Rule::exists('expense_items', 'id')->where('household_id', $household->id)->where(fn ($q) => $allowed === null ? $q : $q->whereIn('id', $allowed))], 'expense_item_name' => ['nullable', 'required_without:expense_item_id', 'string', 'max:255'], 'expected_amount' => ['required', 'string']]);
        DB::transaction(function () use ($household, $request, $shopping, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            CurrentHousehold::verifyTarget($request, $household);
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'shopping_manage'), 403);
            $item = ResolveExpenseItem::fromInput($household, $request->user(), $data);
            if ($item->default_type === 'monthly') {
                throw ValidationException::withMessages(['expense_item_id' => 'Monthly items are managed in Monthly bills. Select an occasional item.']);
            }
            $amount = MoneyAmount::toMinor($data['expected_amount'], $household->currency);
            if ($amount === null) {
                throw ValidationException::withMessages(['expected_amount' => 'Enter a valid positive amount.']);
            }
            if ($shopping?->exists) {
                $shopping = ShoppingListItem::where('household_id', $household->id)->whereKey($shopping->id)->lockForUpdate()->firstOrFail();
                abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $shopping->expense_item_id), 404);
                abort_if($shopping->bought_at !== null, 422);
            }
            $duplicate = ShoppingListItem::where('household_id', $household->id)->where('expense_item_id', $item->id)->whereNull('bought_at')->when($shopping?->id, fn ($q) => $q->where('id', '!=', $shopping->id))->exists();
            if ($duplicate && (! $shopping?->exists || (int) $shopping->expense_item_id !== (int) $item->id)) {
                throw ValidationException::withMessages(['expense_item_id' => 'This item is already on the shopping list. Open its details to edit the existing entry.']);
            }
            ShoppingListItem::updateOrCreate(['id' => $shopping?->id], ['household_id' => $household->id, 'expense_item_id' => $item->id, 'expected_amount' => $amount]);
        });

        return back();
    }

    public function buy(Request $request, ShoppingListItem $shopping): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($shopping->household_id === $household->id && HouseholdPermissions::canAccessItem($household, $request->user(), $shopping->expense_item_id), 404);
        abort_unless(HouseholdPermissions::can($household, $request->user(), 'expense_create'), 403);
        $data = $request->validate(['amount' => ['required', 'string'], 'expense_date' => ['required', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:5000']]);
        DB::transaction(function () use ($household, $request, $shopping, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'shopping_buy') && HouseholdPermissions::can($household, $request->user(), 'expense_create') && HouseholdPermissions::canAccessItem($household, $request->user(), $shopping->expense_item_id), 403);
            $shopping = ShoppingListItem::where('household_id', $household->id)->whereKey($shopping->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $shopping->expense_item_id), 404);
            if ($shopping->item->default_type === 'monthly') {
                throw ValidationException::withMessages(['amount' => 'Monthly items are managed in Monthly bills.']);
            }
            if ($shopping->bought_at !== null) {
                throw ValidationException::withMessages(['amount' => 'This item has already been marked as bought.']);
            }
            $amount = MoneyAmount::toMinor($data['amount'], $household->currency);
            if ($amount === null) {
                throw ValidationException::withMessages(['amount' => 'Enter a valid positive amount.']);
            }
            $expense = Expense::create(['household_id' => $household->id, 'expense_item_id' => $shopping->expense_item_id, 'payer_id' => $request->user()->id, 'created_by' => $request->user()->id, 'amount' => $amount, 'currency' => $household->currency, 'expense_date' => $data['expense_date'], 'notes' => $data['notes'] ?? null, 'description' => $shopping->item->name, 'expense_type' => 'occasional']);
            $shopping->update(['expense_id' => $expense->id, 'bought_at' => now()]);
        });

        return back();
    }

    public function destroy(Request $request, ShoppingListItem $shopping): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($shopping->household_id === $household->id && HouseholdPermissions::canAccessItem($household, $request->user(), $shopping->expense_item_id), 404);
        DB::transaction(function () use ($household, $request, $shopping) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'shopping_manage'), 403);
            $shopping = ShoppingListItem::where('household_id', $household->id)->whereKey($shopping->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $shopping->expense_item_id), 404);
            $shopping->delete();
        });

        return back();
    }
}
