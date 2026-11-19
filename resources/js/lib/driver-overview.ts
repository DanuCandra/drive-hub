import type { DriverOverview, TripSnapshot, WorkSessionSnapshot } from '@/types/driver';
import { isBusinessTripActive } from './business-trip.ts';

export function elapsedMinutes(start: string | null, end: string | null): number {
    if (!start || !end) return 0;
    const difference = Date.parse(end) - Date.parse(start);
    if (!Number.isFinite(difference) || difference < 0)
        throw new RangeError('Invalid demo time interval.');
    return Math.floor(difference / 60_000);
}

export function workDuration(session: WorkSessionSnapshot | null, asOf: string): number | null {
    if (!session) return 0;
    if (session.effectiveStartAt === null) return null;
    const end = session.effectiveEndAt ?? session.clockOutAt ?? asOf;
    if (
        Date.parse(end) < Date.parse(session.effectiveStartAt) &&
        Date.parse(end) >= Date.parse(session.clockInAt)
    )
        return 0;
    return elapsedMinutes(session.effectiveStartAt, end);
}

export function tripDuration(trip: TripSnapshot, asOf: string): number {
    return elapsedMinutes(trip.driveInAt, trip.completedAt ?? asOf);
}

export function formatDuration(minutes: number | null): string {
    if (minutes === null) return '—';
    const hours = Math.floor(minutes / 60);
    return hours ? `${hours} j ${String(minutes % 60).padStart(2, '0')} m` : `${minutes} m`;
}

export function formatClock(timestamp: string | null): string {
    return timestamp
        ? new Intl.DateTimeFormat('id-ID', {
              timeZone: 'Asia/Jakarta',
              hour: '2-digit',
              minute: '2-digit',
              hourCycle: 'h23',
          })
              .format(new Date(timestamp))
              .replace('.', ':')
        : '—';
}

export function formatDemoDate(timestamp: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(new Date(timestamp));
}

export function tripState(trip: TripSnapshot): 'waiting' | 'ready' | 'active' | 'completed' {
    if (trip.completedAt) return 'completed';
    if (trip.driveInAt) return 'active';
    if (trip.workflow?.protocol === 'simple-v2' && !trip.startConfirmations.length) return 'ready';
    return trip.startConfirmations.length > 0 &&
        trip.startConfirmations.every((event) => event.at !== null)
        ? 'ready'
        : 'waiting';
}

export function deriveDriverOverview(overview: DriverOverview) {
    const currentTrip = overview.trips.find((trip) => !trip.completedAt) ?? null;
    const session = overview.workSession;
    const scopedTrips = overview.businessTrip
        ? overview.trips.filter((trip) => !!session && trip.workflow?.workSessionId === session.id)
        : overview.trips;
    const workMinutes = workDuration(session, overview.asOf);
    const tripMinutes = scopedTrips.reduce(
        (total, trip) => total + tripDuration(trip, overview.asOf),
        0,
    );
    const completedTrips = scopedTrips.filter((trip) => trip.completedAt).length;
    const nextAction = (() => {
        if (
            !session ||
            (session.clockOutAt &&
                isBusinessTripActive(overview.businessTrip, overview.driver.id, overview.asOf))
        )
            return {
                state: 'before-work',
                title: session?.clockOutAt ? 'Mulai sesi kerja berikutnya' : 'Mulai hari kerja',
                status: 'Belum Clock IN',
                description: 'Catat mulai kerja sebelum menjalankan Trip.',
                label: 'Clock IN',
                route: 'driver-attendance',
            };
        if (currentTrip) {
            const state = tripState(currentTrip);
            if (state === 'waiting')
                return {
                    state: 'waiting',
                    title: 'Menunggu persetujuan',
                    status: 'Sesi aktif',
                    description: `Menunggu ${currentTrip.startConfirmations.find((event) => !event.at)?.actor ?? 'konfirmasi'}.`,
                    label: 'Lihat Trip',
                    route: 'driver-trips',
                };
            if (state === 'ready')
                return {
                    state: 'ready',
                    title: 'Siap berangkat',
                    status: 'Sesi aktif',
                    description: 'Konfirmasi lengkap. Langkah berikutnya Drive In.',
                    label: 'Lanjut Drive In',
                    route: 'driver-trips',
                };
            return {
                state: 'active',
                title: 'Trip masih berlangsung',
                status: 'Sesi aktif',
                description: currentTrip.dropOffAt
                    ? `Menunggu ${currentTrip.endConfirmation.actor}.`
                    : 'Selesaikan perjalanan sesuai penugasan.',
                label: 'Lihat Trip aktif',
                route: 'driver-trips',
            };
        }
        if (session.clockOutAt)
            return {
                state: 'complete',
                title: 'Kerja hari ini selesai',
                status: 'Sudah Clock OUT',
                description: 'Ringkasan tersedia untuk diperiksa kembali.',
                label: 'Lihat riwayat',
                route: 'driver-history',
            };
        const selectedVehicle = overview.fleet?.find(
            (vehicle) => vehicle.id === overview.vehicle.id,
        );
        if (
            selectedVehicle &&
            (selectedVehicle.status === 'unavailable' ||
                (selectedVehicle.usedById && selectedVehicle.usedById !== overview.driver.id))
        )
            return {
                state: 'vehicle-needed',
                title: 'Pilih kendaraan pengganti',
                status: 'Sesi aktif',
                description:
                    selectedVehicle.status === 'unavailable'
                        ? 'Kendaraan pilihan tidak dapat dipakai.'
                        : `Kendaraan pilihan sedang digunakan ${selectedVehicle.usedByName}.`,
                label: 'Pilih kendaraan',
                route: 'driver-account',
            };
        if (
            selectedVehicle?.status === 'held' &&
            selectedVehicle.usedById === overview.driver.id &&
            selectedVehicle.activity
        )
            return {
                state: 'vehicle-task',
                title: 'Kegiatan kendaraan berlangsung',
                status: 'Sesi aktif',
                description: selectedVehicle.activity,
                label: 'Kelola kegiatan',
                route: 'driver-account',
            };
        return {
            state: 'working',
            title: 'Siap menerima tugas',
            status: 'Sesi aktif',
            description: 'Belum ada Trip yang perlu dilanjutkan.',
            label: 'Buat Trip',
            route: 'driver-trips',
        };
    })();

    const events: { id: string; label: string; at: string; detail: string }[] = [];
    if (session) {
        events.push({
            id: 'clock-in',
            label: 'Clock IN',
            at: session.clockInAt,
            detail: overview.driver.location.name,
        });
        if (session.clockOutAt)
            events.push({
                id: 'clock-out',
                label: 'Clock OUT',
                at: session.clockOutAt,
                detail: 'Sesi kerja selesai',
            });
    }
    for (const trip of scopedTrips) {
        for (const [index, event] of trip.startConfirmations.entries()) {
            if (event.at)
                events.push({
                    id: `${trip.id}-start-${index}`,
                    label: event.actor,
                    at: event.at,
                    detail: trip.id,
                });
        }
        if (trip.driveInAt)
            events.push({
                id: `${trip.id}-drive`,
                label: 'Drive In',
                at: trip.driveInAt,
                detail: `${trip.origin} → ${trip.destination}`,
            });
        if (trip.dropOffAt)
            events.push({
                id: `${trip.id}-drop`,
                label: 'Penumpang turun',
                at: trip.dropOffAt,
                detail: trip.destination,
            });
        if (trip.completedAt)
            events.push({
                id: `${trip.id}-end`,
                label: 'Trip selesai',
                at: trip.completedAt,
                detail: trip.endConfirmation.actor,
            });
    }
    events.sort((a, b) => Date.parse(b.at) - Date.parse(a.at));

    return {
        currentTrip,
        nextAction,
        workMinutes,
        tripMinutes,
        completedTrips,
        tripCount: scopedTrips.length,
        events,
    };
}
