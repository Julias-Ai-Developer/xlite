import assert from 'node:assert/strict';
import test from 'node:test';
import {
    formatDate,
    parseDisplayDate,
    formatMonth,
} from '../../resources/js/lib/date.ts';

void test('dates display and parse as dd/mm/yyyy without timezone shifts', () => {
    assert.equal(formatDate('2027-01-02'), '02/01/2027');
    assert.equal(formatDate(null), '—');
    assert.equal(parseDisplayDate('29/02/2024'), '2024-02-29');
    assert.equal(parseDisplayDate('29/02/2027'), null);
    assert.equal(parseDisplayDate('31/04/2027'), null);
    assert.equal(parseDisplayDate('02/01/2027'), '2027-01-02');
    assert.equal(parseDisplayDate('2/1/2027'), null);
    assert.equal(formatMonth('2027-01'), 'January 2027');
});
