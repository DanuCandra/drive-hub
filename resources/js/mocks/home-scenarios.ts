import type { DriverDemoScenario, TripSnapshot, WorkSessionSnapshot } from '@/types/driver';
import { DEMO_DRIVER } from './driver-demo';

const at = (time: string): string => `2026-11-13T${time}:00+07:00`;
const session = (overrides: Partial<WorkSessionSnapshot> = {}): WorkSessionSnapshot => ({
    id: 'attendance-demo-13',
    driverId: DEMO_DRIVER.id,
    clockInAt: at('05:20'),
    effectiveStartAt: at('05:30'),
    clockOutAt: null,
    effectiveEndAt: null,
    review: 'pending',
    ...overrides,
});

const interOffice = (overrides: Partial<TripSnapshot> = {}): TripSnapshot => ({
    id: 'TRP-001',
    driverId: DEMO_DRIVER.id,
    kind: 'inter-office',
    title: 'Antar karyawan',
    origin: 'AST 1',
    destination: 'AST 2',
    passenger: 'Karyawan AST',
    workType: 'Normal Duty',
    createdAt: at('07:40'),
    driveInAt: null,
    dropOffAt: null,
    completedAt: null,
    startConfirmations: [
        { actor: 'Security AST 1', at: at('07:45') },
        { actor: 'Penumpang naik', at: at('07:50') },
    ],
    endConfirmation: { actor: 'Security AST 2', at: null },
    ...overrides,
});

export const HOME_SCENARIOS: readonly DriverDemoScenario[] = [
    {
        id: 'before-work',
        label: 'Belum absen',
        description: 'Belum ada sesi kerja atau Trip.',
        asOf: at('05:20'),
        vehicleLocation: 'AST 1',
        workSession: null,
        trips: [],
    },
    {
        id: 'working',
        label: 'Standby',
        description: 'Clock IN 05:20, awal efektif 05:30. Belum ada Trip.',
        asOf: at('08:30'),
        vehicleLocation: 'AST 1',
        workSession: session(),
        trips: [],
    },
    {
        id: 'awaiting-approval',
        label: 'Menunggu persetujuan',
        description: 'Penjemputan pimpinan bagian menunggu Security; penumpang tidak perlu scan.',
        asOf: at('06:10'),
        vehicleLocation: 'AST 1',
        workSession: session(),
        trips: [
            interOffice({
                id: 'TRP-002',
                kind: 'section-pickup',
                title: 'Jemput pimpinan bagian',
                destination: 'Titik jemput',
                passenger: 'Pimpinan bagian',
                createdAt: at('06:00'),
                startConfirmations: [{ actor: 'Security AST 1', at: null }],
                endConfirmation: { actor: 'Security AST 1', at: null },
            }),
        ],
    },
    {
        id: 'ready-to-drive',
        label: 'Siap Drive In',
        description: 'Security dan penumpang sudah konfirmasi. Drive In belum dilakukan.',
        asOf: at('07:55'),
        vehicleLocation: 'AST 1',
        workSession: session(),
        trips: [interOffice()],
    },
    {
        id: 'on-trip',
        label: 'Trip aktif',
        description:
            'Penumpang sudah turun; timer Trip tetap berjalan hingga konfirmasi Security akhir.',
        asOf: at('09:10'),
        vehicleLocation: 'AST 1',
        workSession: session(),
        trips: [interOffice({ driveInAt: at('08:15'), dropOffAt: at('09:00') })],
    },
    {
        id: 'day-complete',
        label: 'Kerja selesai',
        description: 'Kerja 07:00–17:00, tiga Trip. Kendaraan terakhir dikonfirmasi di AST 2.',
        asOf: at('17:10'),
        vehicleLocation: 'AST 2',
        workSession: session({
            clockInAt: at('07:00'),
            effectiveStartAt: at('07:00'),
            clockOutAt: at('17:00'),
            effectiveEndAt: at('17:00'),
        }),
        trips: [
            interOffice({
                driveInAt: at('08:00'),
                dropOffAt: at('08:55'),
                completedAt: at('09:00'),
                endConfirmation: { actor: 'Security AST 2', at: at('09:00') },
            }),
            interOffice({
                id: 'TRP-003',
                origin: 'AST 2',
                destination: 'AST 1',
                createdAt: at('09:40'),
                driveInAt: at('10:00'),
                dropOffAt: at('11:20'),
                completedAt: at('11:30'),
                startConfirmations: [
                    { actor: 'Security AST 2', at: at('09:45') },
                    { actor: 'Penumpang naik', at: at('09:50') },
                ],
                endConfirmation: { actor: 'Security AST 1', at: at('11:30') },
            }),
            interOffice({
                id: 'TRP-004',
                createdAt: at('12:40'),
                driveInAt: at('13:00'),
                dropOffAt: at('14:50'),
                completedAt: at('15:00'),
                startConfirmations: [
                    { actor: 'Security AST 1', at: at('12:45') },
                    { actor: 'Penumpang naik', at: at('12:50') },
                ],
                endConfirmation: { actor: 'Security AST 2', at: at('15:00') },
            }),
        ],
    },
];

export function findHomeScenario(id: string): DriverDemoScenario {
    return HOME_SCENARIOS.find((scenario) => scenario.id === id) ?? HOME_SCENARIOS[0]!;
}
