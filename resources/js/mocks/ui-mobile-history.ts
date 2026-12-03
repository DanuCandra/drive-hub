import { formatUiMobileAttendanceTime, uiMobileTimeOnDay } from './ui-mobile-attendance';
import { uiMobileProfiles, uiMobileVehicle } from './ui-mobile';
import { uiMobileBusinessDay } from '@/composables/useUiMobileHistory';
export { uiMobileBusinessDay } from '@/composables/useUiMobileHistory';

export type UiMobileDriverHistoryEntry = {
    day: string;
    clockIn: { time: string; location: string };
    clockOut: { time: string; location: string };
    durationMinutes: number;
    departureUser?: string;
    returnUser?: string;
    notes?: readonly { at: number; body: string }[];
    earlyPending?: boolean;
    correction?: { field: 'Masuk' | 'Pulang'; previousTime: string };
};

export type UiMobileUserHistoryTrip = {
    day: string;
    phase: 'departure' | 'return';
    userId: string;
    vehicleId: string;
    startedAt: number;
    recordedAt: number;
    outcome: 'confirmed' | 'exception';
};

export function createUiMobileHistoryExamples(now: number): UiMobileDriverHistoryEntry[] {
    const examples = [
        { in: '05.30', out: '17.42', inLocation: 'AST 1', outLocation: 'AST 2' },
        {
            in: '06.00',
            out: '17.15',
            inLocation: 'MESS Andreas',
            outLocation: 'MESS Andreas',
        },
        { in: '05.45', out: '18.05', inLocation: 'AST 1', outLocation: 'AST 1' },
        { in: '05.30', out: '17.50', inLocation: 'AST 2', outLocation: 'AST 1' },
        { in: '05.30', out: '17.36', inLocation: 'AST 1', outLocation: 'AST 2' },
    ] as const;

    const entries: UiMobileDriverHistoryEntry[] = [];
    for (let daysAgo = 1; daysAgo <= 62; daysAgo++) {
        const timestamp = now - daysAgo * 86_400_000;
        const day = uiMobileBusinessDay(timestamp);
        const weekday = new Date(`${day}T12:00:00Z`).getUTCDay();
        if (weekday === 0 || weekday === 6) continue;

        const example = examples[entries.length % examples.length]!;
        const corrected = entries.length === 4 || entries.length === 15;
        const startAt = uiMobileTimeOnDay(example.in.replace('.', ':'), timestamp);
        const endAt = uiMobileTimeOnDay(example.out.replace('.', ':'), timestamp);
        entries.push({
            day,
            clockIn: { time: example.in, location: example.inLocation },
            clockOut: { time: example.out, location: example.outLocation },
            durationMinutes: Math.floor((endAt - startAt) / 60_000),
            departureUser: uiMobileProfiles.user.name,
            returnUser: example.inLocation === 'MESS Andreas' ? 'Sato' : uiMobileProfiles.user.name,
            correction: corrected
                ? {
                      field: 'Pulang',
                      previousTime: formatUiMobileAttendanceTime(endAt + 20 * 60_000),
                  }
                : undefined,
        });
    }
    return entries;
}

export function createUiMobileUserHistoryExamples(now: number): UiMobileUserHistoryTrip[] {
    const user = uiMobileProfiles.user;
    return createUiMobileHistoryExamples(now).flatMap((entry, index) => {
        const date = Date.parse(`${entry.day}T12:00:00Z`);
        const trips: UiMobileUserHistoryTrip[] = [];
        const vehicleId = index % 4 === 2 ? 'ui-vehicle-2' : uiMobileVehicle.id;
        if (entry.departureUser === user.name) {
            const startedAt = Math.max(
                uiMobileTimeOnDay('05:40', date),
                uiMobileTimeOnDay(entry.clockIn.time.replace('.', ':'), date),
            );
            trips.push({
                day: entry.day,
                phase: 'departure',
                userId: user.id,
                vehicleId,
                startedAt,
                recordedAt: startedAt + 25 * 60_000,
                outcome: index === 5 ? 'exception' : 'confirmed',
            });
        }
        if (entry.returnUser === user.name) {
            trips.push({
                day: entry.day,
                phase: 'return',
                userId: user.id,
                vehicleId,
                startedAt: uiMobileTimeOnDay('16:45', date),
                recordedAt: uiMobileTimeOnDay('17:15', date),
                outcome: 'confirmed',
            });
        }
        return trips;
    });
}
