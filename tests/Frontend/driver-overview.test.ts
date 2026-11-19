import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    deriveDriverOverview,
    elapsedMinutes,
    formatClock,
    formatDuration,
    tripDuration,
    tripState,
    workDuration,
} from '../../resources/js/lib/driver-overview.ts';
import type {
    DriverOverview,
    TripSnapshot,
    WorkSessionSnapshot,
} from '../../resources/js/types/driver.ts';

const at = (time: string) => `2026-11-13T${time}:00+07:00`;
const session = (overrides: Partial<WorkSessionSnapshot> = {}): WorkSessionSnapshot => ({
    id: 'session',
    driverId: 'driver',
    clockInAt: at('05:20'),
    effectiveStartAt: at('05:30'),
    clockOutAt: null,
    effectiveEndAt: null,
    review: 'pending',
    ...overrides,
});
const trip = (overrides: Partial<TripSnapshot> = {}): TripSnapshot => ({
    id: 'trip',
    driverId: 'driver',
    kind: 'inter-office',
    title: 'Antar karyawan',
    origin: 'AST 1',
    destination: 'AST 2',
    passenger: 'Karyawan',
    workType: 'Normal Duty',
    createdAt: at('07:00'),
    driveInAt: null,
    dropOffAt: null,
    completedAt: null,
    startConfirmations: [
        { actor: 'Security AST 1', at: at('07:10') },
        { actor: 'Penumpang naik', at: at('07:15') },
    ],
    endConfirmation: { actor: 'Security AST 2', at: null },
    ...overrides,
});
const overview = (overrides: Partial<DriverOverview> = {}): DriverOverview => ({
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
    scenarioId: 'working',
    asOf: at('08:30'),
    vehicleLocation: 'AST 1',
    workSession: session(),
    trips: [],
    ...overrides,
});

test('normal early Clock IN retains raw time but work starts at the shift', () => {
    assert.equal(elapsedMinutes(session().clockInAt, at('08:30')), 190);
    assert.equal(workDuration(session(), at('08:30')), 180);
    assert.equal(workDuration(session(), at('05:25')), 0);
});

test('closed sessions stop at their effective end instead of the snapshot time', () => {
    assert.equal(
        workDuration(
            session({ clockOutAt: at('17:10'), effectiveEndAt: at('17:00') }),
            at('20:00'),
        ),
        690,
    );
    assert.equal(workDuration(null, at('20:00')), 0);
});

test('overnight work remains one session across midnight', () => {
    assert.equal(
        workDuration(
            session({
                clockInAt: at('06:00'),
                effectiveStartAt: at('06:00'),
                clockOutAt: '2026-11-14T03:00:00+07:00',
            }),
            '2026-11-14T04:00:00+07:00',
        ),
        1260,
    );
});

test('Trip creation and complete start confirmations do not start the timer', () => {
    assert.equal(tripState(trip()), 'ready');
    assert.equal(tripDuration(trip(), at('08:30')), 0);
});

test('all confirmations required by the Trip must be present before Drive In', () => {
    assert.equal(
        tripState(
            trip({
                startConfirmations: [
                    { actor: 'Security', at: at('07:10') },
                    { actor: 'Guest', at: null },
                ],
            }),
        ),
        'waiting',
    );
    assert.equal(tripState(trip({ startConfirmations: [] })), 'waiting');
});

test('section pickup requires Security without inventing a Guest requirement', () => {
    assert.equal(
        tripState(
            trip({
                kind: 'section-pickup',
                startConfirmations: [{ actor: 'Security', at: at('07:10') }],
            }),
        ),
        'ready',
    );
});

test('Guest drop-off does not complete an inter-office Trip or stop its duration', () => {
    const active = trip({ driveInAt: at('08:00'), dropOffAt: at('09:00') });
    assert.equal(tripState(active), 'active');
    assert.equal(tripDuration(active, at('09:15')), 75);
    assert.equal(deriveDriverOverview(overview({ trips: [active] })).currentTrip?.id, active.id);
});

test('completed Trip stops at its recorded completion', () => {
    const completed = trip({
        driveInAt: at('08:00'),
        dropOffAt: at('08:55'),
        completedAt: at('09:00'),
        endConfirmation: { actor: 'Security AST 2', at: at('09:00') },
    });
    assert.equal(tripState(completed), 'completed');
    assert.equal(tripDuration(completed, at('17:00')), 60);
});

test('work, Trip duration and counts remain independent', () => {
    const result = deriveDriverOverview(
        overview({
            asOf: at('17:10'),
            workSession: session({
                clockInAt: at('07:00'),
                effectiveStartAt: at('07:00'),
                clockOutAt: at('17:00'),
            }),
            trips: [
                trip({ id: 'a', driveInAt: at('08:00'), completedAt: at('09:00') }),
                trip({ id: 'b', driveInAt: at('10:00'), completedAt: at('11:30') }),
                trip({ id: 'c', driveInAt: at('13:00'), completedAt: at('15:00') }),
            ],
        }),
    );
    assert.deepEqual(
        [result.workMinutes, result.tripMinutes, result.tripCount, result.completedTrips],
        [600, 270, 3, 3],
    );
    assert.equal(result.currentTrip, null);
});

test('without a work session the next action opens Attendance', () => {
    const result = deriveDriverOverview(overview({ workSession: null }));
    assert.equal(result.nextAction.route, 'driver-attendance');
    assert.equal(result.nextAction.label, 'Clock IN');
    assert.equal(result.workMinutes, 0);
});

test('standby and completed work offer the appropriate destinations', () => {
    assert.equal(deriveDriverOverview(overview()).nextAction.label, 'Buat Trip');
    assert.equal(
        deriveDriverOverview(overview({ workSession: session({ clockOutAt: at('08:00') }) }))
            .nextAction.route,
        'driver-history',
    );
});

test('unfinished Trip determines the next action even when older Trips exist', () => {
    const result = deriveDriverOverview(
        overview({
            trips: [
                trip({ id: 'old', driveInAt: at('06:00'), completedAt: at('07:00') }),
                trip({
                    id: 'pending',
                    startConfirmations: [{ actor: 'Security AST 1', at: null }],
                }),
            ],
        }),
    );
    assert.equal(result.currentTrip?.id, 'pending');
    assert.equal(result.nextAction.label, 'Lihat Trip');
    assert.equal(result.nextAction.description, 'Menunggu Security AST 1.');
});

test('Drive In is offered only after confirmations; active Trip links back to the Trip', () => {
    assert.equal(
        deriveDriverOverview(overview({ trips: [trip()] })).nextAction.label,
        'Lanjut Drive In',
    );
    assert.equal(
        deriveDriverOverview(overview({ trips: [trip({ driveInAt: at('08:00') })] })).nextAction
            .label,
        'Lihat Trip aktif',
    );
});

test('latest activity sorts by actual timestamps, including final confirmation', () => {
    const result = deriveDriverOverview(
        overview({
            asOf: at('09:00'),
            trips: [
                trip({
                    driveInAt: at('08:00'),
                    dropOffAt: at('08:50'),
                    completedAt: at('08:55'),
                    endConfirmation: { actor: 'Security AST 2', at: at('08:55') },
                }),
            ],
        }),
    );
    assert.deepEqual(
        result.events.slice(0, 2).map((event) => event.label),
        ['Trip selesai', 'Penumpang turun'],
    );
});

test('display uses Jakarta time and explicit hour/minute units', () => {
    assert.equal(formatClock('2026-11-12T22:20:00Z'), '05:20');
    assert.equal(formatClock(null), '—');
    assert.equal(formatDuration(0), '0 m');
    assert.equal(formatDuration(270), '4 j 30 m');
});

test('invalid intervals are rejected instead of silently producing negative totals', () => {
    assert.throws(() => elapsedMinutes(at('09:00'), at('08:00')), RangeError);
    assert.throws(() => elapsedMinutes('invalid', at('08:00')), RangeError);
});
