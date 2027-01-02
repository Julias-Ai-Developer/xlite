<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\HouseholdRole;
use App\Support\HouseholdPermissions;
use App\Support\MoneyAmount;
use Brick\Money\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfflineExpenseController extends Controller
{
    public function context(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberships = $user->households()->get();
        $roles = HouseholdRole::whereIn('id', $memberships->pluck('pivot.household_role_id')->filter())->get()->keyBy('id');
        /** @return array{modules: list<string>, permissions: list<string>} */
        $access = function ($household) use ($roles): array {
            if ($household->pivot->role === 'owner') {
                return ['modules' => array_keys(HouseholdPermissions::MODULES), 'permissions' => HouseholdPermissions::defaults()];
            }
            if (! $household->pivot->household_role_id) {
                return ['modules' => HouseholdPermissions::decodeModules($household->pivot->modules), 'permissions' => HouseholdPermissions::decode($household->pivot->permissions)];
            }
            $role = $roles->get($household->pivot->household_role_id);

            return $role && $role->household_id === $household->id ? ['modules' => $role->modules, 'permissions' => $role->permissions] : ['modules' => [], 'permissions' => []];
        };
        $visible = $memberships->filter(fn ($household) => in_array('expenses', $access($household)['modules'], true));
        $visibleHouseholds = $visible->pluck('id')->values();
        $itemAccess = $visible->mapWithKeys(fn ($household) => [$household->id => HouseholdPermissions::decodeAllowedItems($household->pivot->role, $household->pivot->allowed_item_ids)]);
        $eligible = $visible->filter(fn ($household) => in_array('expense_create', $access($household)['permissions'], true));
        $items = ExpenseItem::whereIn('household_id', $eligible->pluck('id'))->where('default_type', '!=', 'monthly')->orderBy('name')->get(['id', 'household_id', 'name'])->groupBy('household_id');
        $households = $eligible->map(fn ($household) => [
            'id' => $household->id,
            'name' => $household->name,
            'currency' => $household->currency,
            'digits' => Currency::of($household->currency)->getDefaultFractionDigits(),
            'items' => ($items->get($household->id) ?? collect())->filter(fn ($item) => $itemAccess[$household->id] === null || in_array($item->id, $itemAccess[$household->id], true))->map(fn ($item) => ['id' => $item->id, 'name' => $item->name])->values(),
        ])->values();

        return response()->json(['user' => ['id' => $user->id, 'name' => $user->name], 'households' => $households, 'visible_expense_household_ids' => $visibleHouseholds, 'item_access' => $itemAccess, 'csrf' => csrf_token()])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'uuid'], 'user_id' => ['required', 'integer'],
            'household_id' => ['required', 'integer'], 'currency' => ['required', 'string', 'size:3'],
            'expense_item_id' => ['required', 'integer'], 'amount' => ['required', 'string'],
            'expense_date' => ['required', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        abort_unless((int) $data['user_id'] === $request->user()->id, 403, 'Sign in as the person who recorded this expense.');

        return DB::transaction(function () use ($request, $data) {
            $household = Household::whereKey($data['household_id'])->lockForUpdate()->first();
            $receipt = DB::table('offline_expense_receipts')->where('id', $data['id'])->first();
            if ($receipt) {
                abort_unless((int) $receipt->user_id === $request->user()->id && (int) $receipt->household_id === (int) $data['household_id'], 409, 'This offline entry ID is already in use.');

                return response()->json(['status' => 'synced']);
            }
            abort_unless($household && HouseholdPermissions::can($household, $request->user(), 'expense_create'), 403, 'You no longer have permission to add expenses to this household.');
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), (int) $data['expense_item_id']), 403, 'You no longer have access to this expense item.');
            abort_unless($household->currency === $data['currency'], 409, 'The household currency changed. Review this entry before recording it again.');
            $item = ExpenseItem::where('household_id', $household->id)->whereKey($data['expense_item_id'])->lockForUpdate()->first();
            abort_unless($item !== null, 422, 'This expense item no longer exists.');
            abort_unless($item->default_type !== 'monthly', 422, 'Record monthly payments in Monthly bills.');
            $amount = MoneyAmount::toMinor($data['amount'], $household->currency);
            abort_unless($amount !== null, 422, 'The expense amount is invalid.');
            $expense = Expense::create(['household_id' => $household->id, 'expense_item_id' => $item->id, 'description' => $item->name, 'amount' => $amount, 'currency' => $household->currency, 'expense_date' => $data['expense_date'], 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id, 'payer_id' => $request->user()->id, 'expense_type' => $item->default_type === 'unspecified' ? 'unspecified' : 'occasional']);
            DB::table('offline_expense_receipts')->insert(['id' => $data['id'], 'user_id' => $request->user()->id, 'household_id' => $household->id, 'expense_id' => $expense->id, 'created_at' => now()]);

            return response()->json(['status' => 'synced']);
        });
    }
}
