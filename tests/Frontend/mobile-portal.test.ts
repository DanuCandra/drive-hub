import assert from 'node:assert/strict';
import { test } from 'node:test';
import { portalDuration, portalTime } from '../../resources/js/lib/mobile-portal.ts';

test('attendance time displays WIB at the change of day', () => {
    assert.equal(portalTime('2026-12-04T16:59:59Z'), '23:59');
    assert.equal(portalTime('2026-12-04T17:00:00Z'), '00:00');
    assert.equal(portalTime(null), '—');
});

test('work duration distinguishes missing from zero and retains totals above 24 hours', () => {
    assert.equal(portalDuration(null), '—');
    assert.equal(portalDuration(0), '0 jam 0 menit');
    assert.equal(portalDuration(1505), '25 jam 5 menit');
});
