import type {
    DriverDemoScenarioId,
    DriverOverview,
    WorkSessionSnapshot,
    TripSnapshot,
} from '@/types/driver';
import type { DemoLocation } from '@/types/attendance';
import { findHomeScenario } from './home-scenarios';
import { applyTripCommand } from '@/lib/trip-flow';

export const TRIP_CASES = [
    {
        id: 'vehicle-service',
        label: 'Kendaraan default servis',
        description:
            'AST-01 tidak dapat dipakai karena servis. Gunakan kendaraan pengganti yang tersedia.',
    },
    {
        id: 'vehicle-pool',
        label: 'Kendaraan pengganti',
        description: 'AST-01 sedang dipakai Andi. Pilih kendaraan lain yang tersedia.',
    },
    {
        id: 'trip-normal',
        label: 'Trip dari AST',
        description: 'Sesi kerja aktif di AST 1. Buat Trip lalu simulasikan konfirmasi.',
    },
    {
        id: 'security-assignment',
        label: 'Assignment Security',
        description: 'Tugas jemput pimpinan bagian dari Security. Tanpa scan penumpang.',
    },
    {
        id: 'management-home',
        label: 'Rumah Management',
        description: 'Clock IN pada penempatan Rumah Management, lalu antar ke AST.',
    },
    {
        id: 'business-trip',
        label: 'Business Trip · Jakarta',
        description:
            'Dinas 16–22 Nov. Sesi hari pertama sudah selesai; mulai sesi berikutnya di hotel.',
    },
] as const;

export const isTripCaseId = (id: string): boolean => TRIP_CASES.some((item) => item.id === id);

export function demoEventLocation(place: string): DemoLocation | null {
    if (!['AST 1', 'AST 2', 'Rumah Management'].includes(place) && !/hotel|pameran/i.test(place))
        return null;
    const latitude =
        place === 'AST 2'
            ? -7.01
            : place === 'Rumah Management'
              ? -7.02
              : /pameran/i.test(place)
                ? -6.21
                : /hotel/i.test(place)
                  ? -6.2
                  : -7;
    return {
        id: 'inside',
        name: place,
        latitude,
        longitude: /hotel|pameran/i.test(place) ? 106.8 : 110,
        accuracyMeters: 8,
        method: 'demo',
    };
}

export function buildTripCase(base: DriverOverview, id: DriverDemoScenarioId): DriverOverview {
    if (!isTripCaseId(id)) return base;
    let result: DriverOverview = {
        ...base,
        scenarioId: id,
        asOf: '2026-11-13T08:00:00+07:00',
        workSession: structuredClone(findHomeScenario('working').workSession),
        trips: [],
        previousWorkSessions: [],
        businessTrip: null,
        vehicleLocation: 'AST 1',
    };
    if (id === 'management-home')
        return {
            ...result,
            asOf: '2026-11-13T05:45:00+07:00',
            workSession: null,
            vehicleLocation: 'Rumah Management',
            driver: {
                ...base.driver,
                location: { id: 'management-house-demo', name: 'Rumah Management' },
                shift: { id: 'house-shift-demo', name: 'Shift rumah', startsAt: '06:00' },
            },
        };
    if (id === 'security-assignment')
        result = applyTripCommand(result, {
            type: 'trip-create',
            id: 'TRP-001',
            at: result.asOf,
            source: 'security',
            location: demoEventLocation('AST 1'),
            input: {
                kind: 'section-pickup',
                vehicleId: result.vehicle.id,
                origin: 'AST 1',
                destination: 'Titik jemput pimpinan bagian',
                passenger: 'Bapak Andi',
                finalLocation: 'AST 1',
                notes: 'Penugasan contoh dari Security AST 1.',
            },
        });
    if (id === 'business-trip') {
        const assignment = {
            id: 'BT-001',
            driverId: base.driver.id,
            vehicleId: base.vehicle.id,
            title: 'Dinas Jakarta',
            origin: 'Semarang',
            destination: 'Jakarta',
            startsOn: '2026-11-16',
            endsOn: '2026-11-22',
            status: 'active' as const,
        };
        const previous: WorkSessionSnapshot = {
            id: 'dinas-session-16',
            driverId: base.driver.id,
            clockInAt: '2026-11-16T07:00:00+07:00',
            effectiveStartAt: '2026-11-16T07:00:00+07:00',
            clockOutAt: '2026-11-16T17:00:00+07:00',
            effectiveEndAt: '2026-11-16T17:00:00+07:00',
            review: 'pending',
            businessTripId: assignment.id,
        };
        const priorTrip: TripSnapshot = {
            id: 'TRP-001',
            driverId: base.driver.id,
            kind: 'business',
            title: 'Perjalanan dinas',
            origin: 'Pameran',
            destination: 'Hotel Jakarta',
            passenger: 'Bapak Andi',
            workType: 'Business Trip',
            createdAt: '2026-11-16T07:40:00+07:00',
            driveInAt: '2026-11-16T08:00:00+07:00',
            dropOffAt: '2026-11-16T09:00:00+07:00',
            completedAt: '2026-11-16T09:00:00+07:00',
            startConfirmations: [{ actor: 'Management', at: '2026-11-16T07:50:00+07:00' }],
            endConfirmation: { actor: 'Management', at: '2026-11-16T09:00:00+07:00' },
            workflow: {
                workSessionId: previous.id,
                vehicle: { ...base.vehicle },
                source: 'driver',
                finalLocation: 'Hotel Jakarta',
                notes: 'Contoh Trip pada sesi hari pertama.',
                businessTripId: assignment.id,
                review: 'pending',
                events: [],
            },
        };
        priorTrip.workflow!.events = [
            {
                id: 'prior-create',
                type: 'created',
                at: priorTrip.createdAt,
                actor: base.driver.name,
                role: 'Driver',
                location: demoEventLocation('Pameran'),
            },
            {
                id: 'prior-approve',
                type: 'start-management',
                at: priorTrip.startConfirmations[0]!.at!,
                actor: 'Bapak Andi',
                role: 'Management',
                location: demoEventLocation('Pameran'),
            },
            {
                id: 'prior-drive',
                type: 'drive-in',
                at: priorTrip.driveInAt!,
                actor: base.driver.name,
                role: 'Driver',
                location: demoEventLocation('Pameran'),
            },
            {
                id: 'prior-end',
                type: 'end-management',
                at: priorTrip.completedAt!,
                actor: 'Bapak Andi',
                role: 'Management',
                location: demoEventLocation('Hotel Jakarta'),
            },
        ];
        result = {
            ...result,
            asOf: '2026-11-17T04:00:00+07:00',
            workSession: null,
            previousWorkSessions: [previous],
            businessTrip: assignment,
            trips: [priorTrip],
            vehicleLocation: 'Hotel Jakarta',
            vehicleLocationNote: 'Kedatangan dikonfirmasi Management.',
        };
    }
    return result;
}
