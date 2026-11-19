import test from 'node:test';
import assert from 'node:assert/strict';
import { applyFlowCommand, replayFlowLog, isFlowCommand } from '../../resources/js/lib/flow-log.ts';
import { deriveDriverOverview } from '../../resources/js/lib/driver-overview.ts';
import type { DriverOverview, TripSnapshot } from '../../resources/js/types/driver';
import type { FleetAction } from '../../resources/js/types/fleet';
import type { FlowCommand } from '../../resources/js/types/flow';

const at = (time: string) => `2026-11-15T${time}:00+07:00`;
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
        scenarioId: 'working',
        asOf: at('08:00'),
        vehicleLocation: 'AST 1',
        workSession: {
            id: 'session1',
            driverId: 'd1',
            clockInAt: at('06:00'),
            effectiveStartAt: at('06:00'),
            clockOutAt: null,
            effectiveEndAt: null,
            review: 'pending',
        },
        trips: [],
        fleet: [
            vehicle,
            { ...vehicle, id: 'v2', code: 'AST-02' },
            { ...vehicle, id: 'v3', code: 'AST-03' },
        ].map((item, index) => ({
            ...item,
            defaultDriverId: index === 0 ? 'd1' : `other-${index}`,
            defaultDriverName: index === 0 ? 'Budi' : 'Andi',
            status: index === 0 ? 'held' : index === 1 ? 'available' : 'unavailable',
            usedById: index === 0 ? 'd1' : null,
            usedByName: index === 0 ? 'Budi' : null,
            activity: index === 2 ? 'Servis' : '',
            standbyLocation: 'AST 1',
            updatedAt: at('08:00'),
        })),
    };
}
function act(
    state: DriverOverview,
    type: FleetAction,
    time: string,
    value = '',
    vehicleId = state.vehicle.id,
    standbyLocation?: string,
): DriverOverview {
    return applyFlowCommand(state, {
        type,
        at: at(time),
        value,
        vehicleId,
        ...(standbyLocation === undefined ? {} : { standbyLocation }),
    });
}

test('a held vehicle must be released explicitly before borrowing an available replacement', () => {
    const initial = base();
    assert.throws(() => act(initial, 'vehicle-use', '08:05', '', 'v2'), /Siap Digunakan/);
    const released = act(initial, 'vehicle-ready', '08:05');
    const borrowed = act(released, 'vehicle-use', '08:10', '', 'v2');
    assert.equal(borrowed.vehicle.id, 'v2');
    assert.equal(borrowed.driver.defaultVehicleId, 'v1');
    assert.equal(borrowed.fleet?.[1]?.defaultDriverName, 'Andi');
    assert.equal(borrowed.fleet?.[1]?.usedByName, 'Budi');
    assert.equal(initial.fleet?.[0]?.usedByName, 'Budi');
});

test('a fault report releases the driver while keeping the faulty vehicle unavailable', () => {
    let state = act(base(), 'vehicle-activity', '08:05', 'Pemeriksaan kendaraan');
    state = act(state, 'vehicle-unavailable', '08:15', 'Rem bermasalah', 'v1', 'Bengkel AST');
    assert.equal(state.fleet?.[0]?.status, 'unavailable');
    assert.equal(state.fleet?.[0]?.usedById, null);
    assert.equal(state.fleet?.[0]?.activity, 'Rem bermasalah');
    assert.equal(state.fleet?.[0]?.standbyLocation, 'Bengkel AST');
    assert.equal(
        state.fleetEvents?.find((event) => event.label === 'Kegiatan selesai')?.durationMinutes,
        10,
    );
    assert.throws(() => act(state, 'vehicle-ready', '08:20'), /Gunakan/);
    assert.throws(() => act(state, 'vehicle-use', '08:20', '', 'v1'), /belum tersedia/);
    const borrowed = act(state, 'vehicle-use', '08:20', '', 'v2');
    assert.equal(borrowed.vehicle.id, 'v2');
    assert.equal(borrowed.driver.defaultVehicleId, 'v1');
    assert.equal(borrowed.fleet?.[0]?.status, 'unavailable');
});

test('ready finishes a supporting activity and updates standby in one recorded command', () => {
    const washing = act(base(), 'vehicle-activity', '08:05', 'Cuci mobil');
    const ready = act(washing, 'vehicle-ready', '08:35', '', 'v1', 'Hotel Solo');
    assert.equal(ready.fleet?.[0]?.status, 'available');
    assert.equal(ready.fleet?.[0]?.usedById, null);
    assert.equal(ready.fleet?.[0]?.activityStartedAt, null);
    assert.equal(ready.vehicleLocation, 'Hotel Solo');
    assert.equal(
        ready.fleetEvents?.find((event) => event.label === 'Kegiatan selesai')?.durationMinutes,
        30,
    );
    const changed = ready.fleetEvents?.find((event) => event.label === 'Standby diperbarui');
    assert.equal(changed?.previousValue, 'AST 1');
    assert.equal(changed?.value, 'Hotel Solo');
    assert.equal(ready.fleetEvents?.at(-1)?.label, 'Siap Digunakan');
    assert.equal(ready.workSession?.clockOutAt, null);
    assert.equal(washing.fleet?.[0]?.activity, 'Cuci mobil');
});

test('invalid standby cannot partly end an activity or release the vehicle', () => {
    const washing = act(base(), 'vehicle-activity', '08:05', 'Cuci mobil');
    assert.throws(() => act(washing, 'vehicle-ready', '08:30', '', 'v1', '   '), /standby/);
    assert.equal(washing.fleet?.[0]?.status, 'held');
    assert.equal(washing.fleet?.[0]?.activity, 'Cuci mobil');
    assert.equal(washing.fleetEvents?.length, 1);
});

test('finishing a supporting activity keeps the car held and its work session open', () => {
    const filling = act(base(), 'vehicle-activity', '08:05', 'Isi BBM');
    const finished = act(filling, 'vehicle-activity-end', '08:15');
    assert.equal(finished.fleet?.[0]?.status, 'held');
    assert.equal(finished.fleet?.[0]?.usedById, 'd1');
    assert.equal(finished.fleet?.[0]?.activity, '');
    assert.equal(finished.fleetEvents?.at(-1)?.durationMinutes, 10);
    assert.equal(finished.fleetEvents?.at(-1)?.workSessionId, 'session1');
    assert.equal(finished.workSession?.clockOutAt, null);
    assert.equal(finished.trips.length, 0);
    assert.throws(() => act(finished, 'vehicle-activity-end', '08:20'), /Tidak ada kegiatan/);
});

test('starting another activity cannot overwrite one that is still running', () => {
    const washing = act(base(), 'vehicle-activity', '08:05', 'Cuci mobil');
    assert.throws(
        () => act(washing, 'vehicle-activity', '08:10', 'Isi BBM'),
        /Selesaikan kegiatan/,
    );
    assert.equal(washing.fleet?.[0]?.activity, 'Cuci mobil');
    assert.equal(washing.fleet?.[0]?.activityStartedAt, at('08:05'));
});

test('other drivers and unavailable cars cannot be claimed or edited', () => {
    const state = act(base(), 'vehicle-ready', '08:00');
    Object.assign(state.fleet![1]!, { status: 'held', usedById: 'd2', usedByName: 'Andi' });
    assert.throws(() => act(state, 'vehicle-use', '08:05', '', 'v2'), /belum tersedia/);
    assert.throws(() => act(state, 'vehicle-use', '08:05', '', 'v3'), /belum tersedia/);
    assert.throws(() => act(state, 'vehicle-standby', '08:05', 'Hotel', 'v2'), /Gunakan/);
    assert.throws(() => act(state, 'vehicle-unavailable', '08:05', 'Servis', 'v2'), /Gunakan/);
    state.fleet![1]!.status = 'available';
    assert.throws(() => act(state, 'vehicle-use', '08:05', '', 'v2'), /belum tersedia/);
});

test('all vehicle changes are blocked while a Trip is waiting or underway', () => {
    const state = base();
    state.trips = [{ id: 'TRP-001', completedAt: null } as TripSnapshot];
    for (const type of [
        'vehicle-use',
        'vehicle-ready',
        'vehicle-unavailable',
        'vehicle-standby',
        'vehicle-activity',
        'vehicle-activity-end',
    ] as const)
        assert.throws(() => act(state, type, '08:05', 'AST 2'), /Selesaikan Trip/);
    assert.equal(state.fleet?.[0]?.status, 'held');
});

test('a new Trip cannot silently clear a supporting activity', () => {
    const washing = act(base(), 'vehicle-activity', '08:05', 'Cuci mobil');
    const command: FlowCommand = {
        type: 'trip-create',
        id: 'TRP-001',
        at: at('08:10'),
        source: 'driver',
        location: null,
        input: {
            protocol: 'simple-v2',
            kind: 'inter-office',
            origin: 'AST 1',
            destination: 'AST 2',
            finalLocation: 'AST 2',
            passenger: 'Tim AST',
            vehicleId: 'v1',
            notes: '',
        },
    };
    assert.throws(() => applyFlowCommand(washing, command), /Selesaikan kegiatan/);
    const finished = act(washing, 'vehicle-activity-end', '08:10');
    const created = applyFlowCommand(finished, command);
    assert.equal(created.trips.length, 1);
    assert.equal(created.fleet?.[0]?.status, 'held');
});

test('activity durations cross midnight and reject a clock moving backwards', () => {
    const washing = act(base(), 'vehicle-activity', '23:00', 'Cuci mobil');
    const finished = applyFlowCommand(washing, {
        type: 'vehicle-activity-end',
        at: '2026-11-16T01:10:00+07:00',
        vehicleId: 'v1',
        value: '',
    });
    assert.equal(finished.fleetEvents?.at(-1)?.durationMinutes, 130);
    assert.throws(() => act(finished, 'vehicle-ready', '23:30'), /Waktu kendaraan/);
});

test('fault reports, replacement, activities and atomic readiness restore together', () => {
    const initial = base();
    const events: FlowCommand[] = [
        { type: 'vehicle-activity', at: at('08:05'), vehicleId: 'v1', value: 'Pemeriksaan' },
        {
            type: 'vehicle-unavailable',
            at: at('08:15'),
            vehicleId: 'v1',
            value: 'Servis',
            standbyLocation: 'Bengkel',
        },
        { type: 'vehicle-use', at: at('08:20'), vehicleId: 'v2', value: '' },
        { type: 'vehicle-activity', at: at('08:25'), vehicleId: 'v2', value: 'Cuci mobil' },
        { type: 'vehicle-activity-end', at: at('08:35'), vehicleId: 'v2', value: '' },
        {
            type: 'vehicle-ready',
            at: at('08:45'),
            vehicleId: 'v2',
            value: '',
            standbyLocation: 'AST 2',
        },
    ];
    const saved = {
        version: 1,
        driverId: 'd1',
        scenarioId: 'working',
        initialAsOf: initial.asOf,
        asOf: at('08:45'),
        locationId: 'inside',
        events,
    };
    const restored = replayFlowLog(initial, JSON.parse(JSON.stringify(saved)));
    assert.ok(restored);
    assert.equal(restored.overview.fleet?.[0]?.status, 'unavailable');
    assert.equal(restored.overview.fleet?.[1]?.status, 'available');
    assert.equal(restored.overview.vehicleLocation, 'AST 2');
    assert.equal(restored.overview.driver.defaultVehicleId, 'v1');
    assert.equal(isFlowCommand({ ...events[5], standbyLocation: 123 }), false);
});

test('the Home action directs vehicle problems and ongoing activities to vehicle management', () => {
    const faulty = act(base(), 'vehicle-unavailable', '08:05', 'Servis');
    assert.equal(deriveDriverOverview(faulty).nextAction.label, 'Pilih kendaraan');
    assert.equal(deriveDriverOverview(faulty).nextAction.route, 'driver-account');
    const washing = act(base(), 'vehicle-activity', '08:05', 'Cuci mobil');
    assert.equal(deriveDriverOverview(washing).nextAction.label, 'Kelola kegiatan');
    const beforeWork = { ...washing, workSession: null };
    assert.equal(deriveDriverOverview(beforeWork).nextAction.label, 'Clock IN');
});
