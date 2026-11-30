import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    departureDefaults,
    preferredPassenger,
    departurePassengers,
    plannedDeparture,
    type DepartureOptions,
    type DeparturePassenger,
} from '../../resources/js/lib/departure.ts';

const person = (overrides: Partial<DeparturePassenger> = {}): DeparturePassenger => ({
    id: '1',
    name: 'Andreas',
    nik: 'USR001',
    origin_type: 'AST',
    mess_location_id: null,
    pickup_time: '06:00',
    outbound_minutes: 30,
    is_default: true,
    available: true,
    ...overrides,
});
const options = (): DepartureOptions => ({
    default_vehicle_id: '1',
    passengers: [
        person(),
        person({ id: '2', origin_type: 'MESS', mess_location_id: 'A', is_default: false }),
        person({ id: '3', origin_type: 'MESS', mess_location_id: 'B', is_default: false }),
    ],
    vehicles: [
        { id: '1', plate_number: 'H 1234 AA', brand: 'Toyota', model: 'Innova', available: true },
    ],
    messes: [
        { id: 'A', name: 'MESS A' },
        { id: 'B', name: 'MESS B' },
    ],
});

test('departure defaults come from the driver relation and an available default vehicle', () => {
    assert.deepEqual(departureDefaults(options()), {
        origin: 'AST',
        mess: '',
        passenger: '1',
        vehicle: '1',
    });
    const data = options();
    data.passengers = [person({ origin_type: 'MESS', mess_location_id: 'B' })];
    assert.deepEqual(departureDefaults(data), {
        origin: 'MESS',
        mess: 'B',
        passenger: '1',
        vehicle: '1',
    });
});

test('busy defaults require an explicit new choice instead of silently picking another vehicle or user', () => {
    const data = options();
    data.vehicles[0]!.available = false;
    data.passengers[0]!.available = false;
    assert.deepEqual(departureDefaults(data), {
        origin: 'AST',
        mess: '',
        passenger: '',
        vehicle: '',
    });
});

test('AST and MESS choices are filtered by group and exact MESS, independent of clock-in', () => {
    assert.deepEqual(
        departurePassengers(options(), 'AST', '').map((p) => p.id),
        ['1'],
    );
    assert.deepEqual(
        departurePassengers(options(), 'MESS', 'A').map((p) => p.id),
        ['2'],
    );
    assert.deepEqual(
        departurePassengers(options(), 'MESS', 'B').map((p) => p.id),
        ['3'],
    );
    assert.deepEqual(departurePassengers(options(), 'MESS', ''), []);
});

test('planned departure subtracts the AST travel duration but MESS starts at pickup time', () => {
    assert.equal(plannedDeparture('2026-11-28', person()), '2026-11-27T22:30:00.000Z');
    assert.equal(
        plannedDeparture('2026-11-28', person({ origin_type: 'MESS', outbound_minutes: null })),
        '2026-11-27T23:00:00.000Z',
    );
    assert.equal(
        plannedDeparture('2026-11-28', person({ pickup_time: '00:10', outbound_minutes: 30 })),
        '2026-11-27T16:40:00.000Z',
    );
});

test('missing schedule and missing AST standard remain unknown, while an explicit zero is valid', () => {
    assert.equal(plannedDeparture('2026-11-28', undefined), null);
    assert.equal(plannedDeparture('2026-11-28', person({ pickup_time: null })), null);
    assert.equal(plannedDeparture('2026-11-28', person({ outbound_minutes: null })), null);
    assert.equal(
        plannedDeparture('2026-11-28', person({ outbound_minutes: 0 })),
        '2026-11-27T23:00:00.000Z',
    );
});

test('recent eligible default is selected once and a temporary nondefault never becomes sticky', () => {
    const data = options();
    data.passengers.push(person({ id: '4', origin_type: 'MESS', mess_location_id: 'B' }));
    data.preferred_passenger_id = '4';
    assert.deepEqual(departureDefaults(data), {
        origin: 'MESS',
        mess: 'B',
        passenger: '4',
        vehicle: '1',
    });
    data.preferred_passenger_id = '2';
    assert.equal(departureDefaults(data).passenger, '1');
    assert.equal(preferredPassenger(departurePassengers(data, 'AST', ''), '4')?.id, '1');
    data.preferred_passenger_id = '4';
    data.passengers.find((item) => item.id === '4')!.available = false;
    assert.equal(departureDefaults(data).passenger, '1');
    data.preferred_passenger_id = 'removed';
    assert.equal(departureDefaults(data).passenger, '1');
});
