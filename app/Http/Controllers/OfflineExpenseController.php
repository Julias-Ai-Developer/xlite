<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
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
        $visible = $memberships->filter(fn ($household) => $household->pivot->role === 'owner' || in_array('expenses', HouseholdPermissions::decodeModules($household->pivot->modules), true));
        $visibleHouseholds = $visible->pluck('id')->values();
        $eligible = $visible->filter(fn ($household) => $household->pivot->role === 'owner' || in_array('expense_create', HouseholdPermissions::decode($household->pivot->permissions), true));
        $items = ExpenseItem::whereIn('household_id', $eligible->pluck('id'))->orderBy('name')->get(['id', 'household_id', 'name'])->groupBy('household_id');
        $households = $eligible->map(fn ($household) => [
            'id' => $household->id,
            'name' => $household->name,
            'currency' => $household->currency,
            'digits' => Currency::of($household->currency)->getDefaultFractionDigits(),
            'items' => ($items->get($household->id) ?? collect())->map(fn ($item) => ['id' => $item->id, 'name' => $item->name])->values(),
        ])->values();

        return response()->json(['user' => ['id' => $user->id, 'name' => $user->name], 'households' => $households, 'visible_expense_household_ids' => $visibleHouseholds, 'csrf' => csrf_token()])->header('Cache-Control', 'no-store');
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
            abort_unless($household->currency === $data['currency'], 409, 'The household currency changed. Review this entry before recording it again.');
            $item = ExpenseItem::where('household_id', $household->id)->whereKey($data['expense_item_id'])->lockForUpdate()->first();
            abort_unless($item, 422, 'This expense item no longer exists.');
            $amount = MoneyAmount::toMinor($data['amount'], $household->currency);
            abort_unless($amount !== null, 422, 'The expense amount is invalid.');
            $expense = Expense::create(['household_id' => $household->id, 'expense_item_id' => $item->id, 'description' => $item->name, 'amount' => $amount, 'currency' => $household->currency, 'expense_date' => $data['expense_date'], 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id, 'payer_id' => $request->user()->id]);
            DB::table('offline_expense_receipts')->insert(['id' => $data['id'], 'user_id' => $request->user()->id, 'household_id' => $household->id, 'expense_id' => $expense->id, 'created_at' => now()]);

            return response()->json(['status' => 'synced']);
        });
    }
}
