import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    assessClockIn,
    demoDateTime,
    distanceMeters,
    fromDemoDateTime,
    isTimestamp,
    recordClockIn,
    recordClockOut,
    replayAttendanceLog,
} from '../../resources/js/lib/attendance.ts';
import {
    elapsedMinutes,
    formatDuration,
    workDuration,
} from '../../resources/js/lib/driver-overview.ts';
import type {
    AttendanceRules,
    DemoAttendanceLog,
    DemoLocation,
} from '../../resources/js/types/attendance.ts';
import type { DriverOverview, TripSnapshot } from '../../resources/js/types/driver.ts';

const at = (time: string) => `2026-11-13T${time}:00+07:00`;
const rules = (): AttendanceRules => ({
    shiftStartsAt: at('05:30'),
    earlyWindowMinutes: 20,
    geofence: { id: 'ast1', name: 'AST 1', latitude: -7, longitude: 110, radiusMeters: 100 },
});
const inside: DemoLocation = {
    id: 'inside',
    name: 'Area AST 1',
    latitude: -7.0003,
    longitude: 110,
    accuracyMeters: 8,
    method: 'demo',
};
const outside: DemoLocation = { ...inside, id: 'outside', name: 'Luar AST 1', latitude: -7.003 };
const base = (time = '05:20'): DriverOverview => ({
    driver: {
        id: 'driver',
        nik: 'DRV001',
        name: 'Budi',
        initials: 'B',
        role: 'driver',
        defaultVehicleId: 'vehicle',
        location: { id: 'ast1', name: 'AST 1' },
        shift: { id: 'shift', name: 'Shift 1', startsAt: '05:30' },
    },
    vehicle: { id: 'vehicle', code: 'AST-01', plate: 'H 9071 AS', model: 'Avanza' },
    scenarioId: 'before-work',
    asOf: at(time),
    vehicleLocation: 'AST 1',
    workSession: null,
    trips: [],
});
const start = (time = '05:20') => recordClockIn(base(time), at(time), rules(), inside, '');
const pendingTrip: TripSnapshot = {
    id: 'trip',
    driverId: 'driver',
    kind: 'inter-office',
    title: 'Antar karyawan',
    origin: 'AST 1',
    destination: 'AST 2',
    passenger: 'Guest',
    workType: 'Normal Duty',
    createdAt: at('07:00'),
    driveInAt: null,
    dropOffAt: null,
    completedAt: null,
    startConfirmations: [{ actor: 'Security', at: null }],
    endConfirmation: { actor: 'Security AST 2', at: null },
};
const log = (overrides: Partial<DemoAttendanceLog> = {}): DemoAttendanceLog => ({
    version: 1,
    driverId: 'driver',
    scenarioId: 'before-work',
    initialAsOf: at('05:20'),
    asOf: at('17:00'),
    locationId: 'outside',
    events: [
        { type: 'clock-in', at: at('05:20'), locationId: 'inside', reason: '', rules: rules() },
        { type: 'clock-out', at: at('17:00'), locationId: 'outside' },
    ],
    ...overrides,
});

test('the normal window starts exactly twenty minutes before the assigned shift', () => {
    assert.equal(assessClockIn(at('05:09'), rules(), inside).kind, 'early-exception');
    assert.deepEqual(assessClockIn(at('05:10'), rules(), inside), {
        kind: 'normal',
        effectiveStartAt: at('05:30'),
    });
    assert.equal(assessClockIn(at('05:30'), rules(), inside).effectiveStartAt, at('05:30'));
});
test('shift boundaries follow the supplied assignment instead of a global 05:30 rule', () => {
    const management = { ...rules(), shiftStartsAt: at('06:00') };
    assert.equal(assessClockIn(at('05:39'), management, inside).kind, 'early-exception');
    assert.equal(assessClockIn(at('05:40'), management, inside).effectiveStartAt, at('06:00'));
});
test('Clock IN after the schedule uses actual time without a late status', () => {
    const result = recordClockIn(base('07:00'), at('07:00'), rules(), inside, '');
    assert.equal(result.workSession?.effectiveStartAt, at('07:00'));
    assert.equal(result.workSession?.attendance?.kind, 'normal');
    assert.equal(result.workSession?.clockInAt, at('07:00'));
});
test('early exception requires a concrete non-whitespace reason', () => {
    assert.throws(
        () => recordClockIn(base('04:00'), at('04:00'), rules(), inside, '  '),
        /Isi alasan/,
    );
    assert.throws(
        () => recordClockIn(base('04:00'), at('04:00'), rules(), inside, 'x'.repeat(501)),
        /500/,
    );
});
test('accepted early exception preserves raw evidence while effective duration stays undecided', () => {
    const result = recordClockIn(
        base('04:00'),
        at('04:00'),
        rules(),
        inside,
        '  Jemput Management  ',
    );
    assert.equal(result.workSession?.clockInAt, at('04:00'));
    assert.equal(result.workSession?.effectiveStartAt, null);
    assert.equal(result.workSession?.attendance?.reason, 'Jemput Management');
    assert.equal(result.workSession?.review, 'pending');
    assert.equal(workDuration(result.workSession, at('06:00')), null);
    assert.equal(formatDuration(workDuration(result.workSession, at('06:00'))), '—');
});
test('geofence distance is calculated from the simulated point', () => {
    assert.ok(Math.abs(distanceMeters(inside, rules().geofence) - 33.36) < 0.1);
    assert.ok(distanceMeters(outside, rules().geofence) > 300);
});
test('being early never exempts the driver from the Clock IN geofence', () => {
    for (const time of ['04:00', '05:20', '07:00'])
        assert.throws(
            () => recordClockIn(base(time), at(time), rules(), outside, 'Penugasan pagi'),
            /di dalam area/,
        );
});
test('unavailable location gives a recoverable error rather than fabricated evidence', () => {
    assert.throws(
        () => recordClockIn(base(), at('05:20'), rules(), null, ''),
        /Lokasi simulasi belum tersedia/,
    );
    assert.throws(
        () => recordClockOut(start(), at('17:00'), null),
        /Lokasi simulasi belum tersedia/,
    );
});
test('Clock OUT accepts an outside point and retains it without changing vehicle location', () => {
    const result = recordClockOut(start(), at('17:00'), outside);
    assert.equal(result.workSession?.attendance?.clockOutLocation?.id, 'outside');
    assert.equal(result.workSession?.clockOutAt, at('17:00'));
    assert.equal(result.vehicleLocation, 'AST 1');
    assert.equal(result.workSession?.review, 'pending');
});
test('new Clock OUT also captures its location for an older read-only session', () => {
    const initial = start();
    delete initial.workSession!.attendance;
    const result = recordClockOut(initial, at('17:00'), outside);
    assert.equal(result.workSession?.attendance?.clockOutLocation?.id, 'outside');
    assert.equal(result.workSession?.attendance?.clockInLocation, null);
    assert.equal(result.workSession?.attendance?.rules, null);
});
test('06:00 to 03:00 the next day produces twenty-one raw hours in one session', () => {
    const active = recordClockIn(base('06:00'), at('06:00'), rules(), inside, '');
    const result = recordClockOut(active, '2026-11-14T03:00:00+07:00', outside);
    assert.equal(
        elapsedMinutes(result.workSession!.clockInAt, result.workSession!.clockOutAt),
        1260,
    );
    assert.equal(workDuration(result.workSession, result.asOf), 1260);
    assert.equal(result.workSession?.review, 'pending');
});
test('moving the demo clock past midnight does not close a session', () => {
    const active = { ...start('06:00'), asOf: '2026-11-14T00:15:00+07:00' };
    assert.equal(active.workSession?.clockOutAt, null);
    assert.equal(workDuration(active.workSession, active.asOf), 1095);
});
test('timestamps, reasons and rule snapshots are immutable when a session closes', () => {
    const assignedRules = rules();
    const original = recordClockIn(
        base('04:00'),
        at('04:00'),
        assignedRules,
        inside,
        'Jemput pagi',
    );
    const before = structuredClone(original);
    assignedRules.geofence.radiusMeters = 1000;
    const result = recordClockOut(original, at('17:00'), outside);
    assert.deepEqual(original, before);
    assert.equal(result.workSession?.attendance?.rules?.geofence.radiusMeters, 100);
    assert.equal(result.workSession?.attendance?.reason, 'Jemput pagi');
    assert.equal(result.workSession?.effectiveStartAt, null);
});
test('duplicate Clock IN and Clock OUT are rejected', () => {
    const active = start();
    assert.throws(
        () => recordClockIn(active, at('05:20'), rules(), inside, ''),
        /Sesi sudah tercatat/,
    );
    const closed = recordClockOut(active, at('17:00'), outside);
    assert.throws(() => recordClockOut(closed, at('17:00'), outside), /Tidak ada sesi aktif/);
    assert.throws(() => recordClockOut(base(), at('17:00'), outside), /Tidak ada sesi aktif/);
});
test('time cannot move behind the existing snapshot or Clock IN', () => {
    assert.throws(
        () => recordClockIn(base('07:00'), at('06:00'), rules(), inside, ''),
        /mendahului/,
    );
    assert.throws(
        () => recordClockOut({ ...start(), asOf: at('10:00') }, at('09:00'), outside),
        /mendahului/,
    );
});
test('unfinished-Trip Clock OUT is explicitly outside this demo, not a finalized policy', () => {
    assert.throws(
        () => recordClockOut({ ...start(), trips: [pendingTrip] }, at('17:00'), outside),
        /belum disimulasikan/,
    );
});
test('restoring a valid action log reproduces the same session and outside Clock OUT', () => {
    const restored = replayAttendanceLog(base(), log(), [inside, outside]);
    assert.deepEqual(restored?.overview, recordClockOut(start(), at('17:00'), outside));
});
test('an early exception and its undecided effective start survive refresh', () => {
    const early = log({
        initialAsOf: at('04:00'),
        asOf: at('06:00'),
        events: [
            {
                type: 'clock-in',
                at: at('04:00'),
                locationId: 'inside',
                reason: 'Jemput Management',
                rules: rules(),
            },
        ],
    });
    const result = replayAttendanceLog(base(), early, [inside, outside]);
    assert.equal(result?.overview.workSession?.effectiveStartAt, null);
    assert.equal(result?.overview.workSession?.attendance?.reason, 'Jemput Management');
});
test('corrupt or foreign logs fall back instead of supplying inconsistent metrics', () => {
    for (const saved of [
        null,
        {},
        log({ driverId: 'another-driver' }),
        log({ scenarioId: 'working' }),
        log({ asOf: at('04:00') }),
        { ...log(), version: 9 },
        { ...log(), locationId: 'unknown' },
        { ...log(), initialAsOf: '2026-02-30T05:20:00+07:00' },
        { ...log(), events: [...log().events, ...log().events] },
    ])
        assert.equal(replayAttendanceLog(base(), saved, [inside, outside]), null);
});
test('log replay revalidates actions, locations, reasons and the stored rules', () => {
    for (const event of [
        { type: 'clock-in', at: at('04:00'), locationId: 'inside', reason: '', rules: rules() },
        { type: 'clock-in', at: at('05:20'), locationId: 'outside', reason: '', rules: rules() },
        {
            type: 'clock-in',
            at: at('05:20'),
            locationId: 'inside',
            reason: '',
            rules: { ...rules(), geofence: { ...rules().geofence, radiusMeters: -1 } },
        },
        { type: 'clock-out', at: at('17:00'), locationId: 'inside' },
    ])
        assert.equal(
            replayAttendanceLog(base(), { ...log(), initialAsOf: at('04:00'), events: [event] }, [
                inside,
                outside,
            ]),
            null,
        );
});
test('restored open session still stays open after midnight', () => {
    const restored = replayAttendanceLog(
        base('06:00'),
        log({
            initialAsOf: at('06:00'),
            asOf: '2026-11-14T03:00:00+07:00',
            events: [
                {
                    type: 'clock-in',
                    at: at('06:00'),
                    locationId: 'inside',
                    reason: '',
                    rules: rules(),
                },
            ],
        }),
        [inside, outside],
    );
    assert.equal(restored?.overview.workSession?.clockOutAt, null);
    assert.equal(workDuration(restored!.overview.workSession, restored!.overview.asOf), 1260);
});
test('date/time input is normalized to Jakarta and rejects impossible dates', () => {
    assert.equal(demoDateTime('2026-11-12T22:20:00Z'), '2026-11-13T05:20');
    assert.equal(fromDemoDateTime('2026-11-14T03:00'), '2026-11-14T03:00:00+07:00');
    assert.throws(() => fromDemoDateTime('2026-02-30T03:00'), /tidak valid/);
    assert.throws(() => fromDemoDateTime('2026-11-14T24:01'), /tidak valid/);
    assert.equal(isTimestamp('2026-02-30T03:00:00+07:00'), false);
    assert.equal(isTimestamp('invalid'), false);
});

test('Clock OUT before the effective shift ends safely at zero effective minutes', () => {
    for (const time of ['05:20', '05:25']) {
        const closed = recordClockOut(start(), at(time), inside);
        assert.equal(closed.workSession?.clockInAt, at('05:20'));
        assert.equal(closed.workSession?.clockOutAt, at(time));
        assert.equal(closed.workSession?.effectiveStartAt, at('05:30'));
        assert.equal(workDuration(closed.workSession, closed.asOf), 0);
        assert.equal(workDuration(closed.workSession, at('09:00')), 0);
        assert.equal(closed.workSession?.review, 'pending');
    }
});
