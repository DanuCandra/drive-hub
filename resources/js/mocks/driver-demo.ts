import type { DemoCredentials, DriverProfile, Vehicle } from '@/types/driver';

export const DEMO_CREDENTIALS: Readonly<DemoCredentials> = {
    nik: 'DRV001',
    password: 'drivehub',
};

export const DEMO_DRIVER: Readonly<DriverProfile> = {
    id: 'driver-demo-budi',
    nik: DEMO_CREDENTIALS.nik,
    name: 'Budi Santoso',
    initials: 'BS',
    role: 'driver',
    defaultVehicleId: 'vehicle-ast-01',
    location: { id: 'ast-1', name: 'AST 1' },
    shift: { id: 'shift-demo-1', name: 'Shift 1', startsAt: '05:30' },
};

export const DEMO_VEHICLES: readonly Vehicle[] = [
    { id: 'vehicle-ast-01', code: 'AST-01', plate: 'H 9071 AS', model: 'Toyota Avanza' },
    { id: 'vehicle-ast-02', code: 'AST-02', plate: 'H 9072 AS', model: 'Toyota Innova' },
    { id: 'vehicle-ast-03', code: 'AST-03', plate: 'H 9073 AS', model: 'Suzuki Ertiga' },
    { id: 'vehicle-ast-04', code: 'AST-04', plate: 'H 9074 AS', model: 'Toyota Avanza' },
];
