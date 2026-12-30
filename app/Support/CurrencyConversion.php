<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Currency;

class CurrencyConversion
{
    public static function validRate(string $rate): bool
    {
        return (bool) preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,12})?$/D', $rate)
            && BigDecimal::of($rate)->isGreaterThan('0');
    }

    /** Returns exact target minor units rounded half-up, or null if the result cannot be stored. */
    public static function convert(string $amount, string $from, string $to, string $rate): ?string
    {
        $sourceScale = '1'.str_repeat('0', Currency::of($from)->getDefaultFractionDigits());
        $targetScale = '1'.str_repeat('0', Currency::of($to)->getDefaultFractionDigits());
        $result = BigDecimal::of($amount)->multipliedBy($rate)->multipliedBy($targetScale)
            ->dividedBy($sourceScale, 0, RoundingMode::HalfUp);
        if ($result->isZero() || $result->isGreaterThan('999999999999999')) {
            return null;
        }

        return (string) $result;
    }
}
