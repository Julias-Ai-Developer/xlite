<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Household;
use App\Models\MonthlyBill;
use App\Support\CurrencyCatalog;
use App\Support\CurrencyConversion;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use App\Support\MonthlyBilling;
use Brick\Math\BigInteger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CurrencyController extends Controller
{
    public function edit(Request $request): Response
    {
        $household = CurrentHousehold::get($request);
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());

        return Inertia::render('settings/Currency', [
            'household' => $household,
            'planningCount' => $household ? DB::table('monthly_bills')->where('household_id', $household->id)->count() + DB::table('shopping_list_items')->where('household_id', $household->id)->count() : 0,
            'expenseCount' => $household ? Expense::withTrashed()->where('household_id', $household->id)->when($allowed !== null, fn ($query) => $query->whereIn('expense_item_id', $allowed))->count() : 0,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $current = CurrentHousehold::get($request);
        abort_unless($current !== null, 403);
        $data = $request->validate([
            'household_id' => ['required', 'integer'],
            'source_currency' => ['required', Rule::in(CurrencyCatalog::codes())],
            'currency' => ['required', Rule::in(CurrencyCatalog::codes())],
            'expense_count' => ['required', 'integer', 'min:0'],
            'rate' => ['nullable', 'string', 'max:25'],
            'confirmation' => ['nullable', 'boolean'],
        ]);
        if ((int) $data['household_id'] !== $current->id) {
            throw ValidationException::withMessages(['currency' => 'The selected household changed. Reload and try again.']);
        }
        DB::transaction(function () use ($request, $current, $data) {
            $household = Household::whereKey($current->id)->lockForUpdate()->firstOrFail();
            abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            if ($household->currency !== $data['source_currency']) {
                throw ValidationException::withMessages(['currency' => 'The household currency changed. Reload and try again.']);
            }
            if ($household->currency === $data['currency']) {
                return;
            }
            $expenses = Expense::withTrashed()->where('household_id', $household->id)->orderBy('id')->lockForUpdate()->get();
            if ($expenses->count() !== (int) $data['expense_count']) {
                throw ValidationException::withMessages(['currency' => 'The number of expenses changed. Review the updated count and try again.']);
            }
            $plans = DB::table('monthly_bills')->where('household_id', $household->id)->get()->map(fn ($r) => ['table' => 'monthly_bills', 'row' => $r])->concat(DB::table('shopping_list_items')->where('household_id', $household->id)->get()->map(fn ($r) => ['table' => 'shopping_list_items', 'row' => $r]));
            if ($expenses->isNotEmpty() || $plans->isNotEmpty()) {
                if (! ($data['confirmation'] ?? false)) {
                    throw ValidationException::withMessages(['confirmation' => 'Confirm the conversion before continuing.']);
                }
                $rate = $data['rate'] ?? '';
                if (! CurrencyConversion::validRate($rate)) {
                    throw ValidationException::withMessages(['rate' => 'Enter a positive exchange rate with up to 12 decimal places.']);
                }
                $billModels = MonthlyBill::where('household_id', $household->id)->with('periods')->get()->keyBy('id');
                $paidGroups = DB::table('bill_payment_allocations as a')->join('expenses as e', 'e.id', '=', 'a.expense_id')
                    ->where('e.household_id', $household->id)->whereNull('e.deleted_at')
                    ->select('a.monthly_bill_id', 'a.month')->selectRaw('SUM(a.amount) as total')
                    ->groupBy('a.monthly_bill_id', 'a.month')->get()->map(function ($row) use ($billModels) {
                        $bill = $billModels->get($row->monthly_bill_id);

                        return ['bill_id' => $row->monthly_bill_id, 'month' => $row->month, 'paid' => (string) $row->total, 'expected' => MonthlyBilling::amountFor($bill, $row->month)];
                    });
                $conversion = DB::table('currency_conversions')->insertGetId([
                    'household_id' => $household->id, 'actor_id' => $request->user()->id,
                    'from_currency' => $household->currency, 'to_currency' => $data['currency'],
                    'exchange_rate' => $rate, 'expense_count' => $expenses->count(), 'created_at' => now(),
                ]);
                foreach ($expenses as $expense) {
                    if ($expense->currency !== $household->currency) {
                        throw ValidationException::withMessages(['currency' => 'Some expenses have a different currency. The conversion was not applied.']);
                    }
                    $converted = CurrencyConversion::convert($expense->amount, $household->currency, $data['currency'], $rate);
                    if ($converted === null) {
                        throw ValidationException::withMessages(['rate' => 'This rate would round an expense to zero or exceed the supported amount. No changes were made.']);
                    }
                    $allocations = DB::table('bill_payment_allocations')->where('expense_id', $expense->id)->get();
                    if ($allocations->isNotEmpty()) {
                        $sum = BigInteger::zero();
                        foreach ($allocations as $allocation) {
                            $part = CurrencyConversion::convert($allocation->amount, $household->currency, $data['currency'], $rate);
                            if ($part === null) {
                                throw ValidationException::withMessages(['rate' => 'The rate cannot represent a bill allocation. No changes were made.']);
                            }
                            DB::table('bill_payment_allocations')->where('id', $allocation->id)->update(['amount' => $part]);
                            $sum = $sum->plus($part);
                        }
                        if ((string) $sum !== $converted) {
                            throw ValidationException::withMessages(['rate' => 'This rate would round the payment allocations differently from the payment total. No changes were made.']);
                        }
                        $converted = (string) $sum;
                        if (strlen($converted) > 15) {
                            throw ValidationException::withMessages(['rate' => 'The converted payment is too large. No changes were made.']);
                        }
                    }
                    DB::table('currency_conversion_entries')->insert([
                        'currency_conversion_id' => $conversion, 'expense_id' => $expense->id,
                        'old_amount' => $expense->amount, 'new_amount' => $converted,
                        'was_trashed' => $expense->trashed(),
                    ]);
                    $expense->forceFill(['amount' => $converted, 'currency' => $data['currency']])->save();
                }
                foreach (DB::table('bill_amount_periods')->whereIn('monthly_bill_id', DB::table('monthly_bills')->where('household_id', $household->id)->select('id'))->get() as $period) {
                    $periodAmount = CurrencyConversion::convert((string) $period->amount, $household->currency, $data['currency'], $rate);
                    if ($periodAmount === null) {
                        throw ValidationException::withMessages(['rate' => 'The rate cannot represent a monthly amount. No changes were made.']);
                    }
                    DB::table('bill_amount_periods')->where('id', $period->id)->update(['amount' => $periodAmount]);
                }
                foreach ($plans as $plan) {
                    $converted = CurrencyConversion::convert((string) $plan['row']->expected_amount, $household->currency, $data['currency'], $rate);
                    if ($converted === null) {
                        throw ValidationException::withMessages(['rate' => 'The rate cannot represent a planned amount. No changes were made.']);
                    }
                    DB::table($plan['table'])->where('id', $plan['row']->id)->update(['expected_amount' => $converted]);
                }
                $convertedBills = MonthlyBill::where('household_id', $household->id)->with('periods')->get()->keyBy('id');
                foreach ($paidGroups as $group) {
                    $targetPaid = CurrencyConversion::convert($group['paid'], $household->currency, $data['currency'], $rate);
                    $actualPaid = (string) DB::table('bill_payment_allocations as a')->join('expenses as e', 'e.id', '=', 'a.expense_id')
                        ->where('a.monthly_bill_id', $group['bill_id'])->where('a.month', $group['month'])->whereNull('e.deleted_at')->sum('a.amount');
                    $targetExpected = MonthlyBilling::amountFor($convertedBills->get($group['bill_id']), $group['month']);
                    $wasPaid = BigInteger::of($group['paid'])->isGreaterThanOrEqualTo($group['expected']);
                    $isPaid = BigInteger::of($actualPaid)->isGreaterThanOrEqualTo($targetExpected);
                    if ($targetPaid === null || $targetPaid !== $actualPaid || $wasPaid !== $isPaid) {
                        throw ValidationException::withMessages(['rate' => 'This rate would change a monthly bill balance through rounding. No changes were made.']);
                    }
                }
            }
            $household->update(['currency' => $data['currency']]);
        });

        return to_route('currency.edit');
    }
}
