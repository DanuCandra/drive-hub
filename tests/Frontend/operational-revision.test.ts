import test from 'node:test';
import assert from 'node:assert/strict';
import { applyFlowCommand, replayFlowLog } from '../../resources/js/lib/flow-log.ts';
import { availableTripConfirmations } from '../../resources/js/lib/trip-flow.ts';
import { workComparison, expectedEndRole } from '../../resources/js/lib/work-evidence.ts';
import { tripState } from '../../resources/js/lib/driver-overview.ts';
import { insideAttendanceArea } from '../../resources/js/lib/attendance.ts';
import type { DriverOverview } from '../../resources/js/types/driver';
import type { AttendanceRules, DemoLocation } from '../../resources/js/types/attendance';
import type { FlowCommand, DemoFlowLog } from '../../resources/js/types/flow';
import type { CreateTripInput } from '../../resources/js/types/trip';

const at = (time: string) => `2026-11-14T${time}:00+07:00`;
const point: DemoLocation = {
    id: 'inside',
    name: 'AST 1',
    latitude: -7,
    longitude: 110,
    accuracyMeters: 8,
    method: 'demo',
};
const outside: DemoLocation = { ...point, id: 'outside', name: 'Luar radius', latitude: -7.1 };
const rules: AttendanceRules = {
    shiftStartsAt: at('05:30'),
    earlyWindowMinutes: 20,
    allowOutsideRadius: true,
    geofence: { id: 'ast1', name: 'AST 1', latitude: -7, longitude: 110, radiusMeters: 100 },
};
function base(): DriverOverview {
    const vehicle = { id: 'v1', code: 'AST-01', plate: 'H 9071 AS', model: 'Avanza' };
    return {
        driver: {
            id: 'd1',
            nik: 'DRV001',
            name: 'Budi',
            initials: 'BS',
            role: 'driver',
            defaultVehicleId: 'v1',
            location: { id: 'ast1', name: 'AST 1' },
            shift: { id: 's1', name: 'Shift 1', startsAt: '05:30' },
        },
        vehicle,
        scenarioId: 'before-work',
        asOf: at('07:00'),
        vehicleLocation: 'AST 1',
        workSession: null,
        trips: [],
        fleet: [vehicle, { ...vehicle, id: 'v2', code: 'AST-02' }].map((item) => ({
            ...item,
            defaultDriverId: item.id === 'v1' ? 'd1' : 'd2',
            defaultDriverName: item.id === 'v1' ? 'Budi' : 'Andi',
            status: 'available',
            usedById: null,
            usedByName: null,
            activity: '',
            standbyLocation: 'AST 1',
            updatedAt: at('07:00'),
        })),
    };
}
function clocked(): DriverOverview {
    return applyFlowCommand(base(), {
        type: 'clock-in',
        at: at('07:00'),
        locationId: 'inside',
        location: point,
        reason: '',
        rules,
    });
}
function input(overrides: Partial<CreateTripInput> = {}): CreateTripInput {
    return {
        protocol: 'simple-v2',
        kind: 'inter-office',
        vehicleId: 'v1',
        origin: 'AST 1',
        destination: 'AST 2',
        finalLocation: 'AST 2',
        passenger: 'Pak Adi, Bu Sari · 3 orang',
        notes: '',
        ...overrides,
    };
}
const create = (overview: DriverOverview, value = input(), id = 'TRP-001') =>
    applyFlowCommand(overview, {
        type: 'trip-create',
        id,
        at: overview.asOf,
        source: 'driver',
        location: point,
        input: value,
    });
const security = (
    overview: DriverOverview,
    action: 'start-security' | 'end-security',
    time: string,
) =>
    applyFlowCommand(overview, {
        type: 'trip-confirm',
        id: overview.trips.at(-1)!.id,
        at: at(time),
        action,
        location: point,
    });
const drive = (overview: DriverOverview, time = '08:00') =>
    applyFlowCommand(overview, {
        type: 'trip-drive-in',
        id: overview.trips.at(-1)!.id,
        at: at(time),
        location: point,
    });

test('outside-radius IN and OUT require their own explanations and preserve the raw points', () => {
    const command = {
        type: 'clock-in' as const,
        at: at('07:00'),
        locationId: 'outside' as const,
        location: outside,
        reason: '',
        rules,
    };
    assert.throws(() => applyFlowCommand(base(), command), /alasan.*radius/);
    const opened = applyFlowCommand(base(), { ...command, reason: 'Mulai tugas di hotel' });
    assert.equal(opened.workSession?.attendance?.clockInOutside, true);
    assert.equal(opened.workSession?.attendance?.reason, 'Mulai tugas di hotel');
    const out = {
        type: 'clock-out' as const,
        at: at('17:00'),
        locationId: 'outside' as const,
        location: outside,
    };
    assert.throws(() => applyFlowCommand(opened, out), /alasan.*radius/);
    const closed = applyFlowCommand(opened, { ...out, reason: 'Selesai tugas di luar kota' });
    assert.equal(closed.workSession?.attendance?.clockOutReason, 'Selesai tugas di luar kota');
    assert.deepEqual(closed.workSession?.attendance?.clockInLocation, outside);
    assert.equal(closed.workSession?.clockOutAt, at('17:00'));
    assert.equal(closed.workSession?.review, 'pending');
});

test('another configured radius accepts attendance without a fictitious outside exception', () => {
    const ast2 = { ...rules.geofence, id: 'ast2', name: 'AST 2', latitude: -7.01 };
    const point2 = { ...point, latitude: -7.01 };
    const multiple = { ...rules, additionalGeofences: [ast2] };
    assert.equal(insideAttendanceArea(point2, multiple), true);
    const opened = applyFlowCommand(base(), {
        type: 'clock-in',
        at: at('07:00'),
        locationId: 'inside',
        location: point2,
        rules: multiple,
        reason: '',
    });
    assert.equal(opened.workSession?.attendance?.kind, 'normal');
});

test('AST Trips need Security only and keep multiple pickup visits in one running Trip', () => {
    const created = create(clocked());
    assert.deepEqual(availableTripConfirmations(created.trips[0]!), ['start-security']);
    assert.throws(
        () =>
            applyFlowCommand(created, {
                type: 'vehicle-ready',
                at: created.asOf,
                vehicleId: 'v1',
                value: '',
            }),
        /Trip/,
    );
    let running = drive(security(created, 'start-security', '07:55'));
    for (const [time, description] of [
        ['08:15', 'Jemput Pak Adi'],
        ['08:30', 'Jemput Bu Sari'],
    ]) {
        running = applyFlowCommand(running, {
            type: 'trip-visit',
            id: 'TRP-001',
            at: at(time!),
            description: description!,
            location: null,
        });
    }
    assert.equal(running.trips.length, 1);
    assert.equal(running.trips[0]?.completedAt, null);
    assert.deepEqual(availableTripConfirmations(running.trips[0]!), ['end-security']);
    assert.throws(
        () =>
            applyFlowCommand(running, {
                type: 'trip-finish',
                id: 'TRP-001',
                at: at('09:00'),
                location: point,
            }),
        /Security/,
    );
    const closed = security(running, 'end-security', '09:00');
    assert.equal(closed.trips[0]?.completedAt, at('09:00'));
    assert.equal(closed.fleet?.[0]?.status, 'held');
    assert.equal(workComparison(closed, closed.workSession!).referenceMinutes, 65);
});

test('a home departure needs no Passenger boarding scan and driver closure does not approve working hours', () => {
    const created = create(
        clocked(),
        input({
            kind: 'management',
            origin: 'Rumah Management',
            destination: 'Restoran',
            finalLocation: 'Rumah Management',
            purpose: 'Makan malam',
        }),
    );
    assert.equal(tripState(created.trips[0]!), 'ready');
    assert.deepEqual(availableTripConfirmations(created.trips[0]!), []);
    const running = drive(created);
    const visited = applyFlowCommand(running, {
        type: 'trip-visit',
        id: 'TRP-001',
        at: at('09:00'),
        description: 'Menunggu di restoran',
        location: null,
    });
    assert.equal(visited.trips[0]?.completedAt, null);
    const ended = applyFlowCommand(visited, {
        type: 'trip-finish',
        id: 'TRP-001',
        at: at('10:00'),
        location: null,
    });
    assert.equal(ended.vehicleLocation, 'Rumah Management');
    assert.equal(ended.workSession?.clockOutAt, null);
    assert.equal(workComparison(ended, ended.workSession!).endAt, null);
    assert.equal(ended.fleet?.[0]?.status, 'held');
});

test('one named representative confirms the session without forging verification or auto Clock OUT', () => {
    const running = drive(
        create(
            clocked(),
            input({ origin: 'Hotel', destination: 'Pameran', finalLocation: 'Hotel' }),
        ),
    );
    const ended = applyFlowCommand(running, {
        type: 'trip-finish',
        id: 'TRP-001',
        at: at('16:45'),
        location: null,
    });
    const common = {
        at: at('16:45'),
        sessionId: ended.workSession!.id,
        actor: 'Bapak Adi',
        role: 'Passenger' as const,
        location: null,
    };
    assert.throws(
        () => applyFlowCommand(ended, { ...common, type: 'work-confirm-end' }),
        /Minta konfirmasi/,
    );
    const requested = applyFlowCommand(ended, { ...common, type: 'work-request-end' });
    assert.throws(
        () =>
            applyFlowCommand(requested, { ...common, role: 'Security', type: 'work-confirm-end' }),
        /Pihak/,
    );
    const confirmed = applyFlowCommand(requested, { ...common, type: 'work-confirm-end' });
    assert.equal(confirmed.workSession?.clockOutAt, null);
    assert.equal(confirmed.workSession?.review, 'pending');
    assert.equal(workComparison(confirmed, confirmed.workSession!).endAt, at('16:45'));
    assert.throws(
        () => applyFlowCommand(confirmed, { ...common, type: 'work-confirm-end' }),
        /sudah tercatat/,
    );
    const washed = applyFlowCommand(confirmed, {
        type: 'vehicle-activity',
        at: at('17:00'),
        vehicleId: 'v1',
        value: 'Cuci mobil',
    });
    const out = applyFlowCommand(washed, {
        type: 'clock-out',
        at: at('18:30'),
        locationId: 'outside',
        location: outside,
        reason: 'Selesai cuci dan persiapan di hotel',
    });
    assert.equal(workComparison(out, out.workSession!).differenceMinutes, 105);
    assert.equal(out.fleet?.[0]?.status, 'held');
});

test('the explicit ready action releases a cleaned vehicle while preserving its default driver', () => {
    let state = applyFlowCommand(clocked(), {
        type: 'vehicle-use',
        at: at('07:00'),
        vehicleId: 'v1',
        value: '',
    });
    state = applyFlowCommand(state, {
        type: 'vehicle-activity',
        at: at('07:05'),
        vehicleId: 'v1',
        value: 'Cuci mobil',
    });
    assert.equal(state.fleet?.[0]?.status, 'held');
    state = applyFlowCommand(state, {
        type: 'vehicle-standby',
        at: at('07:10'),
        vehicleId: 'v1',
        value: 'Hotel Solo',
    });
    state = applyFlowCommand(state, {
        type: 'vehicle-ready',
        at: at('07:15'),
        vehicleId: 'v1',
        value: '',
    });
    assert.equal(state.fleet?.[0]?.status, 'available');
    assert.equal(state.fleet?.[0]?.usedById, null);
    assert.equal(state.driver.defaultVehicleId, 'v1');
    assert.equal(state.vehicleLocation, 'Hotel Solo');
    assert.equal(
        state.fleetEvents?.find((event) => event.durationMinutes !== undefined)?.durationMinutes,
        10,
    );
});

test('a borrowed vehicle keeps its own default driver and cannot be claimed twice', () => {
    const state = base();
    Object.assign(state.fleet![0]!, { status: 'held', usedById: 'd2', usedByName: 'Andi' });
    assert.throws(
        () =>
            applyFlowCommand(state, {
                type: 'vehicle-use',
                at: state.asOf,
                vehicleId: 'v1',
                value: '',
            }),
        /belum tersedia/,
    );
    const borrowed = applyFlowCommand(state, {
        type: 'vehicle-use',
        at: state.asOf,
        vehicleId: 'v2',
        value: '',
    });
    assert.equal(borrowed.vehicle.id, 'v2');
    assert.equal(borrowed.driver.defaultVehicleId, 'v1');
    assert.equal(borrowed.fleet?.[1]?.defaultDriverName, 'Andi');
    assert.throws(
        () =>
            applyFlowCommand(borrowed, {
                type: 'vehicle-use',
                at: borrowed.asOf,
                vehicleId: 'v2',
                value: '',
            }),
        /belum tersedia/,
    );
});

test('fleet, session confirmation and supporting activities replay together after refresh', () => {
    const initial = base();
    const events: FlowCommand[] = [
        {
            type: 'clock-in',
            at: at('07:00'),
            locationId: 'inside',
            location: point,
            rules,
            reason: '',
        },
        {
            type: 'trip-create',
            id: 'TRP-001',
            at: at('07:00'),
            source: 'driver',
            location: point,
            input: input({ origin: 'Hotel', destination: 'Pameran', finalLocation: 'Hotel' }),
        },
        { type: 'trip-drive-in', id: 'TRP-001', at: at('08:00'), location: null },
        { type: 'trip-finish', id: 'TRP-001', at: at('16:45'), location: null },
        {
            type: 'work-request-end',
            at: at('16:45'),
            sessionId: `attendance-d1-${at('07:00')}`,
            actor: 'Budi',
            role: 'Passenger',
            location: null,
        },
        {
            type: 'work-confirm-end',
            at: at('16:45'),
            sessionId: `attendance-d1-${at('07:00')}`,
            actor: 'Bapak Adi',
            role: 'Passenger',
            location: null,
        },
        { type: 'vehicle-activity', at: at('17:00'), vehicleId: 'v1', value: 'Cuci mobil' },
        { type: 'vehicle-ready', at: at('17:30'), vehicleId: 'v1', value: '' },
        {
            type: 'clock-out',
            at: at('18:30'),
            locationId: 'outside',
            location: outside,
            reason: 'Selesai persiapan',
        },
    ];
    const log: DemoFlowLog = {
        version: 1,
        driverId: 'd1',
        scenarioId: 'before-work',
        initialAsOf: initial.asOf,
        asOf: at('18:30'),
        locationId: 'outside',
        events,
    };
    const restored = replayFlowLog(initial, JSON.parse(JSON.stringify(log)));
    assert.ok(restored);
    assert.equal(restored.overview.trips[0]?.completedAt, at('16:45'));
    assert.equal(restored.overview.fleet?.[0]?.status, 'available');
    assert.equal(
        workComparison(restored.overview, restored.overview.workSession!).differenceMinutes,
        105,
    );
    assert.equal(restored.overview.workSession?.attendance?.clockOutReason, 'Selesai persiapan');
});

test('an earlier session confirmation cannot authorize a later Trip even at identical demo timestamps', () => {
    let state = drive(
        create(
            clocked(),
            input({ origin: 'Hotel', destination: 'Pameran', finalLocation: 'Hotel' }),
        ),
    );
    state = applyFlowCommand(state, {
        type: 'trip-finish',
        id: 'TRP-001',
        at: at('09:00'),
        location: null,
    });
    const common = {
        at: at('09:00'),
        sessionId: state.workSession!.id,
        actor: 'Bapak Adi',
        role: 'Passenger' as const,
        location: null,
    };
    state = applyFlowCommand(state, { type: 'work-request-end', ...common });
    state = applyFlowCommand(state, { type: 'work-confirm-end', ...common });
    state = create(
        state,
        input({ origin: 'Hotel', destination: 'Kantor', finalLocation: 'Hotel' }),
        'TRP-002',
    );
    assert.equal(workComparison(state, state.workSession!).endAt, null);
    assert.equal(state.workSession?.workEvidence?.length, 1);
    assert.equal(state.workSession?.endRequestedAt, undefined);
});

test('changing vehicles after Clock OUT does not change the recorded final work location or its confirmer', () => {
    let state = drive(
        create(
            clocked(),
            input({ origin: 'Hotel', destination: 'Pameran', finalLocation: 'Hotel' }),
        ),
    );
    state = applyFlowCommand(state, {
        type: 'trip-finish',
        id: 'TRP-001',
        at: at('16:45'),
        location: null,
    });
    state = applyFlowCommand(state, {
        type: 'clock-out',
        at: at('17:00'),
        locationId: 'outside',
        location: outside,
        reason: 'Selesai di hotel',
    });
    state = applyFlowCommand(state, {
        type: 'vehicle-ready',
        at: at('17:00'),
        vehicleId: 'v1',
        value: '',
    });
    state = applyFlowCommand(state, {
        type: 'vehicle-use',
        at: at('17:00'),
        vehicleId: 'v2',
        value: '',
    });
    assert.equal(state.vehicleLocation, 'AST 1');
    assert.equal(state.workSession?.workEndLocation, 'Hotel');
    assert.equal(expectedEndRole(state), 'Passenger');
    assert.equal(state.trips[0]?.workflow?.vehicle.id, 'v1');
});

test('corrupt radius settings and non-string outside explanations are rejected during replay', () => {
    const initial = base();
    const saved: DemoFlowLog = {
        version: 1,
        driverId: 'd1',
        scenarioId: 'before-work',
        initialAsOf: initial.asOf,
        asOf: initial.asOf,
        locationId: 'inside',
        events: [
            {
                type: 'clock-in',
                at: initial.asOf,
                locationId: 'inside',
                location: point,
                rules,
                reason: '',
            },
        ],
    };
    const corrupt = JSON.parse(JSON.stringify(saved));
    corrupt.events[0].rules.additionalGeofences = [null];
    assert.equal(replayFlowLog(initial, corrupt), null);
    const wrongReason = JSON.parse(JSON.stringify(saved));
    wrongReason.events.push({
        type: 'clock-out',
        at: at('17:00'),
        locationId: 'outside',
        location: outside,
        reason: 123,
    });
    wrongReason.asOf = at('17:00');
    assert.equal(replayFlowLog(initial, wrongReason), null);
});
