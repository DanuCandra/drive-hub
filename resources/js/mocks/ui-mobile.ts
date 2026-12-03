import type { UiMobileRole } from '@/lib/ui-mobile-storage';

export interface UiMobileProfile {
    id: string;
    nik: string;
    name: string;
    role: UiMobileRole;
}

export const uiMobileSamplePassword = '123';

export const uiMobileProfiles: Readonly<Record<UiMobileRole, Readonly<UiMobileProfile>>> =
    Object.freeze({
        driver: Object.freeze({
            id: 'ui-driver-1',
            nik: 'DRV001',
            name: 'Budi Santoso',
            role: 'driver',
        }),
        user: Object.freeze({ id: 'ui-user-1', nik: 'USR001', name: 'Andreas', role: 'user' }),
    });

export const uiMobileVehicle = Object.freeze({
    id: 'ui-vehicle-1',
    plateNumber: 'H 1699 PQ',
    brand: 'Toyota',
    model: 'Innova Reborn',
});

export const uiMobileSchedule = Object.freeze({
    departureTime: '06.00',
    returnTime: '17.00',
    origin: 'AST 1',
    pickup: 'Rumah Andreas',
});

type DriverTripStage = 'pending' | 'waiting' | 'done';

type DriverDay = {
    key: string;
    label: string;
    workMinutes: number | null;
    departure: DriverTripStage;
    return: DriverTripStage;
    action: 'clock-in' | 'service' | 'clock-out' | 'complete';
};

export const uiMobileDriverDays: readonly DriverDay[] = [
    {
        key: 'belum-absen',
        label: 'Belum absen',
        workMinutes: null,
        departure: 'pending',
        return: 'pending',
        action: 'clock-in',
    },
    {
        key: 'siap-berangkat',
        label: 'Siap berangkat',
        workMinutes: 15,
        departure: 'pending',
        return: 'pending',
        action: 'service',
    },
    {
        key: 'menunggu-naik',
        label: 'Menunggu User naik',
        workMinutes: 30,
        departure: 'waiting',
        return: 'pending',
        action: 'service',
    },
    {
        key: 'siap-pulang',
        label: 'Siap pulang',
        workMinutes: 675,
        departure: 'done',
        return: 'pending',
        action: 'service',
    },
    {
        key: 'menunggu-turun',
        label: 'Menunggu User turun',
        workMinutes: 705,
        departure: 'done',
        return: 'waiting',
        action: 'service',
    },
    {
        key: 'siap-absen-pulang',
        label: 'Siap absen pulang',
        workMinutes: 750,
        departure: 'done',
        return: 'done',
        action: 'clock-out',
    },
    {
        key: 'selesai',
        label: 'Selesai',
        workMinutes: 750,
        departure: 'done',
        return: 'done',
        action: 'complete',
    },
];

export const uiMobileDriverAttendance = {
    clockIn: { time: '05.30', location: 'AST 1' },
    clockOut: { time: '18.00', location: 'AST 2' },
};

export function getUiMobileDriverDay(key: unknown): DriverDay {
    return uiMobileDriverDays.find((day) => day.key === key) ?? uiMobileDriverDays[0]!;
}
