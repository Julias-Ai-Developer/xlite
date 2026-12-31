import assert from 'node:assert/strict';
import test from 'node:test';
import {
    formatMoney,
    formatWholeAmount,
    formatAmountInput,
    minorToInput,
    parseAmountInput,
    parseWholeAmountInput,
} from '../../resources/js/lib/money.ts';

void test('formats and parses grouped amounts without converting to floating point', () => {
    assert.equal(formatWholeAmount('123456789012345'), '123,456,789,012,345');
    assert.equal(formatMoney('25000'), 'UGX 25,000');
    assert.equal(formatMoney('0'), 'UGX 0');
    assert.equal(
        parseWholeAmountInput('123,456,789,012,345'),
        '123456789012345',
    );
});

void test('preserves invalid signs and decimal input for validation', () => {
    for (const value of ['-1,000', '1,234.50', '12x']) {
        assert.equal(parseWholeAmountInput(value), value);
        assert.equal(formatWholeAmount(value), value);
    }
});

void test('formats USD minor units and preserves decimal input exactly', () => {
    assert.equal(formatMoney('1', 'USD'), '$0.01');
    assert.equal(formatMoney('1250', 'USD'), '$12.50');
    assert.equal(
        formatMoney('123456789012345', 'USD'),
        '$1,234,567,890,123.45',
    );
    assert.equal(formatMoney('0', 'USD'), '$0.00');
    assert.equal(formatMoney('123', 'EUR'), '€1.23');
});

void test('USD entry groups only the whole part without rounding or discarding invalid input', () => {
    assert.equal(formatAmountInput('1234.5', 'USD'), '1,234.5');
    assert.equal(formatAmountInput('1234.', 'USD'), '1,234.');
    assert.equal(parseAmountInput('1,234.50', 'USD'), '1234.50');
    assert.equal(parseAmountInput('-1,234.50', 'USD'), '-1,234.50');
    assert.equal(minorToInput('1', 'USD'), '0.01');
});

void test('uses exact precision and symbols for additional currencies', () => {
    assert.equal(formatMoney('123456', 'EUR', 2), '€1,234.56');
    assert.equal(formatMoney('123456', 'GBP', 2), '£1,234.56');
    assert.equal(formatMoney('123456', 'JPY', 0), '¥123,456');
    assert.equal(minorToInput('123456', 'KWD', 3), '123.456');
    assert.match(formatMoney('123456', 'KWD', 3), /123\.456$/);
    assert.notEqual(formatMoney('123456', 'KWD', 3), 'KWD 123.456');
    assert.equal(formatMoney('5000', 'KES', 2), 'KSh 50.00');
    assert.equal(parseAmountInput('1,234.567', 'KWD', 3), '1234.567');
    assert.equal(formatAmountInput('1234.567', 'KWD', 3), '1,234.567');
});

void test('amount entry accepts only digits and supported decimal separators', async () => {
    const { isAmountInput } = await import('../../resources/js/lib/money.ts');
    assert.equal(isAmountInput('12,345', 0), true);
    assert.equal(isAmountInput('12345abc', 0), false);
    assert.equal(isAmountInput('1.5', 0), false);
    assert.equal(isAmountInput('1,234.56', 2), true);
    assert.equal(isAmountInput('abc', 2), false);
    assert.equal(isAmountInput('1.2.3', 2), false);
});
