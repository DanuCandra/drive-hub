import type { DriverOverview } from '../types/driver';
import type { BusinessTripAssignment } from '../types/trip';
import type { BusinessTripCommand } from '../types/trip';

export function jakartaDay(timestamp: string): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date(timestamp));
    return ['year', 'month', 'day']
        .map((type) => parts.find((part) => part.type === type)!.value)
        .join('-');
}

export function isBusinessTripActive(
    assignment: BusinessTripAssignment | null | undefined,
    driverId: string,
    at: string,
): boolean {
    if (!assignment || assignment.driverId !== driverId || assignment.status !== 'active')
        return false;
    const day = jakartaDay(at);
    return assignment.startsOn <= day && day <= assignment.endsOn;
}

export function workSessions(overview: DriverOverview) {
    return [
        ...(overview.previousWorkSessions ?? []),
        ...(overview.workSession ? [overview.workSession] : []),
    ];
}

export function applyBusinessTripCommand(
    overview: DriverOverview,
    command: BusinessTripCommand,
): DriverOverview {
    if (
        !Number.isFinite(Date.parse(command.at)) ||
        Date.parse(command.at) < Date.parse(overview.asOf)
    )
        throw new Error('Waktu Business Trip tidak valid.');
    if (!/^BT-\d{3,6}$/.test(command.id)) throw new Error('ID Business Trip tidak valid.');
    if (overview.trips.some((trip) => !trip.completedAt))
        throw new Error('Selesaikan Trip yang sedang berjalan terlebih dahulu.');
    if (command.type === 'business-complete') {
        if (overview.businessTrip?.id !== command.id || overview.businessTrip.status !== 'active')
            throw new Error('Business Trip aktif tidak ditemukan.');
        if (overview.workSession && !overview.workSession.clockOutAt)
            throw new Error('Clock OUT sesi kerja sebelum menyelesaikan Business Trip.');
        return {
            ...overview,
            asOf: command.at,
            businessTrip: {
                ...overview.businessTrip,
                status: 'completed',
                completedAt: command.at,
            },
        };
    }
    if (overview.businessTrip?.status === 'active')
        throw new Error('Masih ada Business Trip yang belum selesai.');
    if (
        [overview.businessTrip, ...(overview.previousBusinessTrips ?? [])].some(
            (item) => item?.id === command.id,
        )
    )
        throw new Error('Business Trip sudah tercatat.');
    const input = command.input;
    for (const key of ['title', 'origin', 'destination'] as const)
        if (!input[key].trim() || input[key].trim().length > 160)
            throw new Error('Isi nama, asal dan tujuan Business Trip (maksimal 160 karakter).');
    const validDay = (value: string) =>
        /^\d{4}-\d{2}-\d{2}$/.test(value) &&
        Number.isFinite(Date.parse(`${value}T12:00:00+07:00`)) &&
        jakartaDay(`${value}T12:00:00+07:00`) === value;
    if (!validDay(input.startsOn) || !validDay(input.endsOn) || input.endsOn < input.startsOn)
        throw new Error('Periksa tanggal mulai dan selesai Business Trip.');
    if (input.vehicleId !== overview.vehicle.id)
        throw new Error('Pilih kendaraan yang ditugaskan kepada Anda.');
    if (input.notes.length > 500) throw new Error('Keterangan maksimal 500 karakter.');
    const businessTrip: BusinessTripAssignment = {
        id: command.id,
        driverId: overview.driver.id,
        vehicleId: input.vehicleId,
        title: input.title.trim(),
        origin: input.origin.trim(),
        destination: input.destination.trim(),
        startsOn: input.startsOn,
        endsOn: input.endsOn,
        notes: input.notes.trim(),
        status: 'active',
        createdAt: command.at,
        createdBy: overview.driver.name,
    };
    const active = isBusinessTripActive(businessTrip, overview.driver.id, command.at);
    return {
        ...overview,
        asOf: command.at,
        businessTrip,
        previousBusinessTrips: [
            ...(overview.previousBusinessTrips ?? []),
            ...(overview.businessTrip ? [overview.businessTrip] : []),
        ],
        workSession:
            active && overview.workSession && !overview.workSession.clockOutAt
                ? { ...overview.workSession, businessTripId: businessTrip.id }
                : overview.workSession,
    };
}
