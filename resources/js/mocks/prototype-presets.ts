import { prototypeAccounts, prototypeStandards } from './prototype.ts';
import {
    createWorkSession,
    confirmService,
    selectReturnService,
    createScheduleRequest,
    demoTimestamp,
    validTimestamp,
} from '../lib/prototype.ts';
import type { Origin, PrototypeData } from '../types/prototype';

export function presentationPreset(today: string, now: string): PrototypeData {
    if (!validTimestamp(`${today}T00:00:00+07:00`) || !validTimestamp(now))
        throw new Error('Tanggal presentasi tidak valid.');
    const dateAt = (offset: number) =>
        new Date(Date.parse(`${today}T00:00:00Z`) + offset * 86400000).toISOString().slice(0, 10);
    const account = (id: string) => prototypeAccounts.find((a) => a.id === id)!;
    const snapshot = (userId: string, date: string) => {
        const standard = prototypeStandards.find((s) => s.userId === userId)!;
        return {
            pickupAt: demoTimestamp(`${date}T${standard.pickupTime}`),
            outboundMinutes: standard.outboundMinutes,
            returnMinutes: standard.returnMinutes,
            version: standard.version,
        };
    };
    const make = (
        date: string,
        driverId: string,
        userId: string,
        origin: Origin,
        vehicleId: string,
    ) =>
        createWorkSession(
            account(driverId),
            { serviceDate: date, userId, origin, vehicleId },
            snapshot(userId, date),
            [],
            demoTimestamp(`${date}T04:30`),
            `presentation-${date}-${driverId}`,
        );
    const morning = make(today, 'driver-budi', 'user-agus', 'AST', 'avanza');
    const returnBase = make(today, 'driver-dedi', 'user-omura', 'MESS', 'innova');
    const returning = selectReturnService(
        confirmService(
            returnBase,
            account('user-omura'),
            'BOARDED',
            demoTimestamp(`${today}T06:10`),
            'presentation-board',
        ),
        account('driver-dedi'),
        'user-agus',
        snapshot('user-agus', today),
        demoTimestamp(`${today}T17:00`),
        'MESS',
    );
    const date = dateAt(-1);
    const historicalBase = make(date, 'driver-budi', 'user-agus', 'AST', 'avanza');
    const historical = confirmService(
        selectReturnService(
            confirmService(
                historicalBase,
                account('user-agus'),
                'BOARDED',
                demoTimestamp(`${date}T05:55`),
                'presentation-history-board',
            ),
            account('driver-budi'),
            'user-omura',
            snapshot('user-omura', date),
            demoTimestamp(`${date}T17:00`),
            'AST',
        ),
        account('user-omura'),
        'DROPPED_OFF',
        demoTimestamp(`${date}T18:30`),
        'presentation-history-drop',
    );
    return {
        version: 5,
        sessions: [historical, morning, returning],
        requests: [
            createScheduleRequest(
                account('user-omura'),
                {
                    serviceDate: dateAt(1),
                    targetTime: '05:15',
                    reason: 'Keberangkatan lebih awal',
                },
                '06:00',
                [],
                now,
                'presentation-request',
            ),
        ],
    };
}
