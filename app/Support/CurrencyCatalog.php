<?php

namespace App\Support;

use Brick\Money\Currency;
use Brick\Money\CurrencyType;
use Brick\Money\IsoCurrencyProvider;

class CurrencyCatalog
{
    /** @return array<int, array{code: string, name: string, fractionDigits: int}> */
    public static function all(): array
    {
        static $catalog = null;
        if ($catalog !== null) {
            return $catalog;
        }
        $currencies = array_values(array_filter(
            IsoCurrencyProvider::getInstance()->getAvailableCurrencies(),
            fn (Currency $currency) => $currency->getCurrencyType() === CurrencyType::IsoCurrent,
        ));
        usort($currencies, function (Currency $a, Currency $b) {
            $priority = ['UGX' => 0, 'USD' => 1];

            return ($priority[$a->getCurrencyCode()] ?? 2) <=> ($priority[$b->getCurrencyCode()] ?? 2)
                ?: strcmp($a->getCurrencyCode(), $b->getCurrencyCode());
        });

        return $catalog = array_map(fn (Currency $currency) => [
            'code' => $currency->getCurrencyCode(),
            'name' => $currency->getName(),
            'fractionDigits' => $currency->getDefaultFractionDigits(),
        ], $currencies);
    }

    /** @return string[] */
    public static function codes(): array
    {
        return array_column(self::all(), 'code');
    }
}
