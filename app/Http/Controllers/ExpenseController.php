<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\MonthlyBill;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use App\Support\MoneyAmount;
use App\Support\MonthlyBilling;
use Brick\Math\BigInteger;
use Brick\Money\Currency;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $household = CurrentHousehold::get($request);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'period' => ['nullable', Rule::in(['month', 'all', 'today', 'yesterday', 'custom'])], 'month' => ['nullable', 'date_format:Y-m'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $filters['period'] = $filters['period'] ?? (isset($filters['from']) || isset($filters['to']) ? 'custom' : 'month');
        $filters['month'] = $filters['month'] ?? now()->format('Y-m');
        $query = Expense::query()->where('expenses.household_id', $household?->id);
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());
        if ($allowed !== null) {
            $query->whereIn('expenses.expense_item_id', $allowed);
        }
        if (! empty($filters['search'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['search']).'%';
            $query->where(function ($query) use ($term) {
                $query->where('expenses.description', 'like', $term)
                    ->orWhereHas('item', fn ($item) => $item->where('name', 'like', $term))
                    ->orWhere(function ($query) use ($term) {
                        $query->where(function ($query) {
                            $query->whereNull('expenses.description')->orWhereRaw("TRIM(expenses.description) = ''");
                        })->whereHas('category', fn ($category) => $category->where('name', 'like', $term));
                    });
            });
        }
        if ($filters['period'] === 'month') {
            $month = Carbon::createFromFormat('!Y-m', $filters['month']);
            $query->whereDate('expense_date', '>=', $month->copy()->startOfMonth()->toDateString())->whereDate('expense_date', '<=', $month->copy()->endOfMonth()->toDateString());
        } elseif (in_array($filters['period'], ['today', 'yesterday'], true)) {
            $query->whereDate('expense_date', $filters['period'] === 'today' ? today() : today()->subDay());
        } elseif ($filters['period'] === 'custom' && ! empty($filters['from'])) {
            $query->whereDate('expense_date', '>=', $filters['from']);
        }
        if ($filters['period'] === 'custom' && ! empty($filters['to'])) {
            $query->whereDate('expense_date', '<=', $filters['to']);
        }

        // Page item groups in the database before loading their payment details.
        $legacyName = "LOWER(COALESCE(NULLIF(TRIM(expenses.description), ''), categories.name, 'Unnamed expense'))";
        $groupRows = (clone $query)->leftJoin('categories', 'categories.id', '=', 'expenses.category_id')
            ->selectRaw("expenses.expense_item_id, CASE WHEN expenses.expense_item_id IS NULL THEN $legacyName ELSE NULL END as legacy_name, MAX(expenses.expense_date) as latest_date, MAX(expenses.id) as latest_id")
            ->groupBy('expenses.expense_item_id')->groupByRaw("CASE WHEN expenses.expense_item_id IS NULL THEN $legacyName ELSE NULL END")
            ->orderByDesc('latest_date')->orderByDesc('latest_id');
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $groupPage = $groupRows->paginate(20, ['*'], 'page', $currentPage);
        $ids = $groupPage->getCollection()->pluck('expense_item_id')->filter(fn ($id) => $id !== null)->all();
        $legacyNames = $groupPage->getCollection()->whereNull('expense_item_id')->pluck('legacy_name')->all();
        $selected = (clone $query)->leftJoin('categories', 'categories.id', '=', 'expenses.category_id')
            ->where(function ($where) use ($ids, $legacyNames, $legacyName) {
                $where->whereIn('expenses.expense_item_id', $ids);
                if ($legacyNames !== []) {
                    $where->orWhere(function ($legacy) use ($legacyNames, $legacyName) {
                        $legacy->whereNull('expenses.expense_item_id')->whereIn(DB::raw($legacyName), $legacyNames);
                    });
                }
            });
        $records = $selected->select('expenses.*')->with(['category:id,name', 'payer:id,name', 'item:id,name', 'billAllocations'])->orderByDesc('expenses.expense_date')->orderByDesc('expenses.id')->get();
        $groups = $records->toBase()->groupBy(fn (Expense $record) => $record->expense_item_id ? 'item:'.$record->expense_item_id : 'legacy:'.mb_strtolower($record->item_name))->map(function ($payments, $key) {
            $first = $payments->first();
            $entries = $payments->flatMap(function (Expense $payment) {
                $data = $payment->toArray();
                $allocations = $payment->billAllocations;
                unset($data['bill_allocations']);
                if ($allocations->isEmpty()) {
                    return [[...$data, 'row_key' => 'expense:'.$payment->id, 'covered_month' => null, 'payment_amount' => $payment->amount, 'covered_month_count' => 0]];
                }

                return $allocations->sortBy('month')->map(fn ($allocation) => [...$data, 'row_key' => 'allocation:'.$allocation->id, 'amount' => $allocation->amount, 'covered_month' => $allocation->month, 'payment_amount' => $payment->amount, 'covered_month_count' => $allocations->count()])->values()->all();
            })->values();
            $amount = $entries->reduce(fn (BigInteger $sum, array $entry) => $sum->plus($entry['amount']), BigInteger::zero());

            return ['key' => $key, 'item_name' => trim((string) $first->description) !== '' ? ($first->item->name ?? $first->item_name) : $first->item_name, 'amount' => (string) $amount, 'payment_count' => $payments->count(), 'entries' => $entries];
        })->values();
        $total = (string) (clone $query)->sum('amount');
        $expenses = new LengthAwarePaginator($groups, $groupPage->total(), 20, $currentPage, ['path' => $request->url(), 'query' => $request->query()]);

        return Inertia::render('Expenses', [
            'household' => $household,
            'items' => $household ? ExpenseItem::where('household_id', $household->id)->where('default_type', '!=', 'monthly')->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed))->orderBy('name')->get(['id', 'name']) : [],
            'createdExpenseItemId' => $request->session()->get('created_expense_item_id'),
            'expenses' => $expenses,
            'total' => (string) $total,
            'filters' => $filters,
        ]);
    }

    public function trash(Request $request): Response
    {
        $household = CurrentHousehold::get($request);
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());

        return Inertia::render('Trash', [
            'household' => $household,
            'trashed' => $household ? Expense::onlyTrashed()->where('household_id', $household->id)->when($allowed !== null, fn ($query) => $query->whereIn('expense_item_id', $allowed))->with('category:id,name')->orderByDesc('deleted_at')->paginate(20) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household !== null, 403);
        DB::transaction(function () use ($household, $request) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            CurrentHousehold::verifyTarget($request, $household);
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'expense_create'), 403);
            $data = $this->validateExpense($request, $household);
            $item = $this->resolveExpenseItem($request, $household, $data);
            if ($item->default_type === 'monthly') {
                throw ValidationException::withMessages(['expense_item_id' => 'Record monthly payments in Monthly bills so the correct months are paid.']);
            }
            $data['expense_item_id'] = $item->id;
            unset($data['expense_item_name']);
            Expense::create([...$data, 'description' => $item->name, 'household_id' => $household->id, 'created_by' => $request->user()->id, 'payer_id' => $request->user()->id, 'currency' => $household->currency, 'expense_type' => $item->default_type === 'unspecified' ? 'unspecified' : 'occasional']);

        });

        return to_route('expenses.index');
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household && $expense->household_id === $household->id, 404);
        if ($expense->expense_type === 'monthly') {
            throw ValidationException::withMessages(['expense' => 'Monthly bill payments cannot be edited; move this payment to Trash and record it again.']);
        }
        abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $expense->expense_item_id), 404);
        DB::transaction(function () use ($household, $expense, $request) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'expense_edit'), 403);
            $expense = Expense::where('household_id', $household->id)->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $expense->expense_item_id), 404);
            $data = $this->validateExpense($request, $household);
            $item = $this->resolveExpenseItem($request, $household, $data);
            if ($item->default_type === 'monthly') {
                throw ValidationException::withMessages(['expense_item_id' => 'Record monthly payments in Monthly bills so the correct months are paid.']);
            }
            $data['expense_item_id'] = $item->id;
            unset($data['expense_item_name']);
            $expense->update([...$data, 'description' => $item->name]);

        });

        return to_route('expenses.index');
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household && $expense->household_id === $household->id, 404);
        abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $expense->expense_item_id), 404);
        DB::transaction(function () use ($request, $expense, $household) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'expense_trash'), 403);
            $expense = Expense::where('household_id', $household->id)->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $expense->expense_item_id), 404);
            $expense->delete();
            DB::table('expense_audit_events')->insert(['expense_id' => $expense->id, 'household_id' => $household->id, 'actor_id' => $request->user()->id, 'action' => 'trashed', 'created_at' => now()]);
        });

        return to_route('expenses.index');
    }

    public function restore(Request $request, int $expense): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household !== null, 403);
        DB::transaction(function () use ($request, $expense, $household) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::can($household, $request->user(), 'expense_restore'), 403);
            $item = Expense::onlyTrashed()->where('household_id', $household->id)->whereKey($expense)->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $item->expense_item_id), 404);
            $allocations = $item->billAllocations;
            $bills = MonthlyBill::where('household_id', $household->id)->whereIn('id', $allocations->pluck('monthly_bill_id'))->with('periods')->get()->keyBy('id');
            $paidByBill = [];
            foreach ($allocations as $allocation) {
                $bill = $bills->get($allocation->monthly_bill_id);
                abort_unless($bill !== null, 404);
                $paidByBill[$bill->id] ??= MonthlyBilling::paid($bill);
                $paid = BigInteger::of($paidByBill[$bill->id][$allocation->month] ?? '0');
                if ($paid->isGreaterThan(0) && $paid->plus($allocation->amount)->isGreaterThan(MonthlyBilling::amountFor($bill, $allocation->month))) {
                    throw ValidationException::withMessages(['expense' => 'This payment overlaps a newer bill payment. Review the active payment before restoring it.']);
                }
            }
            $item->restore();
            DB::table('expense_audit_events')->insert(['expense_id' => $item->id, 'household_id' => $household->id, 'actor_id' => $request->user()->id, 'action' => 'restored', 'created_at' => now()]);
        });

        return to_route('trash.index');
    }

    public function forceDelete(Request $request, int $expense): RedirectResponse
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household !== null, 403);
        $request->validate(['confirmation' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $expense, $household) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            $item = Expense::onlyTrashed()->where('household_id', $household->id)->whereKey($expense)->lockForUpdate()->firstOrFail();
            DB::table('expense_audit_events')->insert(['expense_id' => $item->id, 'household_id' => $household->id, 'actor_id' => $request->user()->id, 'action' => 'permanently_deleted', 'created_at' => now()]);
            $item->forceDelete();
        });

        return to_route('trash.index');
    }

    /** @return array<string, mixed> */
    private function validateExpense(Request $request, Household $household): array
    {
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());
        $data = $request->validate([
            'amount' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($household) {
                if (! is_string($value) || MoneyAmount::toMinor($value, $household->currency) === null) {
                    $digits = Currency::of($household->currency)->getDefaultFractionDigits();
                    $fail($digits === 0 ? 'Enter a positive whole amount of up to 15 digits.' : "Enter a positive amount with up to {$digits} decimal places and at most 15 minor-unit digits.");
                }
            }],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'expense_item_id' => ['nullable', 'integer', 'required_without:expense_item_name', Rule::exists('expense_items', 'id')->where('household_id', $household->id)->where(fn ($query) => $allowed === null ? $query : $query->whereIn('id', $allowed))],
            'expense_item_name' => ['nullable', 'string', 'max:255', 'required_without:expense_item_id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'expense_item_id.required' => 'Select an expense item.',
            'expense_item_name.required_without' => 'Select or enter an expense item.',
        ]);
        $data['amount'] = MoneyAmount::toMinor($data['amount'], $household->currency);

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function resolveExpenseItem(Request $request, Household $household, array $data): ExpenseItem
    {
        if (! empty($data['expense_item_id'])) {
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), (int) $data['expense_item_id']), 404);

            return ExpenseItem::where('household_id', $household->id)
                ->whereKey($data['expense_item_id'])
                ->lockForUpdate()
                ->firstOrFail();
        }

        $name = trim((string) ($data['expense_item_name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'expense_item_name' => 'Enter an expense item name.',
            ]);
        }

        $nameKey = mb_strtolower($name);
        $allowed = HouseholdPermissions::allowedItems($household, $request->user());
        $item = ExpenseItem::where('household_id', $household->id)
            ->where('name_key', $nameKey)
            ->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed))
            ->lockForUpdate()
            ->first();

        if ($item) {
            abort_unless(HouseholdPermissions::canAccessItem($household, $request->user(), $item->id), 404);

            return $item;
        }

        abort_unless($allowed === null, 404);

        abort_unless(
            HouseholdPermissions::can($household, $request->user(), 'item_create'),
            403,
            'You do not have permission to add expense items.',
        );

        return ExpenseItem::create([
            'household_id' => $household->id,
            'name' => $name,
            'name_key' => $nameKey,
        ]);
    }
}
