<?php

namespace App\Support;

use App\Models\BillPaymentAllocation;
use App\Models\MonthlyBill;
use Brick\Math\BigInteger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonthlyBilling
{
    public static function amountFor(MonthlyBill $bill, string $month): string
    {
        return (string) ($bill->periods->where('effective_month', '<=', substr($month, 0, 7).'-01')->sortByDesc('effective_month')->first()->amount ?? $bill->expected_amount);
    }

    public static function configure(MonthlyBill $bill, string $amount, string $effectiveMonth): void
    {
        if ($effectiveMonth.'-01' < $bill->start_month) {
            throw ValidationException::withMessages(['effective_month' => 'The effective month cannot be before the bill starts.']);
        }
        DB::table('bill_amount_periods')->updateOrInsert(['monthly_bill_id' => $bill->id, 'effective_month' => $effectiveMonth.'-01'], ['amount' => $amount, 'updated_at' => now(), 'created_at' => now()]);
        $latest = DB::table('bill_amount_periods')->where('monthly_bill_id', $bill->id)->orderByDesc('effective_month')->value('amount');
        $bill->update(['expected_amount' => $latest]);
        $bill->unsetRelation('periods');
    }

    /** @return array<string, string> */
    public static function paid(MonthlyBill $bill): array
    {
        $groups = BillPaymentAllocation::where('monthly_bill_id', $bill->id)->whereHas('expense')->get()->groupBy('month');

        return $groups->map(fn ($rows) => (string) $rows->reduce(fn ($sum, $row) => $sum->plus($row->amount), BigInteger::zero()))->all();
    }

    /** @param array<string, string>|null $paid */
    public static function nextUnpaid(MonthlyBill $bill, ?array $paid = null): ?string
    {
        $paid ??= self::paid($bill);
        $month = Carbon::parse($bill->start_month)->startOfMonth();
        while (($bill->end_month === null || $month->toDateString() <= $bill->end_month) && BigInteger::of($paid[$month->toDateString()] ?? '0')->isGreaterThanOrEqualTo(self::amountFor($bill, $month->toDateString()))) {
            $month->addMonth();
        }

        return $bill->end_month !== null && $month->toDateString() > $bill->end_month ? null : $month->format('Y-m');
    }

    /** @return list<array{month: string, amount: string}> */
    public static function allocate(MonthlyBill $bill, string $start, string $amount): array
    {
        if ($start.'-01' < $bill->start_month) {
            throw ValidationException::withMessages(['start_month' => 'The start month is before the bill begins.']);
        }
        $paid = self::paid($bill);
        $left = BigInteger::of($amount);
        $month = Carbon::createFromFormat('!Y-m', $start);
        $result = [];
        // Bound a single payment to ten years so accidental input cannot create unbounded work.
        for ($i = 0; $i < 120 && ! $left->isZero(); $i++, $month->addMonth()) {
            $date = $month->toDateString();
            if ($bill->end_month !== null && $date > $bill->end_month) {
                break;
            }
            $due = BigInteger::of(self::amountFor($bill, $date));
            $already = BigInteger::of($paid[$date] ?? '0');
            $remaining = $due->minus($already);
            if (! $remaining->isGreaterThan(0)) {
                continue;
            }
            $part = $left->isLessThan($remaining) ? $left : $remaining;
            $result[] = ['month' => $month->format('Y-m'), 'amount' => (string) $part];
            $left = $left->minus($part);
        }
        if (! $left->isZero()) {
            throw ValidationException::withMessages(['amount' => 'This payment exceeds the remaining bill balance or the 120-month limit.']);
        }

        return $result;
    }
}
