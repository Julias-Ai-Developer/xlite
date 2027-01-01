<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Household;
use App\Support\CurrencyCatalog;
use App\Support\CurrencyConversion;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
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
            if ($expenses->isNotEmpty()) {
                if (! ($data['confirmation'] ?? false)) {
                    throw ValidationException::withMessages(['confirmation' => 'Confirm the conversion before continuing.']);
                }
                $rate = $data['rate'] ?? '';
                if (! CurrencyConversion::validRate($rate)) {
                    throw ValidationException::withMessages(['rate' => 'Enter a positive exchange rate with up to 12 decimal places.']);
                }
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
                    DB::table('currency_conversion_entries')->insert([
                        'currency_conversion_id' => $conversion, 'expense_id' => $expense->id,
                        'old_amount' => $expense->amount, 'new_amount' => $converted,
                        'was_trashed' => $expense->trashed(),
                    ]);
                    $expense->forceFill(['amount' => $converted, 'currency' => $data['currency']])->save();
                }
            }
            $household->update(['currency' => $data['currency']]);
        });

        return to_route('currency.edit');
    }
}
