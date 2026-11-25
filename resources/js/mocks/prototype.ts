import type { Origin, PrototypeAccount } from '../types/prototype';

export const prototypeAccounts: PrototypeAccount[] = [
    { id: 'driver-budi', login: 'DRV001', name: 'Budi Santoso', role: 'driver' },
    { id: 'driver-dedi', login: 'DRV002', name: 'Dedi Pratama', role: 'driver' },
    { id: 'user-agus', login: 'USR001', name: 'Pak Agus', role: 'user' },
    { id: 'user-omura', login: 'USR002', name: 'Bapak Omura', role: 'user' },
    { id: 'ga-rina', login: 'GA001', name: 'Rina · GA', role: 'ga' },
    { id: 'it-admin', login: 'IT001', name: 'Admin IT', role: 'it' },
];
export const prototypeVehicles = [
    { id: 'avanza', name: 'Toyota Avanza', plate: 'H 9071 AS', defaultDriverId: 'driver-budi' },
    { id: 'innova', name: 'Toyota Innova', plate: 'H 9082 AS', defaultDriverId: 'driver-dedi' },
];
export const prototypeDriverDefaults: Record<
    string,
    { userId: string; vehicleId: string; returnDestination: Origin }
> = {
    'driver-budi': { userId: 'user-agus', vehicleId: 'avanza', returnDestination: 'AST' },
    'driver-dedi': { userId: 'user-omura', vehicleId: 'innova', returnDestination: 'MESS' },
};
export const prototypeStandards = [
    {
        userId: 'user-agus',
        pickupTime: '06:00',
        outboundMinutes: 30,
        returnMinutes: 30,
        version: 'demo-agus-v1',
    },
    {
        userId: 'user-omura',
        pickupTime: '06:00',
        outboundMinutes: 40,
        returnMinutes: 35,
        version: 'demo-omura-v1',
    },
];
