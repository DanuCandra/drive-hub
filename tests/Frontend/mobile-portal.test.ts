import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    portalDuration,
    portalWorkMinutes,
    driverWorkStep,
    userServiceGroups,
    portalTime,
    portalServiceStatus,
} from '../../resources/js/lib/mobile-portal.ts';
import type { PortalService, PortalOverview } from '../../resources/js/types/mobile-portal.ts';

test('work duration distinguishes missing from zero and retains totals above 24 hours', () => {
    assert.equal(portalDuration(null), '—');
    assert.equal(portalDuration(0), '0 jam 0 menit');
    assert.equal(portalDuration(1505), '25 jam 5 menit');
    assert.equal(portalTime('2026-11-26T22:45:00Z'), '05:45');
});
test('a boarding or drop-off confirmation changes service status without computing attendance', () => {
    const service = {
        phase: 'departure',
        drive_in_at: null,
        boarded_at: null,
        dropped_off_at: null,
    } as PortalService;
    assert.equal(portalServiceStatus(service), 'Belum berangkat');
    assert.equal(
        portalServiceStatus({ ...service, drive_in_at: '2026-11-27T00:00:00Z' }),
        'Menuju penjemputan',
    );
    assert.equal(
        portalServiceStatus({ ...service, boarded_at: '2026-11-27T00:00:00Z' }),
        'User sudah naik',
    );
    assert.equal(
        portalServiceStatus({
            ...service,
            phase: 'return',
            dropped_off_at: '2026-11-27T10:00:00Z',
        }),
        'User sudah turun',
    );
});

const attendance = (): NonNullable<PortalOverview['attendance']> => ({
    id: '1',
    service_date: '2026-11-30',
    status: 'open',
    clock_in_at: '2026-11-29T22:30:00Z',
    clock_out_at: null,
    start_at: '2026-11-29T22:30:00Z',
    end_at: null,
    duration_minutes: null,
    early_status: null,
    can_start_return: false,
});
const phaseService = (phase: 'departure' | 'return'): PortalService => ({
    id: phase,
    phase,
    service_date: '2026-11-30',
    user_name: 'Andreas',
    driver_name: 'Budi',
    plate_number: 'H 1234 AA',
    origin_type: 'AST',
    pickup_at: null,
    drive_in_at: '2026-11-29T22:35:00Z',
    boarded_at: null,
    dropped_off_at: null,
});
test('Driver home advances one phase only after the server gate and explicit return preparation', () => {
    const morning = phaseService('departure');
    assert.equal(driverWorkStep(attendance(), [], false), 'departure-form');
    assert.equal(driverWorkStep(attendance(), [morning], false), 'departure-active');
    assert.equal(
        driverWorkStep(attendance(), [{ ...morning, boarded_at: '2026-11-29T23:00:00Z' }], true),
        'departure-active',
    );
    const allowed = { ...attendance(), can_start_return: true };
    assert.equal(driverWorkStep(allowed, [morning], false), 'return-ready');
    assert.equal(driverWorkStep(allowed, [morning], true), 'return-form');
    assert.equal(
        driverWorkStep(attendance(), [phaseService('return'), morning], false),
        'return-active',
    );
    assert.equal(
        driverWorkStep(attendance(), [morning, phaseService('return')], true),
        'return-active',
    );
});
test('missing clock in or a closed session never exposes a Drive In form', () => {
    for (const work of [
        null,
        { ...attendance(), status: 'completed' as const },
        { ...attendance(), clock_in_at: null },
        { ...attendance(), clock_out_at: '2026-11-30T10:30:00Z' },
    ]) {
        assert.equal(driverWorkStep(work, [phaseService('return')], true), 'unavailable');
    }
});

test('completed attendance keeps a detail-only step without reopening Drive In', () => {
    const completed = {
        ...attendance(),
        status: 'completed' as const,
        clock_out_at: '2026-11-30T10:30:00Z',
    };
    assert.equal(
        driverWorkStep(completed, [phaseService('departure'), phaseService('return')], false),
        'completed',
    );
    assert.equal(driverWorkStep(completed, [phaseService('return')], true), 'completed');
});

test('User home keeps every pending service including overnight while completed phases are collapsed', () => {
    const pendingReturn = phaseService('return');
    const previousPending = {
        ...phaseService('departure'),
        id: 'older',
        service_date: '2026-11-29',
    };
    const completedDeparture = { ...phaseService('departure'), boarded_at: '2026-11-29T23:00:00Z' };
    const completedReturn = {
        ...phaseService('return'),
        id: 'done-return',
        dropped_off_at: '2026-11-30T10:00:00Z',
    };
    const input = [completedDeparture, pendingReturn, previousPending, completedReturn];
    const original = [...input];
    const groups = userServiceGroups(input);
    assert.deepEqual(groups.active, [pendingReturn, previousPending]);
    assert.deepEqual(groups.completed, [completedDeparture, completedReturn]);
    assert.deepEqual(input, original);
});
test('confirmation of another phase does not falsely complete a User service', () => {
    assert.equal(
        userServiceGroups([{ ...phaseService('return'), boarded_at: '2026-11-30T10:00:00Z' }])
            .active.length,
        1,
    );
    assert.equal(
        userServiceGroups([
            { ...phaseService('departure'), dropped_off_at: '2026-11-30T10:00:00Z' },
        ]).active.length,
        1,
    );
    assert.deepEqual(userServiceGroups([]), { active: [], completed: [] });
});

test('live work duration uses recognized start, complete minutes and crosses midnight', () => {
    const work = { ...attendance(), start_at: '2026-11-29T22:30:00Z' };
    assert.equal(portalWorkMinutes(work, Date.parse('2026-11-29T22:29:00Z')), 0);
    assert.equal(portalWorkMinutes(work, Date.parse('2026-11-29T22:31:59Z')), 1);
    assert.equal(portalWorkMinutes(work, Date.parse('2026-11-30T17:45:59Z')), 1155);
    assert.equal(portalWorkMinutes(null, Date.now()), null);
    assert.equal(portalWorkMinutes({ ...work, start_at: null }, Date.now()), null);
});
test('completed work duration uses the server value even when the device clock changes', () => {
    const work = { ...attendance(), status: 'completed' as const, duration_minutes: 0 };
    assert.equal(portalWorkMinutes(work, Date.parse('2026-12-02T00:00:00Z')), 0);
    assert.equal(
        portalWorkMinutes({ ...work, duration_minutes: 1155 }, Date.parse('2026-12-02T00:00:00Z')),
        1155,
    );
});
