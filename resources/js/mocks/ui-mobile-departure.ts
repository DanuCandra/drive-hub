import { uiMobileProfiles, uiMobileSchedule, uiMobileVehicle } from './ui-mobile';

export const uiMobileDepartureOrigins = [
    { id: 'ast', label: 'AST', type: 'ast' },
    { id: 'mess-andreas', label: 'MESS Andreas', type: 'mess' },
    { id: 'mess-taman', label: 'MESS Taman', type: 'mess' },
] as const;

export const uiMobileDefaultOriginId = 'ast';

export const uiMobileDepartureUsers = [
    {
        id: uiMobileProfiles.user.id,
        name: uiMobileProfiles.user.name,
        originId: 'ast',
        pickup: uiMobileSchedule.departureTime,
        driveMinutes: 30,
        preferred: true,
    },
    {
        id: 'ui-user-2',
        name: 'Omura',
        originId: 'ast',
        pickup: '06.20',
        driveMinutes: 25,
        preferred: false,
    },
    {
        id: 'ui-user-3',
        name: 'Suzuki',
        originId: 'ast',
        pickup: '06.15',
        driveMinutes: 20,
        preferred: false,
    },
    {
        id: 'ui-user-4',
        name: 'Tanaka',
        originId: 'mess-andreas',
        pickup: '06.00',
        driveMinutes: 0,
        preferred: false,
    },
    {
        id: 'ui-user-5',
        name: 'Sato',
        originId: 'mess-andreas',
        pickup: '06.10',
        driveMinutes: 0,
        preferred: false,
    },
    {
        id: 'ui-user-6',
        name: 'Yamada',
        originId: 'mess-taman',
        pickup: '06.15',
        driveMinutes: 0,
        preferred: false,
    },
];

export const uiMobileDepartureVehicles = [
    { ...uiMobileVehicle, available: true },
    {
        id: 'ui-vehicle-2',
        plateNumber: 'H 1732 ZA',
        brand: 'Toyota',
        model: 'Avanza',
        available: true,
    },
    {
        id: 'ui-vehicle-3',
        plateNumber: 'H 1950 QS',
        brand: 'Daihatsu',
        model: 'Xenia',
        available: false,
    },
];

export function uiMobileDepartureStart(pickup: string, driveMinutes: number): string {
    const [hour = 0, minute = 0] = pickup.split('.').map(Number);
    const start = (hour * 60 + minute - driveMinutes + 1440) % 1440;
    return `${String(Math.floor(start / 60)).padStart(2, '0')}.${String(start % 60).padStart(2, '0')}`;
}

export type UiMobileServiceSelection = {
    originId: string;
    userId: string;
    vehicleId: string;
};

export type UiMobileDriveInRecord = UiMobileServiceSelection & {
    startedAt: number;
    timeOffset: number;
};

export type UiMobileDepartureCompletion = 'boarding' | 'exception';

export type UiMobileActiveDeparture = UiMobileDriveInRecord & {
    completion: { kind: UiMobileDepartureCompletion; at: number } | null;
    notes: { at: number; body: string }[];
};
