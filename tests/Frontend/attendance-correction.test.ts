import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    correctionLocalTime,
    correctionUtcTime,
    correctionDuration,
} from '../../resources/js/lib/attendance-correction.ts';

test('correction inputs use WIB across midnight independently of the browser timezone', () => {
    assert.equal(correctionLocalTime('2026-11-28T22:30:00.123456Z'), '2026-11-29T05:30:00');
    assert.equal(correctionUtcTime('2026-11-30T00:30', null), '2026-11-29T17:30:00.000Z');
});

test('unchanged native datetime inputs preserve original subsecond precision', () => {
    assert.equal(
        correctionUtcTime('2026-11-29T05:30', '2026-11-28T22:30:00.123456Z'),
        '2026-11-28T22:30:00.123456Z',
    );
    assert.equal(
        correctionUtcTime('2026-11-29T05:30:01', '2026-11-28T22:30:00.123456Z'),
        '2026-11-28T22:30:01.000Z',
    );
});

test('duration floors complete minutes, retains totals above 24 hours and rejects reversed inputs', () => {
    assert.equal(
        correctionDuration('2026-11-28T22:30:00.000001Z', '2026-11-28T22:31:00.000000Z'),
        0,
    );
    assert.equal(
        correctionDuration('2026-11-28T22:30:00.000001Z', '2026-11-28T22:31:00.000001Z'),
        1,
    );
    assert.equal(correctionDuration('2026-11-28T22:30:00Z', '2026-11-30T01:00:00Z'), 1590);
    assert.equal(correctionDuration('2026-11-30T01:00:00Z', '2026-11-28T22:30:00Z'), null);
    assert.equal(correctionDuration(null, '2026-11-30T01:00:00Z'), null);
});
