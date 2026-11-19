import type { WorkSession } from '../types/prototype';

export function driverSessions(sessions: WorkSession[], driverId: string): WorkSession[] {
    return sessions
        .filter((session) => session.driverId === driverId)
        .sort(
            (a, b) =>
                b.serviceDate.localeCompare(a.serviceDate) ||
                b.selectedAt.localeCompare(a.selectedAt),
        );
}

export function currentDriverSession(
    sessions: WorkSession[],
    driverId: string,
    today: string,
): WorkSession | undefined {
    const own = driverSessions(sessions, driverId);
    return (
        own.find((session) => !session.calculated.endAt) ??
        own.find((session) => session.serviceDate === today)
    );
}

export function driverSessionStatus(session: WorkSession): string {
    if (!session.calculated.startAt && session.calculated.endAt)
        return 'Konfirmasi berangkat belum lengkap';
    if (session.calculated.endAt) return 'Selesai';
    if (!session.calculated.startAt) return 'Menunggu User naik';
    if (!session.returnSelections.length) return 'Pilih layanan pulang';
    return 'Menunggu User turun';
}

export function filterDriverHistory(
    sessions: WorkSession[],
    month: string,
    status: string,
): WorkSession[] {
    return sessions.filter(
        (session) =>
            (month === 'all' || session.serviceDate.startsWith(`${month}-`)) &&
            (status === 'all' ||
                (status === 'complete'
                    ? session.calculated.durationMinutes !== null
                    : session.calculated.durationMinutes === null)),
    );
}

export function canChooseReturn(session: WorkSession): boolean {
    return session.confirmations.some((event) => event.type === 'BOARDED');
}
