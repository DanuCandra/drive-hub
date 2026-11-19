import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createHash } from 'node:crypto';
import {
    applyTripCommand,
    availableTripConfirmations,
    tripEvents,
} from '../../resources/js/lib/trip-flow.ts';
import { applyFlowCommand, replayFlowLog } from '../../resources/js/lib/flow-log.ts';
import { recordClockIn, recordClockOut } from '../../resources/js/lib/attendance.ts';
import { isBusinessTripActive, workSessions } from '../../resources/js/lib/business-trip.ts';
import {
    deriveDriverOverview,
    tripDuration,
    workDuration,
} from '../../resources/js/lib/driver-overview.ts';
import { demoQrModules } from '../../resources/js/lib/demo-qr.ts';
import type { DriverOverview } from '../../resources/js/types/driver.ts';
import type { AttendanceRules, DemoLocation } from '../../resources/js/types/attendance.ts';
import type { CreateTripInput, TripConfirmationAction } from '../../resources/js/types/trip.ts';
import type { DemoFlowLog, FlowCommand } from '../../resources/js/types/flow.ts';

const at = (time: string) => `2026-11-13T${time}:00+07:00`;
const point: DemoLocation = {
    id: 'inside',
    name: 'AST 1',
    latitude: -7,
    longitude: 110,
    accuracyMeters: 8,
    method: 'demo',
};
const outside: DemoLocation = {
    ...point,
    id: 'outside',
    name: 'Hotel',
    latitude: -6.2,
    longitude: 106.8,
};
const rules = (timestamp = at('05:30')): AttendanceRules => ({
    shiftStartsAt: timestamp,
    earlyWindowMinutes: 20,
    geofence: { id: 'ast1', name: 'AST 1', latitude: -7, longitude: 110, radiusMeters: 100 },
});
const base = (): DriverOverview => ({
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
    asOf: at('07:00'),
    vehicleLocation: 'AST 1',
    workSession: null,
    trips: [],
});
const working = () => recordClockIn(base(), at('07:00'), rules(), point, '');
const input = (overrides: Partial<CreateTripInput> = {}): CreateTripInput => ({
    kind: 'inter-office',
    vehicleId: 'vehicle',
    origin: 'AST 1',
    destination: 'AST 2',
    passenger: 'Dewi',
    finalLocation: 'AST 2',
    notes: '',
    ...overrides,
});
const create = (overview = working(), form = input(), source: 'driver' | 'security' = 'driver') =>
    applyTripCommand(overview, {
        type: 'trip-create',
        id: 'TRP-001',
        at: at('08:00'),
        input: form,
        source,
        location: point,
    });
const confirm = (overview: DriverOverview, action: TripConfirmationAction, time: string) =>
    applyTripCommand(overview, {
        type: 'trip-confirm',
        id: 'TRP-001',
        at: at(time),
        action,
        location: point,
    });
const ready = (form = input()) =>
    confirm(confirm(create(working(), form), 'start-security', '08:05'), 'start-guest', '08:10');
const drive = (overview = ready()) =>
    applyTripCommand(overview, {
        type: 'trip-drive-in',
        id: 'TRP-001',
        at: at('08:15'),
        location: point,
    });
const bbase = (): DriverOverview => ({
    ...base(),
    asOf: '2026-11-16T04:00:00+07:00',
    scenarioId: 'business-trip',
    vehicleLocation: 'Hotel',
    businessTrip: {
        id: 'BT-001',
        driverId: 'driver',
        vehicleId: 'vehicle',
        title: 'Dinas Jakarta',
        origin: 'Semarang',
        destination: 'Jakarta',
        startsOn: '2026-11-16',
        endsOn: '2026-11-22',
        status: 'active',
    },
});
const bworking = () =>
    recordClockIn(
        bbase(),
        '2026-11-16T04:00:00+07:00',
        rules('2026-11-16T05:30:00+07:00'),
        outside,
        '',
    );
const bcreate = () =>
    applyTripCommand(bworking(), {
        type: 'trip-create',
        id: 'TRP-001',
        at: '2026-11-16T04:10:00+07:00',
        input: input({
            kind: 'business',
            origin: 'Hotel',
            destination: 'Pameran',
            finalLocation: 'Pameran',
        }),
        source: 'driver',
        location: outside,
    });

test('creating a Trip requires an active work session', () => {
    assert.throws(() => create(base()), /Clock IN/);
    assert.throws(() => create(recordClockOut(working(), at('07:30'), outside)), /Clock IN/);
});
test('creation records assigned vehicle/session and does not start duration', () => {
    const overview = create();
    const trip = overview.trips[0]!;
    assert.equal(tripDuration(trip, at('09:00')), 0);
    assert.equal(trip.workflow?.workSessionId, overview.workSession?.id);
    assert.equal(trip.workflow?.vehicle.plate, 'H 9071 AS');
    assert.equal(trip.workflow?.events[0]?.role, 'Driver');
});
test('one unfinished Trip includes waiting and ready Trips', () => {
    for (const overview of [create(), ready(), drive()])
        assert.throws(
            () =>
                applyTripCommand(overview, {
                    type: 'trip-create',
                    id: 'TRP-002',
                    at: at('09:00'),
                    input: input(),
                    source: 'driver',
                    location: point,
                }),
            /Selesaikan Trip sebelumnya/,
        );
});
test('Security approval alone does not authorize inter-office Drive In', () => {
    const overview = confirm(create(), 'start-security', '08:05');
    assert.throws(() => drive(overview), /Lengkapi konfirmasi/);
    assert.deepEqual(availableTripConfirmations(overview.trips[0]!), ['start-guest']);
});
test('Guest boarding follows Security and cannot be applied to another scenario', () => {
    assert.throws(() => confirm(create(), 'start-guest', '08:05'), /belum sesuai tahap/);
    assert.throws(
        () =>
            confirm(
                create(
                    working(),
                    input({
                        kind: 'section-pickup',
                        destination: 'Titik jemput',
                        finalLocation: 'AST 1',
                    }),
                ),
                'start-guest',
                '08:05',
            ),
        /belum sesuai tahap/,
    );
});
test('complete confirmations still leave a zero duration until Driver Drive In', () => {
    const overview = ready();
    assert.equal(tripDuration(overview.trips[0]!, at('09:00')), 0);
    assert.equal(tripDuration(drive(overview).trips[0]!, at('09:00')), 45);
});
test('Guest drop-off keeps Trip active until final Security, which changes last location', () => {
    const dropped = confirm(drive(), 'guest-drop', '09:00');
    assert.equal(dropped.trips[0]?.completedAt, null);
    assert.equal(dropped.vehicleLocation, 'AST 1');
    const finished = confirm(dropped, 'end-security', '09:10');
    assert.equal(tripDuration(finished.trips[0]!, at('17:00')), 55);
    assert.equal(finished.vehicleLocation, 'AST 2');
    assert.equal(finished.trips[0]?.workflow?.review, 'pending');
    assert.equal(workDuration(finished.workSession, at('09:10')), 130);
});
test('returning to the origin uses final Security there and includes the return duration', () => {
    const dropped = confirm(drive(ready(input({ finalLocation: 'AST 1' }))), 'guest-drop', '09:00');
    const finished = confirm(dropped, 'end-security', '10:00');
    assert.equal(finished.trips[0]?.endConfirmation.actor, 'Security AST 1');
    assert.equal(finished.vehicleLocation, 'AST 1');
    assert.equal(tripDuration(finished.trips[0]!, at('17:00')), 105);
});
test('final Security cannot skip required Guest drop-off', () => {
    assert.throws(() => confirm(drive(), 'end-security', '09:00'), /belum sesuai tahap/);
});
test('section pickup requires only initial and final Security, no Guest scans', () => {
    const approved = confirm(
        create(
            working(),
            input({ kind: 'section-pickup', destination: 'Titik jemput', finalLocation: 'AST 1' }),
        ),
        'start-security',
        '08:05',
    );
    const active = drive(approved);
    assert.deepEqual(availableTripConfirmations(active.trips[0]!), ['end-security']);
    assert.equal(confirm(active, 'end-security', '09:00').trips[0]?.completedAt, at('09:00'));
});
test('Security assignment has a distinct creation actor and does not self-approve', () => {
    const overview = create(
        working(),
        input({ kind: 'section-pickup', destination: 'Jemput', finalLocation: 'AST 1' }),
        'security',
    );
    assert.equal(overview.trips[0]?.workflow?.source, 'security');
    assert.equal(overview.trips[0]?.workflow?.events[0]?.role, 'Security');
    assert.equal(overview.trips[0]?.startConfirmations[0]?.at, null);
});
test('home Management scan/drop completes without an invented Security close', () => {
    const home = {
        ...working(),
        driver: { ...working().driver, location: { id: 'home', name: 'Rumah Management' } },
        vehicleLocation: 'Rumah Management',
    };
    const created = create(
        home,
        input({
            kind: 'management',
            origin: 'Rumah Management',
            destination: 'AST 1',
            finalLocation: 'AST 1',
        }),
    );
    const finished = confirm(
        drive(confirm(created, 'start-management', '08:05')),
        'end-management',
        '09:00',
    );
    assert.equal(finished.trips[0]?.completedAt, at('09:00'));
    assert.equal(finished.trips[0]?.dropOffAt, at('09:00'));
    assert.equal(finished.vehicleLocation, 'AST 1');
    assert.match(finished.vehicleLocationNote!, /belum ditetapkan/);
    assert.equal(
        tripEvents(finished.trips[0]!).some((event) => event.role === 'Security'),
        false,
    );
    const next = applyTripCommand(finished, {
        type: 'trip-create',
        id: 'TRP-002',
        at: at('09:05'),
        source: 'driver',
        input: input(),
        location: point,
    });
    assert.deepEqual(availableTripConfirmations(next.trips[1]!), ['start-security']);
});
test('without-scan exceptions are not available on Normal Duty', () => {
    assert.throws(
        () =>
            applyTripCommand(create(), {
                type: 'trip-exception-start',
                id: 'TRP-001',
                at: at('08:05'),
                reason: 'Sibuk',
                location: point,
            }),
        /hanya tersedia pada Business Trip/,
    );
});
test('active Business Trip allows early out-of-geofence Clock IN without an invented reason', () => {
    const overview = bworking();
    assert.equal(overview.workSession?.effectiveStartAt, '2026-11-16T04:00:00+07:00');
    assert.equal(overview.workSession?.attendance?.kind, 'business-trip');
    assert.equal(overview.workSession?.businessTripId, 'BT-001');
});
test('flexible attendance does not leak outside the assignment dates or driver', () => {
    for (const time of ['2026-11-15T04:00:00+07:00', '2026-11-23T04:00:00+07:00']) {
        const overview = { ...bbase(), asOf: time };
        assert.equal(isBusinessTripActive(overview.businessTrip, 'driver', time), false);
        assert.throws(
            () => recordClockIn(overview, time, rules(time), outside, ''),
            /di dalam area/,
        );
    }
    assert.equal(
        isBusinessTripActive(bbase().businessTrip, 'other-driver', '2026-11-16T04:00:00+07:00'),
        false,
    );
});
test('Business Trip creation links to the active parent and current work session', () => {
    const overview = bcreate();
    assert.equal(overview.trips[0]?.workflow?.businessTripId, 'BT-001');
    assert.equal(overview.trips[0]?.workflow?.workSessionId, overview.workSession?.id);
    assert.throws(
        () =>
            create(
                working(),
                input({
                    kind: 'business',
                    origin: 'Hotel',
                    destination: 'Pameran',
                    finalLocation: 'Pameran',
                }),
            ),
        /Business Trip aktif/,
    );
});
test('Business Trip can use Management approval and end, without Security', () => {
    let overview = bcreate();
    overview = applyTripCommand(overview, {
        type: 'trip-confirm',
        id: 'TRP-001',
        at: '2026-11-16T04:15:00+07:00',
        action: 'start-management',
        location: outside,
    });
    overview = applyTripCommand(overview, {
        type: 'trip-drive-in',
        id: 'TRP-001',
        at: '2026-11-16T04:20:00+07:00',
        location: outside,
    });
    overview = applyTripCommand(overview, {
        type: 'trip-confirm',
        id: 'TRP-001',
        at: '2026-11-16T05:00:00+07:00',
        action: 'end-management',
        location: outside,
    });
    assert.equal(tripDuration(overview.trips[0]!, overview.asOf), 40);
    assert.equal(overview.businessTrip?.status, 'active');
});
test('without-scan start/end require separate reasons and preserve the missing confirmations', () => {
    const created = bcreate();
    assert.throws(
        () =>
            applyTripCommand(created, {
                type: 'trip-exception-start',
                id: 'TRP-001',
                at: created.asOf,
                location: outside,
                reason: ' ',
            }),
        /Isi alasan/,
    );
    const active = applyTripCommand(created, {
        type: 'trip-exception-start',
        id: 'TRP-001',
        at: created.asOf,
        location: outside,
        reason: 'Management tidak dapat scan saat berangkat.',
    });
    assert.equal(active.trips[0]?.startConfirmations[0]?.at, null);
    assert.equal(active.trips[0]?.workflow?.review, 'pending-ga');
    assert.throws(
        () =>
            applyTripCommand(active, {
                type: 'trip-exception-end',
                id: 'TRP-001',
                at: '2026-11-16T05:00:00+07:00',
                location: outside,
                reason: '',
                finalLocation: 'Pameran',
            }),
        /Isi alasan/,
    );
    const closed = applyTripCommand(active, {
        type: 'trip-exception-end',
        id: 'TRP-001',
        at: '2026-11-16T05:00:00+07:00',
        location: outside,
        reason: 'Management sibuk saat tiba.',
        finalLocation: 'Pameran',
    });
    assert.equal(closed.trips[0]?.endConfirmation.at, null);
    assert.equal(closed.trips[0]?.completedAt, '2026-11-16T05:00:00+07:00');
    assert.match(closed.vehicleLocationNote!, /dilaporkan Driver/);
    assert.deepEqual(
        closed.trips[0]?.workflow?.events
            .filter((event) => event.reason)
            .map((event) => event.reason),
        ['Management tidak dapat scan saat berangkat.', 'Management sibuk saat tiba.'],
    );
});
test('without-scan end cannot precede Drive In or apply twice', () => {
    assert.throws(
        () =>
            applyTripCommand(bcreate(), {
                type: 'trip-exception-end',
                id: 'TRP-001',
                at: '2026-11-16T05:00:00+07:00',
                reason: 'Sibuk',
                finalLocation: 'Hotel',
                location: outside,
            }),
        /belum dimulai/,
    );
});
test('a closed daily session does not close Business Trip or become continuous work', () => {
    const closed = recordClockOut(bworking(), '2026-11-16T17:00:00+07:00', outside);
    const next = recordClockIn(
        closed,
        '2026-11-17T07:00:00+07:00',
        rules('2026-11-17T05:30:00+07:00'),
        outside,
        '',
    );
    assert.equal(workSessions(next).length, 2);
    assert.equal(workDuration(next.previousWorkSessions![0]!, next.asOf), 780);
    assert.equal(workDuration(next.workSession, next.asOf), 0);
    assert.equal(next.businessTrip?.status, 'active');
    assert.equal(deriveDriverOverview(next).tripCount, 0);
});
test('successive zero-length demo sessions still get distinct identities', () => {
    const closed = recordClockOut(bworking(), bworking().asOf, outside);
    const next = recordClockIn(
        closed,
        closed.asOf,
        rules('2026-11-16T05:30:00+07:00'),
        outside,
        '',
    );
    assert.notEqual(next.workSession?.id, next.previousWorkSessions?.[0]?.id);
});
test('commands leave all prior event evidence unchanged', () => {
    const before = drive();
    const saved = structuredClone(before);
    const after = confirm(before, 'guest-drop', '09:00');
    assert.deepEqual(before, saved);
    assert.deepEqual(
        after.trips[0]?.workflow?.events.slice(0, -1),
        before.trips[0]?.workflow?.events,
    );
});
test('repeated confirmations and Drive In are rejected instead of overwriting evidence', () => {
    assert.throws(() => confirm(ready(), 'start-security', '08:10'), /belum sesuai tahap/);
    assert.throws(() => drive(drive()), /sudah tercatat/);
    const dropped = confirm(drive(), 'guest-drop', '09:00');
    assert.throws(() => confirm(dropped, 'guest-drop', '09:05'), /belum sesuai tahap/);
    assert.throws(
        () => confirm(confirm(dropped, 'end-security', '09:10'), 'end-security', '09:15'),
        /sudah selesai/,
    );
});
test('field validation rejects unknown scenarios and wrong vehicle', () => {
    for (const form of [
        input({ passenger: ' ' }),
        input({ vehicleId: 'other' }),
        input({ kind: 'toString' as CreateTripInput['kind'] }),
        input({ destination: 'AST 1' }),
        input({ notes: 'x'.repeat(501) }),
    ])
        assert.throws(() => create(working(), form));
});
test('a Trip can retain a genuinely unavailable event point without inventing GPS', () => {
    const result = applyTripCommand(working(), {
        type: 'trip-create',
        id: 'TRP-001',
        at: at('08:00'),
        input: input(),
        source: 'driver',
        location: null,
    });
    assert.equal(result.trips[0]?.workflow?.events[0]?.location, null);
});
test('pending early attendance review does not block normal Trip work', () => {
    const early = recordClockIn(
        { ...base(), asOf: at('04:00') },
        at('04:00'),
        rules(),
        point,
        'Jemput pagi',
    );
    assert.equal(create(early).trips.length, 1);
    assert.equal(early.workSession?.effectiveStartAt, null);
});

const commands = (): FlowCommand[] => [
    {
        type: 'clock-in',
        at: at('07:00'),
        locationId: 'inside',
        location: point,
        reason: '',
        rules: rules(),
    },
    {
        type: 'trip-create',
        id: 'TRP-001',
        at: at('08:00'),
        input: input(),
        source: 'driver',
        location: point,
    },
    {
        type: 'trip-confirm',
        id: 'TRP-001',
        at: at('08:05'),
        action: 'start-security',
        location: point,
    },
    {
        type: 'trip-confirm',
        id: 'TRP-001',
        at: at('08:10'),
        action: 'start-guest',
        location: point,
    },
    { type: 'trip-drive-in', id: 'TRP-001', at: at('08:15'), location: point },
    { type: 'trip-confirm', id: 'TRP-001', at: at('09:00'), action: 'guest-drop', location: point },
    {
        type: 'trip-confirm',
        id: 'TRP-001',
        at: at('09:10'),
        action: 'end-security',
        location: point,
    },
    { type: 'clock-out', at: at('17:00'), locationId: 'outside', location: outside },
];
const log = (): DemoFlowLog => ({
    version: 1,
    driverId: 'driver',
    scenarioId: 'before-work',
    initialAsOf: at('07:00'),
    asOf: at('17:00'),
    locationId: 'outside',
    events: commands(),
});
test('refresh replays interleaved attendance and Trip events without resetting either', () => {
    const result = replayFlowLog(base(), log());
    assert.ok(result);
    const expected = commands().reduce(
        (overview, command) => applyFlowCommand(overview, command),
        base(),
    );
    assert.deepEqual(result.overview, expected);
    assert.equal(workDuration(result.overview.workSession, result.overview.asOf), 600);
    assert.equal(tripDuration(result.overview.trips[0]!, result.overview.asOf), 55);
});
test('legacy attendance commands without embedded locations can migrate via their original points', () => {
    const legacy = {
        ...log(),
        events: [
            { type: 'clock-in', at: at('07:00'), locationId: 'inside', reason: '', rules: rules() },
            { type: 'clock-out', at: at('17:00'), locationId: 'outside' },
        ],
    };
    const result = replayFlowLog(base(), legacy, [point, outside]);
    assert.equal(workDuration(result!.overview.workSession, result!.overview.asOf), 600);
});
test('corrupt, foreign, duplicate or out-of-order flow logs are ignored safely', () => {
    for (const saved of [
        null,
        {},
        { ...log(), driverId: 'other' },
        { ...log(), scenarioId: 'working' },
        { ...log(), version: 2 },
        { ...log(), asOf: at('04:00') },
        { ...log(), events: [commands()[0], commands()[1], commands()[3]] },
        { ...log(), events: [commands()[0], commands()[1], commands()[1]] },
        { ...log(), events: [{ ...commands()[1], location: { ...point, latitude: 999 } }] },
    ])
        assert.equal(replayFlowLog(base(), saved), null);
});
test('multiday Business Trip sessions restore with their independent clocks', () => {
    const startAt = '2026-11-16T04:00:00+07:00';
    const events: FlowCommand[] = [
        {
            type: 'clock-in',
            at: startAt,
            locationId: 'outside',
            location: outside,
            reason: '',
            rules: rules('2026-11-16T05:30:00+07:00'),
        },
        {
            type: 'clock-out',
            at: '2026-11-16T17:00:00+07:00',
            locationId: 'outside',
            location: outside,
        },
        {
            type: 'clock-in',
            at: '2026-11-17T07:00:00+07:00',
            locationId: 'outside',
            location: outside,
            reason: '',
            rules: rules('2026-11-17T05:30:00+07:00'),
        },
    ];
    const saved = {
        ...log(),
        scenarioId: 'business-trip',
        initialAsOf: startAt,
        asOf: '2026-11-17T08:00:00+07:00',
        events,
    };
    const result = replayFlowLog(bbase(), saved);
    assert.ok(result);
    assert.equal(workSessions(result.overview).length, 2);
    assert.equal(workDuration(result.overview.workSession, result.overview.asOf), 60);
    assert.equal(
        workDuration(result.overview.previousWorkSessions![0]!, result.overview.asOf),
        780,
    );
});
test('QR module output matches independent Nayuki v1-L byte-mode mask-0 reference', () => {
    const modules = demoQrModules('DEMO:TRP-001');
    const digest = createHash('sha256')
        .update(modules.map((row) => row.map((value) => (value ? '1' : '0')).join('')).join('\n'))
        .digest('hex');
    assert.equal(digest, 'a6143d4e8cf6370b80d32e2aac4057deadc5acca803786d249f5225b2a6d96f4');
    assert.equal(modules.length, 21);
    assert.equal(
        modules.every((row) => row.length === 21),
        true,
    );
    assert.throws(() => demoQrModules('x'.repeat(18)));
    assert.throws(() => demoQrModules('é'));
});

test('Management dinner visits do not end the Trip before the final return home', () => {
    const created = create(
        working(),
        input({
            kind: 'management',
            purpose: 'Makan malam',
            destination: 'Restoran Pak Budi',
            finalLocation: 'Rumah Management',
        }),
    );
    const approved = confirm(
        confirm(created, 'start-security', '08:05'),
        'start-management',
        '08:10',
    );
    const active = drive(approved);
    const visited = confirm(active, 'management-drop', '08:45');
    assert.equal(visited.trips[0]?.completedAt, null);
    assert.equal(visited.vehicleLocation, 'AST 1');
    assert.equal(tripDuration(visited.trips[0]!, at('09:00')), 45);
    const home = confirm(visited, 'end-management', '09:30');
    assert.equal(home.trips[0]?.completedAt, at('09:30'));
    assert.equal(home.trips[0]?.dropOffAt, at('08:45'));
    assert.equal(home.trips[0]?.endConfirmation.at, at('09:30'));
    assert.equal(home.vehicleLocation, 'Rumah Management');
    assert.equal(tripDuration(home.trips[0]!, at('10:00')), 75);
});

test('final location changes preserve initial plan, approvals, duration start and audit', () => {
    const active = drive();
    const original = structuredClone(active);
    const changed = applyTripCommand(active, {
        type: 'trip-change-final',
        id: 'TRP-001',
        at: at('08:30'),
        finalLocation: 'AST 1',
        reason: 'Kembali ke kantor asal',
        location: point,
    });
    assert.deepEqual(active, original);
    assert.equal(changed.trips[0]?.workflow?.initialFinalLocation, 'AST 2');
    assert.equal(changed.trips[0]?.workflow?.finalLocation, 'AST 1');
    assert.equal(changed.trips[0]?.driveInAt, at('08:15'));
    assert.deepEqual(changed.trips[0]?.startConfirmations, active.trips[0]?.startConfirmations);
    assert.equal(changed.vehicleLocation, 'AST 1');
    assert.equal(changed.trips[0]?.endConfirmation.actor, 'Security AST 1');
    const event = changed.trips[0]?.workflow?.events.at(-1);
    assert.deepEqual([event?.previousValue, event?.value], ['AST 2', 'AST 1']);
    assert.equal(event?.reason, 'Kembali ke kantor asal');
    const finished = confirm(confirm(changed, 'guest-drop', '09:00'), 'end-security', '09:10');
    assert.equal(tripDuration(finished.trips[0]!, at('10:00')), 55);
    assert.throws(
        () =>
            applyTripCommand(finished, {
                type: 'trip-change-final',
                id: 'TRP-001',
                at: at('09:15'),
                finalLocation: 'AST 2',
                reason: '',
                location: point,
            }),
        /sudah selesai/,
    );
});

test('a Trip may defer its final location until underway', () => {
    const active = drive(ready(input({ finalLocation: '' })));
    const dropped = confirm(active, 'guest-drop', '09:00');
    assert.deepEqual(availableTripConfirmations(dropped.trips[0]!), []);
    assert.equal(dropped.trips[0]?.completedAt, null);
    const changed = applyTripCommand(dropped, {
        type: 'trip-change-final',
        id: 'TRP-001',
        at: at('09:05'),
        finalLocation: 'AST 1',
        reason: '',
        location: point,
    });
    assert.deepEqual(availableTripConfirmations(changed.trips[0]!), ['end-security']);
});

test('Guest outings outside AST retain the unresolved closing rule', () => {
    const active = drive(
        ready(input({ destination: 'Tempat olahraga', finalLocation: 'Rumah penumpang' })),
    );
    const dropped = confirm(active, 'guest-drop', '09:00');
    assert.equal(dropped.trips[0]?.endConfirmation.actor, 'Belum ditetapkan');
    assert.deepEqual(availableTripConfirmations(dropped.trips[0]!), []);
    assert.equal(dropped.trips[0]?.completedAt, null);
    assert.throws(() => confirm(dropped, 'end-management', '09:05'));
});

test('driver creates a Business Trip without an admin assignment or an active work session', () => {
    const command: FlowCommand = {
        type: 'business-create',
        id: 'BT-001',
        at: at('07:00'),
        input: {
            title: 'Kunjungan pelanggan',
            origin: 'Semarang',
            destination: 'Solo',
            startsOn: '2026-11-13',
            endsOn: '2026-11-16',
            vehicleId: 'vehicle',
            notes: 'Dinas dibuat sopir',
        },
    };
    const created = applyFlowCommand(base(), command);
    assert.equal(created.businessTrip?.createdBy, 'Budi');
    assert.equal(created.workSession, null);
    const clocked = recordClockIn(created, at('07:00'), rules(), outside, '');
    assert.equal(clocked.workSession?.businessTripId, 'BT-001');
    assert.equal(clocked.workSession?.attendance?.kind, 'business-trip');
    const saved = { ...log(), events: [command], asOf: at('07:00') };
    assert.deepEqual(replayFlowLog(base(), saved)?.overview, created);
});

test('creating a Business Trip links the open session without rewriting its clock evidence', () => {
    const before = working();
    const created = applyFlowCommand(before, {
        type: 'business-create',
        id: 'BT-001',
        at: at('08:00'),
        input: {
            title: 'Pelatihan',
            origin: 'AST 1',
            destination: 'Bandung',
            startsOn: '2026-11-13',
            endsOn: '2026-11-14',
            vehicleId: 'vehicle',
            notes: '',
        },
    });
    assert.equal(created.workSession?.clockInAt, before.workSession?.clockInAt);
    assert.equal(created.workSession?.effectiveStartAt, before.workSession?.effectiveStartAt);
    assert.equal(created.workSession?.businessTripId, 'BT-001');
    assert.throws(
        () =>
            applyFlowCommand(created, { type: 'business-complete', id: 'BT-001', at: at('08:10') }),
        /Clock OUT/,
    );
    const closed = recordClockOut(created, at('17:00'), outside);
    const finished = applyFlowCommand(closed, {
        type: 'business-complete',
        id: 'BT-001',
        at: at('17:00'),
    });
    assert.equal(finished.businessTrip?.status, 'completed');
    const next = applyFlowCommand(finished, {
        type: 'business-create',
        id: 'BT-002',
        at: at('17:00'),
        input: {
            title: 'Kegiatan besok',
            origin: 'Hotel',
            destination: 'Pameran',
            startsOn: '2026-11-14',
            endsOn: '2026-11-15',
            vehicleId: 'vehicle',
            notes: '',
        },
    });
    assert.equal(next.previousBusinessTrips?.[0]?.id, 'BT-001');
});

test('Business Trip creation validates dates and a single open parent', () => {
    const input = {
        title: 'Kunjungan',
        origin: 'AST 1',
        destination: 'Solo',
        startsOn: '2026-02-30',
        endsOn: '2026-11-16',
        vehicleId: 'vehicle',
        notes: '',
    };
    assert.throws(
        () =>
            applyFlowCommand(base(), {
                type: 'business-create',
                id: 'BT-001',
                at: at('07:00'),
                input,
            }),
        /tanggal/,
    );
    assert.throws(
        () =>
            applyFlowCommand(bbase(), {
                type: 'business-create',
                id: 'BT-002',
                at: bbase().asOf,
                input: { ...input, startsOn: '2026-11-16' },
            }),
        /belum selesai/,
    );
});

test('route updates and intermediate Management stops replay without losing the return journey', () => {
    const events: FlowCommand[] = [
        commands()[0]!,
        {
            type: 'trip-create',
            id: 'TRP-001',
            at: at('08:00'),
            source: 'driver',
            location: point,
            input: input({
                kind: 'management',
                purpose: 'Olahraga',
                destination: 'Lapangan tenis',
                finalLocation: 'Rumah Management',
            }),
        },
        {
            type: 'trip-confirm',
            id: 'TRP-001',
            at: at('08:05'),
            action: 'start-security',
            location: point,
        },
        {
            type: 'trip-confirm',
            id: 'TRP-001',
            at: at('08:10'),
            action: 'start-management',
            location: point,
        },
        { type: 'trip-drive-in', id: 'TRP-001', at: at('08:15'), location: point },
        {
            type: 'trip-confirm',
            id: 'TRP-001',
            at: at('08:45'),
            action: 'management-drop',
            location: null,
        },
        {
            type: 'trip-change-final',
            id: 'TRP-001',
            at: at('09:00'),
            location: point,
            finalLocation: 'Rumah Pak Andi',
            reason: 'Alamat kepulangan berubah',
        },
        {
            type: 'trip-confirm',
            id: 'TRP-001',
            at: at('09:30'),
            action: 'end-management',
            location: null,
        },
    ];
    const replay = replayFlowLog(base(), { ...log(), events, asOf: at('09:30') });
    assert.ok(replay);
    assert.equal(replay.overview.trips[0]?.driveInAt, at('08:15'));
    assert.equal(replay.overview.trips[0]?.completedAt, at('09:30'));
    assert.equal(replay.overview.trips[0]?.workflow?.events.length, 7);
    assert.equal(replay.overview.vehicleLocation, 'Rumah Pak Andi');
});

test('a meal return cannot be ended by choosing the visited restaurant as the final stop', () => {
    const created = create(
        working(),
        input({
            kind: 'management',
            purpose: 'Makan malam',
            destination: 'Restoran Melati',
            finalLocation: 'Restoran Melati',
        }),
    );
    const approved = confirm(
        confirm(created, 'start-security', '08:05'),
        'start-management',
        '08:10',
    );
    const visited = confirm(drive(approved), 'management-drop', '09:00');
    assert.equal(visited.trips[0]?.completedAt, null);
    assert.deepEqual(availableTripConfirmations(visited.trips[0]!), []);
    assert.throws(() => confirm(visited, 'end-management', '09:05'));
    const astPlan = applyTripCommand(visited, {
        type: 'trip-change-final',
        id: 'TRP-001',
        at: at('09:05'),
        finalLocation: 'AST 1',
        reason: '',
        location: point,
    });
    assert.deepEqual(availableTripConfirmations(astPlan.trips[0]!), []);
    assert.throws(() => confirm(astPlan, 'end-security', '09:10'));
});
