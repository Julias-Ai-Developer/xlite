import assert from 'node:assert/strict';
import test from 'node:test';
import { formatDateRange } from '../../resources/js/lib/dateRange.ts';

void test('formats dashboard periods as readable dates', () => {
    assert.equal(formatDateRange('2026-12-01', '2026-12-31'), 'December 2026');
    assert.equal(formatDateRange('2026-02-01', '2026-02-28'), 'February 2026');
    assert.equal(
        formatDateRange('2026-01-02', '2026-02-13'),
        '2nd Jan – 13th Feb 2026',
    );
    assert.equal(
        formatDateRange('2026-01-11', '2026-01-23'),
        '11th – 23rd Jan 2026',
    );
    assert.equal(
        formatDateRange('2025-12-31', '2026-01-01'),
        '31st Dec 2025 – 1st Jan 2026',
    );
    assert.equal(formatDateRange('2026-12-30', '2026-12-30', 'today'), 'Today');
    assert.equal(
        formatDateRange('2026-12-29', '2026-12-29', 'yesterday'),
        'Yesterday',
    );
    assert.equal(formatDateRange('2026-12-21', '2026-12-21'), '21st Dec 2026');
});
