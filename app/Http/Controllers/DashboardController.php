<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['month', 'today', 'yesterday', 'custom'])],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_with:to'],
            'to' => ['nullable', 'date_format:Y-m-d', 'required_with:from', 'after_or_equal:from'],
        ]);
        $preset = $filters['period'] ?? (isset($filters['from']) || isset($filters['to']) ? 'custom' : 'month');
        $from = match ($preset) {
            'today' => today()->toDateString(),
            'yesterday' => today()->subDay()->toDateString(),
            'custom' => $filters['from'] ?? now()->startOfMonth()->toDateString(),
            default => now()->startOfMonth()->toDateString(),
        };
        $to = match ($preset) {
            'today', 'yesterday' => $from,
            'custom' => $filters['to'] ?? now()->endOfMonth()->toDateString(),
            default => now()->endOfMonth()->toDateString(),
        };
        $current = CurrentHousehold::get($request);
        $households = $request->user()->households()->orderBy('name')->get(['households.id', 'households.name', 'households.currency']);
        $query = Expense::query()->where('expenses.household_id', $current?->id)->whereBetween('expense_date', [$from, $to]);
        $allowed = HouseholdPermissions::allowedItems($current, $request->user());
        if ($allowed !== null) {
            $query->whereIn('expenses.expense_item_id', $allowed);
        }
        $itemName = "COALESCE(NULLIF(TRIM(expenses.description), ''), categories.name, 'Unnamed expense')";
        $spendingRows = (clone $query)->toBase()->leftJoin('categories', 'categories.id', '=', 'expenses.category_id')
            ->selectRaw("$itemName as item_name, expenses.amount");
        $breakdown = DB::query()->fromSub($spendingRows, 'spending_rows')
            ->select('item_name as name')->selectRaw('SUM(amount) as total')
            ->groupBy('item_name')->orderByDesc('total')->orderBy('item_name')->limit(3)->get()
            ->map(fn ($row) => ['name' => $row->name, 'total' => (string) $row->total]);

        return Inertia::render('Dashboard', [
            'households' => $households,
            'currentHousehold' => $current,
            'period' => ['from' => $from, 'to' => $to, 'preset' => $preset],
            'total' => (string) (clone $query)->sum('amount'),
            'expenseCount' => (clone $query)->count(),
            'breakdown' => $breakdown,
            'recentExpenses' => (clone $query)->with(['category:id,name', 'payer:id,name'])->orderByDesc('expense_date')->orderByDesc('id')->limit(3)->get(),
        ]);
    }
}
