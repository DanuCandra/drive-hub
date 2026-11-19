import type { DriverOverview, WorkSessionSnapshot } from '../types/driver';
import type { WorkEvidence, WorkEvidenceCommand } from '../types/work-evidence';
import { isTimestamp } from './attendance.ts';

export const isAstLocation = (place: string): boolean => place === 'AST 1' || place === 'AST 2';
export function expectedEndRole(overview: DriverOverview): 'Security' | 'Passenger' {
    return isAstLocation(overview.workSession?.workEndLocation ?? overview.vehicleLocation)
        ? 'Security'
        : 'Passenger';
}
export function workComparison(overview: DriverOverview, session: WorkSessionSnapshot) {
    const evidence = session.workEvidence ?? [];
    const trips = overview.trips.filter((trip) => trip.workflow?.workSessionId === session.id);
    const lastTripAt = Math.max(
        0,
        ...trips.map((trip) => Date.parse(trip.completedAt ?? overview.asOf)),
    );
    const lastTrip = trips.at(-1);
    const finalPlace =
        session.workEndLocation ??
        (session.id === overview.workSession?.id
            ? overview.vehicleLocation
            : (lastTrip?.workflow?.finalLocation ?? overview.driver.location.name));
    const endRole = isAstLocation(finalPlace) ? 'Security' : 'Passenger';
    const end = evidence
        .filter(
            (item) =>
                item.kind !== 'departure' &&
                item.role === endRole &&
                (!lastTrip || item.tripId === lastTrip.id) &&
                Date.parse(item.at) >= lastTripAt,
        )
        .at(-1);
    const startsAtAst =
        !session.businessTripId && isAstLocation(trips[0]?.origin ?? overview.driver.location.name);
    const departure = evidence.find((item) => item.kind === 'departure');
    const startAt = startsAtAst ? (departure?.at ?? null) : session.clockInAt;
    const endAt = end?.at ?? null;
    const referenceMinutes =
        startAt && endAt && Date.parse(endAt) >= Date.parse(startAt)
            ? Math.floor((Date.parse(endAt) - Date.parse(startAt)) / 60_000)
            : null;
    const differenceMinutes =
        session.clockOutAt && endAt
            ? Math.floor((Date.parse(session.clockOutAt) - Date.parse(endAt)) / 60_000)
            : null;
    return {
        endRole,
        startAt,
        endAt,
        end,
        startActor: startsAtAst ? 'Security' : 'Driver',
        referenceMinutes,
        differenceMinutes,
    };
}
export function applyWorkEvidence(
    overview: DriverOverview,
    command: WorkEvidenceCommand,
): DriverOverview {
    const session = overview.workSession;
    if (!session || session.id !== command.sessionId)
        throw new Error('Sesi kerja tidak ditemukan.');
    if (!isTimestamp(command.at) || Date.parse(command.at) < Date.parse(overview.asOf))
        throw new Error('Waktu konfirmasi tidak valid.');
    if (overview.trips.some((trip) => !trip.completedAt))
        throw new Error('Selesaikan Trip sebelum konfirmasi akhir sesi.');
    const comparison = workComparison(overview, session);
    if (comparison.end) throw new Error('Konfirmasi akhir sesi sudah tercatat.');
    if (command.type === 'work-request-end') {
        if (session.endRequestedAt)
            throw new Error(
                'Permintaan sudah dicatat. Lihat kontrol Demo untuk konfirmasi pihak lain.',
            );
        return {
            ...overview,
            asOf: command.at,
            workSession: { ...session, endRequestedAt: command.at },
        };
    }
    if (!session.endRequestedAt) throw new Error('Minta konfirmasi akhir sesi terlebih dahulu.');
    if (command.role !== expectedEndRole(overview))
        throw new Error('Pihak konfirmasi tidak sesuai lokasi akhir.');
    if (!command.actor.trim() || command.actor.length > 100)
        throw new Error('Isi nama pemberi konfirmasi.');
    const evidence: WorkEvidence = {
        at: command.at,
        role: command.role,
        actor: command.actor.trim(),
        kind: 'session-end',
        location: command.location ? { ...command.location } : null,
        tripId: overview.trips.filter((trip) => trip.workflow?.workSessionId === session.id).at(-1)
            ?.id,
    };
    return {
        ...overview,
        asOf: command.at,
        workSession: { ...session, workEvidence: [...(session.workEvidence ?? []), evidence] },
    };
}
