<?php

namespace App\Support;

use Brick\Money\Currency;
use Brick\Money\Money;

class MoneyAmount
{
    /** Convert a positive major-unit string to exact integer minor units, or reject it. */
    public static function toMinor(string $value, string $currency): ?string
    {
        if (! in_array($currency, CurrencyCatalog::codes(), true) || ! preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]+))?$/D', $value, $parts)) {
            return null;
        }
        $digits = Currency::of($currency)->getDefaultFractionDigits();
        if (strlen($parts[2] ?? '') > $digits || strlen($parts[1]) > 15) {
            return null;
        }
        $minor = (string) Money::of($value, $currency)->getMinorAmount();
        $minor = ltrim($minor, '0');

        return $minor === '' || strlen($minor) > 15 ? null : $minor;
    }
}
