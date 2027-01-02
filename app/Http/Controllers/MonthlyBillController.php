<?php

namespace App\Http\Controllers;

use App\Models\BillPaymentAllocation;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\MonthlyBill;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use App\Support\MoneyAmount;
use App\Support\MonthlyBilling;
use App\Support\ResolveExpenseItem;
use Brick\Math\BigInteger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MonthlyBillController extends Controller
{
    public function index(Request $request): Response
    {
        $household = CurrentHousehold::get($request);
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $date = Carbon::createFromFormat('!Y-m', $month);
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());
        $bills = MonthlyBill::where('household_id', $household->id)->whereHas('item', fn ($q) => $q->where('default_type', 'monthly'))->when($allowed !== null, fn ($q) => $q->whereIn('expense_item_id', $allowed))->with(['item:id,name', 'periods'])->orderBy('id')->get();
        $allPayments = BillPaymentAllocation::whereIn('monthly_bill_id', $bills->pluck('id'))->whereHas('expense')->get()->groupBy('monthly_bill_id');
        $paidByBill = $allPayments->map(fn ($rows) => $rows->groupBy('month')->map(fn ($group) => (string) $group->reduce(fn ($sum, $a) => $sum->plus($a->amount), BigInteger::zero())));
        $overdue = [];
        foreach ($bills as $bill) {
            $cursor = Carbon::parse($bill->start_month)->startOfMonth();
            while ($cursor->lt(now()->startOfMonth()) && ($bill->end_month === null || $cursor->toDateString() <= $bill->end_month)) {
                $sum = BigInteger::of($paidByBill[$bill->id][$cursor->toDateString()] ?? '0');
                $expected = MonthlyBilling::amountFor($bill, $cursor->toDateString());
                if ($sum->isLessThan($expected)) {
                    $overdue[] = ['bill_id' => $bill->id, 'name' => $bill->item->name, 'month' => $cursor->format('Y-m'), 'remaining' => (string) BigInteger::of($expected)->minus($sum)];
                }
                $cursor->addMonth();
            }
        }

        return Inertia::render('MonthlyBills', ['household' => $household, 'month' => $month, 'overdue' => $overdue, 'bills' => $bills->map(function ($bill) use ($date, $paidByBill) {
            $months = $paidByBill[$bill->id] ?? collect();
            $amount = (string) ($months[$date->toDateString()] ?? '0');
            $expected = MonthlyBilling::amountFor($bill, $date->toDateString());
            $due = $date->copy()->day(min($bill->due_day, $date->daysInMonth));
            $status = $date->toDateString() < $bill->start_month ? 'Not started' : (($bill->end_month !== null && $date->toDateString() > $bill->end_month) ? 'Ended' : (BigInteger::of($amount)->isGreaterThanOrEqualTo($expected) ? 'Paid' : (BigInteger::of($amount)->isGreaterThan(0) ? 'Partly paid' : ($due->isPast() || $due->isToday() ? 'Due' : 'Upcoming'))));

            return [...$bill->toArray(), 'next_unpaid_month' => MonthlyBilling::nextUnpaid($bill, $months->all()), 'expected_amount' => $expected, 'paid_months' => $months, 'paid' => $amount, 'status' => $status, 'due_date' => $due->toDateString()];
        }), 'items' => ExpenseItem::where('household_id', $household->id)->where('default_type', 'monthly')->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('name')->get(['id', 'name'])]);
    }

    public function save(Request $request, ?MonthlyBill $bill = null): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
        if ($bill?->exists) {
            abort_unless($bill->household_id === $household->id, 404);
        }
        $data = $request->validate(['expense_item_id' => ['nullable', 'required_without:expense_item_name', 'integer', Rule::exists('expense_items', 'id')->where('household_id', $household->id)], 'expense_item_name' => ['nullable', 'required_without:expense_item_id', 'string', 'max:255'], 'expected_amount' => ['required', 'string'], 'due_day' => ['sometimes', 'integer', 'between:1,31'], 'start_month' => ['required', 'date_format:Y-m', 'after_or_equal:1900-01'], 'effective_month' => ['nullable', 'date_format:Y-m', 'after_or_equal:1900-01']]);
        if ($bill?->exists && $bill->expense_item_id !== (int) ($data['expense_item_id'] ?? 0)) {
            throw ValidationException::withMessages(['expense_item_id' => 'The item cannot be changed after a bill is created.']);
        }
        if ($bill?->exists && BillPaymentAllocation::where('monthly_bill_id', $bill->id)->where('month', '<', $data['start_month'].'-01')->exists()) {
            throw ValidationException::withMessages(['start_month' => 'The start month cannot be after an existing payment.']);
        }
        DB::transaction(function () use ($request, $household, $bill, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            CurrentHousehold::verifyTarget($request, $household);
            abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            $amount = MoneyAmount::toMinor($data['expected_amount'], $household->currency);
            if ($amount === null) {
                throw ValidationException::withMessages(['expected_amount' => 'Enter a valid positive amount.']);
            }
            $isNewBill = ! ($bill?->exists);
            $item = ResolveExpenseItem::fromInput($household, $request->user(), $data);
            if (! $item->wasRecentlyCreated && $item->default_type !== 'monthly') {
                throw ValidationException::withMessages(['expense_item_id' => 'Only monthly items can be used for monthly bills. Change the item type in Expense items first.']);
            }
            if (MonthlyBill::where('household_id', $household->id)->where('expense_item_id', $item->id)->when($bill?->id, fn ($q) => $q->where('id', '!=', $bill->id))->exists()) {
                throw ValidationException::withMessages(['expense_item_id' => 'A monthly bill already exists for this item.']);
            }
            if ($bill?->exists && $bill->start_month !== $data['start_month'].'-01') {
                throw ValidationException::withMessages(['start_month' => 'The start month cannot be changed after creation.']);
            }
            $bill = MonthlyBill::updateOrCreate(['id' => $bill?->id], ['household_id' => $household->id, 'expense_item_id' => $item->id, 'expected_amount' => $amount, 'due_day' => $data['due_day'] ?? 1, 'start_month' => $data['start_month'].'-01']);
            MonthlyBilling::configure($bill, $amount, $isNewBill ? $data['start_month'] : ($data['effective_month'] ?? $data['start_month']));
            $item->update(['default_type' => 'monthly']);
        });

        return back();
    }

    public function end(Request $request, MonthlyBill $bill): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($bill->household_id === $household->id, 404);
        $data = $request->validate(['end_month' => ['nullable', 'date_format:Y-m']]);
        DB::transaction(function () use ($request, $household, $bill, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            $bill = MonthlyBill::where('household_id', $household->id)->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $end = ! empty($data['end_month']) ? $data['end_month'].'-01' : null;
            if ($end !== null && $end < $bill->start_month) {
                throw ValidationException::withMessages(['end_month' => 'The end month cannot be before the start month.']);
            }
            if ($end !== null && BillPaymentAllocation::where('monthly_bill_id', $bill->id)->where('month', '>', $end)->exists()) {
                throw ValidationException::withMessages(['end_month' => 'The end month cannot be before a recorded payment, including one in Trash.']);
            }
            $bill->update(['end_month' => $end]);
        });

        return back();
    }

    public function pay(Request $request, MonthlyBill $bill): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($bill->household_id === $household->id && HouseholdPermissions::canAccessItem($household, $request->user(), $bill->expense_item_id), 404);
        abort_unless(HouseholdPermissions::can($household, $request->user(), 'expense_create'), 403);
        $data = $request->validate(['expense_date' => ['required', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:5000'], 'amount' => ['nullable', 'string'], 'start_month' => ['required_with:amount', 'date_format:Y-m'], 'allocations' => ['required_without:amount', 'array', 'min:1', 'max:120'], 'allocations.*.month' => ['required', 'date_format:Y-m', 'distinct'], 'allocations.*.amount' => ['required', 'string']]);
        DB::transaction(function () use ($request, $household, $bill, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'bill_pay') && HouseholdPermissions::can($household, $request->user(), 'expense_create') && HouseholdPermissions::canAccessItem($household, $request->user(), $bill->expense_item_id), 403);
            $bill = MonthlyBill::where('household_id', $household->id)->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($bill->item->default_type !== 'monthly') {
                throw ValidationException::withMessages(['amount' => 'Only monthly items can be paid from Monthly bills.']);
            }
            $sum = BigInteger::zero();
            $allocations = [];
            foreach ($data['allocations'] ?? [] as $i => $allocation) {
                $amount = MoneyAmount::toMinor($allocation['amount'], $household->currency);
                if ($amount === null) {
                    throw ValidationException::withMessages(["allocations.$i.amount" => 'Enter a valid positive amount.']);
                }
                $sum = $sum->plus($amount);
                $allocations[] = ['month' => $allocation['month'].'-01', 'amount' => $amount];
            }
            if ($sum->isZero() || strlen((string) $sum) > 15) {
                throw ValidationException::withMessages(['amount' => 'Enter a valid payment amount.']);
            }
            $nextMonth = MonthlyBilling::nextUnpaid($bill);
            if ($nextMonth === null) {
                throw ValidationException::withMessages(['amount' => 'This bill has ended and has no unpaid months.']);
            }
            if (! empty($data['amount'])) {
                $total = MoneyAmount::toMinor($data['amount'], $household->currency);
                if ($total === null || $total !== (string) $sum) {
                    throw ValidationException::withMessages(['amount' => 'The payment total must match its allocations.']);
                }
                if ($data['start_month'] !== $nextMonth) {
                    throw ValidationException::withMessages(['start_month' => 'The next unpaid month changed. Refresh and review the payment.']);
                }
            }
            $automatic = MonthlyBilling::allocate($bill, $nextMonth, (string) $sum);
            $normalised = array_map(fn ($a) => ['month' => substr($a['month'], 0, 7), 'amount' => $a['amount']], $allocations);
            if ($normalised !== $automatic) {
                throw ValidationException::withMessages(['amount' => 'The bill or payments changed. Refresh the page and review the allocation.']);
            }
            $expense = Expense::create(['household_id' => $household->id, 'expense_item_id' => $bill->expense_item_id, 'payer_id' => $request->user()->id, 'created_by' => $request->user()->id, 'amount' => (string) $sum, 'currency' => $household->currency, 'expense_date' => $data['expense_date'], 'notes' => $data['notes'] ?? null, 'description' => $bill->item->name, 'expense_type' => 'monthly']);
            foreach ($allocations as $allocation) {
                BillPaymentAllocation::create([...$allocation, 'monthly_bill_id' => $bill->id, 'expense_id' => $expense->id]);
            }
        });

        return back();
    }
}
