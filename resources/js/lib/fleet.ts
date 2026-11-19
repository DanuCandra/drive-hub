import type { DriverOverview } from '../types/driver';
import type { FleetCommand, FleetVehicle, FleetEvent } from '../types/fleet';
import { isTimestamp } from './attendance.ts';

export function currentFleetVehicle(overview: DriverOverview): FleetVehicle | undefined {
    return overview.fleet?.find((item) => item.id === overview.vehicle.id);
}
export function applyFleetCommand(overview: DriverOverview, command: FleetCommand): DriverOverview {
    if (!isTimestamp(command.at) || Date.parse(command.at) < Date.parse(overview.asOf))
        throw new Error('Waktu kendaraan tidak valid.');
    if (overview.trips.some((trip) => !trip.completedAt))
        throw new Error('Selesaikan Trip sebelum mengubah pemakaian atau standby kendaraan.');
    const fleet = structuredClone(overview.fleet ?? []);
    const target = fleet.find((item) => item.id === command.vehicleId);
    if (!target) throw new Error('Kendaraan tidak ditemukan.');
    if (command.value.length > 160) throw new Error('Keterangan maksimal 160 karakter.');
    if (
        command.standbyLocation !== undefined &&
        (!command.standbyLocation.trim() || command.standbyLocation.length > 160)
    )
        throw new Error('Isi lokasi standby maksimal 160 karakter.');
    let label = '';
    let detail = command.value.trim();
    let vehicle = overview.vehicle;
    let vehicleLocation = overview.vehicleLocation;
    let locationNote = overview.vehicleLocationNote;
    const event = (
        eventLabel: string,
        eventDetail: string,
        extra: Partial<FleetEvent> = {},
    ): FleetEvent => ({
        at: command.at,
        vehicleId: target.id,
        actor: overview.driver.name,
        ...(overview.workSession && !overview.workSession.clockOutAt
            ? { workSessionId: overview.workSession.id }
            : {}),
        label: eventLabel,
        detail: eventDetail,
        ...extra,
    });
    const addedEvents: FleetEvent[] = [];
    const finishActivity = (): FleetEvent | null => {
        if (!target.activity) return null;
        const completed = event(
            'Kegiatan selesai',
            target.activity,
            target.activityStartedAt
                ? {
                      durationMinutes: Math.max(
                          0,
                          Math.floor(
                              (Date.parse(command.at) - Date.parse(target.activityStartedAt)) /
                                  60_000,
                          ),
                      ),
                  }
                : {},
        );
        target.activity = '';
        target.activityStartedAt = null;
        return completed;
    };
    let extra: Partial<FleetEvent> = {};
    if (command.type === 'vehicle-use') {
        if (target.status !== 'available' || target.usedById !== null)
            throw new Error('Kendaraan belum tersedia.');
        const held = fleet.find(
            (item) => item.status === 'held' && item.usedById === overview.driver.id,
        );
        if (held)
            throw new Error(
                'Nyatakan kendaraan yang sedang dipakai Siap Digunakan terlebih dahulu.',
            );
        target.status = 'held';
        target.usedById = overview.driver.id;
        target.usedByName = overview.driver.name;
        target.activity = '';
        target.activityStartedAt = null;
        vehicle = { id: target.id, code: target.code, plate: target.plate, model: target.model };
        vehicleLocation = target.standbyLocation;
        locationNote = 'Lokasi terakhir kendaraan terpilih.';
        label = 'Mulai menggunakan';
        detail = target.code;
    } else {
        if (
            target.id !== overview.vehicle.id ||
            target.usedById !== overview.driver.id ||
            target.status !== 'held'
        )
            throw new Error('Gunakan kendaraan ini terlebih dahulu.');
        if (command.type === 'vehicle-standby') {
            if (!detail) throw new Error('Isi lokasi standby.');
            if (detail === target.standbyLocation) throw new Error('Lokasi standby belum berubah.');
            extra = { previousValue: target.standbyLocation, value: detail };
            detail = `${target.standbyLocation} → ${detail}`;
            target.standbyLocation = command.value.trim();
            vehicleLocation = target.standbyLocation;
            locationNote = 'Lokasi standby dilaporkan sopir.';
            label = 'Standby diperbarui';
        } else if (command.type === 'vehicle-activity') {
            if (!detail) throw new Error('Pilih kegiatan kendaraan.');
            if (target.activity)
                throw new Error('Selesaikan kegiatan yang sedang berjalan terlebih dahulu.');
            target.activity = detail;
            target.activityStartedAt = command.at;
            label = 'Kegiatan pendukung';
        } else if (command.type === 'vehicle-activity-end') {
            const completed = finishActivity();
            if (!completed) throw new Error('Tidak ada kegiatan kendaraan yang sedang berjalan.');
            label = completed.label;
            detail = completed.detail;
            extra =
                completed.durationMinutes === undefined
                    ? {}
                    : { durationMinutes: completed.durationMinutes };
        } else if (command.type === 'vehicle-ready' || command.type === 'vehicle-unavailable') {
            if (command.type === 'vehicle-unavailable' && !detail)
                throw new Error('Isi alasan kendaraan tidak dapat dipakai.');
            const completed = finishActivity();
            if (completed) addedEvents.push(completed);
            if (
                command.standbyLocation !== undefined &&
                command.standbyLocation.trim() !== target.standbyLocation
            ) {
                addedEvents.push(
                    event(
                        'Standby diperbarui',
                        `${target.standbyLocation} → ${command.standbyLocation.trim()}`,
                        {
                            previousValue: target.standbyLocation,
                            value: command.standbyLocation.trim(),
                        },
                    ),
                );
                target.standbyLocation = command.standbyLocation.trim();
                vehicleLocation = target.standbyLocation;
                locationNote = 'Lokasi standby dilaporkan sopir.';
            }
            target.status = command.type === 'vehicle-ready' ? 'available' : 'unavailable';
            target.usedById = null;
            target.usedByName = null;
            target.activity = command.type === 'vehicle-ready' ? '' : detail;
            label = command.type === 'vehicle-ready' ? 'Siap Digunakan' : 'Tidak dapat dipakai';
            if (command.type === 'vehicle-ready') detail = target.standbyLocation;
        } else throw new Error('Tindakan kendaraan tidak tersedia.');
    }
    target.updatedAt = command.at;
    return {
        ...overview,
        asOf: command.at,
        vehicle,
        vehicleLocation,
        vehicleLocationNote: locationNote,
        fleet,
        fleetEvents: [...(overview.fleetEvents ?? []), ...addedEvents, event(label, detail, extra)],
    };
}

export function syncTripFleet(before: DriverOverview, after: DriverOverview): DriverOverview {
    if (!before.fleet) return after;
    const fleet = structuredClone(before.fleet);
    const vehicle = fleet.find((item) => item.id === after.vehicle.id);
    if (!vehicle) throw new Error('Pilih kendaraan yang tersedia.');
    const newTrip = after.trips.length > before.trips.length;
    if (newTrip) {
        if (
            fleet.some(
                (item) =>
                    item.id !== vehicle.id &&
                    item.status === 'held' &&
                    item.usedById === after.driver.id,
            )
        )
            throw new Error('Selesaikan pemakaian kendaraan sebelumnya terlebih dahulu.');
        if (
            vehicle.status === 'unavailable' ||
            (vehicle.usedById && vehicle.usedById !== after.driver.id)
        )
            throw new Error('Kendaraan sedang dipakai sopir lain atau belum tersedia.');
        if (vehicle.activity)
            throw new Error('Selesaikan kegiatan kendaraan sebelum membuat Trip.');
        vehicle.status = 'held';
        vehicle.usedById = after.driver.id;
        vehicle.usedByName = after.driver.name;
        vehicle.activity = '';
    }
    const justEnded = after.trips.some(
        (trip) =>
            trip.completedAt && !before.trips.find((item) => item.id === trip.id)?.completedAt,
    );
    if (justEnded) {
        vehicle.standbyLocation = after.vehicleLocation;
        vehicle.updatedAt = after.asOf;
        vehicle.activity = '';
    }
    return { ...after, fleet };
}
