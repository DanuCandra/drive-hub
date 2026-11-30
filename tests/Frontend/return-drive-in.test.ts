import assert from 'node:assert/strict';
import { test } from 'node:test';
import { canStartDriveIn, isDriveInResult } from '../../resources/js/lib/departure.ts';
import type { PortalOverview } from '../../resources/js/types/mobile-portal.ts';
const attendance = (): NonNullable<PortalOverview['attendance']> => ({
    id: '1',
    service_date: '2026-11-28',
    status: 'open',
    clock_in_at: '2026-11-27T23:00:00Z',
    clock_out_at: null,
    start_at: '2026-11-27T23:00:00Z',
    end_at: null,
    duration_minutes: null,
    early_status: null,
    can_start_return: false,
});

test('return eligibility requires the server gate in addition to an open clocked-in session', () => {
    assert.equal(canStartDriveIn(attendance(), 'departure'), true);
    assert.equal(canStartDriveIn(attendance(), 'return'), false);
    assert.equal(canStartDriveIn({ ...attendance(), can_start_return: true }, 'return'), true);
    for (const value of [
        null,
        { ...attendance(), status: 'completed' as const, can_start_return: true },
        { ...attendance(), clock_in_at: null, can_start_return: true },
        { ...attendance(), clock_out_at: '2026-11-28T10:00:00Z', can_start_return: true },
    ]) {
        assert.equal(canStartDriveIn(value, 'return'), false);
    }
});

test('a response for another phase, session or invalid time never confirms Drive In', () => {
    const result = {
        id: '2',
        work_session_id: '1',
        phase: 'return',
        recorded_at: '2026-11-28T10:00:00.000000Z',
    };
    assert.equal(isDriveInResult(result, '1', 'return'), true);
    assert.equal(isDriveInResult(result, '1', 'departure'), false);
    assert.equal(isDriveInResult(result, '3', 'return'), false);
    assert.equal(isDriveInResult({ ...result, recorded_at: 'bad' }, '1', 'return'), false);
    assert.equal(isDriveInResult(null, '1', 'return'), false);
});
