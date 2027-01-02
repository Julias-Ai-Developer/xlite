import assert from 'node:assert/strict';
import test from 'node:test';
import { formatDateRange } from '../../resources/js/lib/dateRange.ts';

void test('formats dashboard periods as readable dates', () => {
    assert.equal(formatDateRange('2026-12-01', '2026-12-31'), 'December 2026');
    assert.equal(formatDateRange('2026-02-01', '2026-02-28'), 'February 2026');
    assert.equal(
        formatDateRange('2026-01-02', '2026-02-13'),
        '02/01/2026 – 13/02/2026',
    );
    assert.equal(
        formatDateRange('2026-01-11', '2026-01-23'),
        '11/01/2026 – 23/01/2026',
    );
    assert.equal(
        formatDateRange('2025-12-31', '2026-01-01'),
        '31/12/2025 – 01/01/2026',
    );
    assert.equal(formatDateRange('2026-12-30', '2026-12-30', 'today'), 'Today');
    assert.equal(
        formatDateRange('2026-12-29', '2026-12-29', 'yesterday'),
        'Yesterday',
    );
    assert.equal(formatDateRange('2026-12-21', '2026-12-21'), '21/12/2026');
});
