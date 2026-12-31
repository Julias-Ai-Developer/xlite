export type CurrencyDefinition = {
    code: string;
    name: string;
    fractionDigits: number;
};

/** Group whole-unit amounts as strings so large values never pass through floating point. */
export function formatWholeAmount(value: string): string {
    return /^\d+$/.test(value)
        ? value.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
        : value;
}

/** Remove visual grouping only from otherwise numeric input; keep invalid input for validation. */
export function parseWholeAmountInput(value: string): string {
    return /^[\d,]*$/.test(value) ? value.replace(/,/g, '') : value;
}

export function currencyDigits(
    currency: string,
    definitions: CurrencyDefinition[] = [],
): number {
    const found = definitions.find((item) => item.code === currency);
    if (found) return found.fractionDigits;
    try {
        return (
            new Intl.NumberFormat('en', {
                style: 'currency',
                currency,
            }).resolvedOptions().maximumFractionDigits ?? 0
        );
    } catch {
        return 0;
    }
}

export function parseAmountInput(
    value: string,
    currency: string,
    digits = currencyDigits(currency),
): string {
    if (digits === 0) return parseWholeAmountInput(value);
    return /^[\d,]*(?:\.[\d]*)?$/.test(value) ? value.replace(/,/g, '') : value;
}

/** Accept only numeric input and the decimal separator supported by the currency. */
export function isAmountInput(value: string, digits: number): boolean {
    return digits === 0
        ? /^[\d,]*$/.test(value)
        : /^[\d,]*(?:\.\d*)?$/.test(value);
}

export function formatAmountInput(
    value: string,
    currency: string,
    digits = currencyDigits(currency),
): string {
    if (digits === 0) return formatWholeAmount(value);
    if (!/^\d*(?:\.\d*)?$/.test(value)) return value;
    const [whole, fraction] = value.split('.');
    return (
        formatWholeAmount(whole) +
        (fraction === undefined ? '' : `.${fraction}`)
    );
}

/** Amounts are stored in exact currency-specific minor units. */
export function minorToInput(
    value: string,
    currency: string,
    digits = currencyDigits(currency),
): string {
    if (digits === 0) return value;
    const padded = value.padStart(digits + 1, '0');
    return `${padded.slice(0, -digits)}.${padded.slice(-digits)}`;
}

export function formatMoney(
    value: string,
    currency = 'UGX',
    digits = currencyDigits(currency),
): string {
    const amount = formatAmountInput(
        minorToInput(value, currency, digits),
        currency,
        digits,
    );
    const symbols: Record<string, string> = {
        UGX: 'UGX',
        KES: 'KSh',
        TZS: 'TSh',
        RWF: 'RF',
        ZAR: 'R',
    };
    if (symbols[currency]) return `${symbols[currency]} ${amount}`;
    try {
        const symbolIn = (locale: string) =>
            new Intl.NumberFormat(locale, {
                style: 'currency',
                currency,
                currencyDisplay: 'symbol',
            })
                .formatToParts(0)
                .find((part) => part.type === 'currency')
                ?.value.trim() ?? currency;
        let symbol = symbolIn('en-US');
        if (symbol === currency) {
            const region = currency.slice(0, 2);
            for (const locale of [`en-${region}`, `ar-${region}`]) {
                const candidate = symbolIn(locale);
                if (candidate !== currency) {
                    symbol = candidate;
                    break;
                }
            }
        }
        return /[\p{L}\p{N}]/u.test(symbol)
            ? `${symbol} ${amount}`
            : `${symbol}${amount}`;
    } catch {
        return `${currency} ${amount}`;
    }
}
