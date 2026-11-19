import type { AttendanceRules, DemoLocation, DemoLocationId } from '@/types/attendance';
import type { DriverOverview } from '@/types/driver';
import { demoDateTime } from '@/lib/attendance';
import { demoEventLocation } from './trip-demo';

export const DEMO_LOCATIONS: readonly DemoLocation[] = [
    {
        id: 'inside',
        name: 'Area AST 1',
        latitude: -7.0003,
        longitude: 110,
        accuracyMeters: 8,
        method: 'demo',
    },
    {
        id: 'outside',
        name: 'Luar area AST 1',
        latitude: -7.003,
        longitude: 110,
        accuracyMeters: 10,
        method: 'demo',
    },
];

export function locationFor(id: DemoLocationId, overview?: DriverOverview): DemoLocation | null {
    if (id === 'ast-2')
        return {
            id: 'inside',
            name: 'Area AST 2',
            latitude: -7.01,
            longitude: 110,
            accuracyMeters: 8,
            method: 'demo',
        };
    const point = DEMO_LOCATIONS.find((location) => location.id === id);
    if (!point) return null;
    if (overview?.businessTrip && id === 'outside') {
        const destination = demoEventLocation(overview.vehicleLocation);
        return destination
            ? { ...destination, id: 'outside', name: `${overview.vehicleLocation} · lokasi dinas` }
            : null;
    }
    const home = overview?.driver.location.name === 'Rumah Management';
    return {
        ...point,
        name: `${id === 'inside' ? 'Area' : 'Luar area'} ${overview?.driver.location.name ?? 'AST 1'}`,
        latitude: point.latitude - (home ? 0.02 : 0),
    };
}

export function demoAttendanceRules(overview: DriverOverview): AttendanceRules {
    return {
        shiftStartsAt: `${demoDateTime(overview.asOf).slice(0, 10)}T${overview.driver.shift.startsAt}:00+07:00`,
        earlyWindowMinutes: 20,
        allowOutsideRadius: true,
        additionalGeofences: overview.driver.location.name.startsWith('AST')
            ? [{ id: 'ast-2', name: 'AST 2', latitude: -7.01, longitude: 110, radiusMeters: 100 }]
            : [],
        geofence: {
            id: overview.driver.location.id,
            name: overview.driver.location.name,
            latitude: overview.driver.location.name === 'Rumah Management' ? -7.02 : -7,
            longitude: 110,
            radiusMeters: 100,
        },
    };
}

export const ATTENDANCE_PRESETS = [
    {
        id: 'normal',
        label: 'Normal · 05:20',
        at: '2026-11-13T05:20:00+07:00',
        locationId: 'inside',
        description: 'Clock IN 05:20, awal efektif mengikuti shift 05:30.',
    },
    {
        id: 'after-shift',
        label: 'Setelah jadwal · 07:00',
        at: '2026-11-13T07:00:00+07:00',
        locationId: 'inside',
        description: 'Jam efektif memakai waktu aktual. Tidak ada label terlambat.',
    },
    {
        id: 'early',
        label: 'Pengecualian · 04:00',
        at: '2026-11-13T04:00:00+07:00',
        locationId: 'inside',
        description:
            'Wajib alasan masuk lebih awal. Di luar radius juga perlu keterangan; jam efektif menunggu review.',
    },
    {
        id: 'outside',
        label: 'Di luar geofence',
        at: '2026-11-13T05:20:00+07:00',
        locationId: 'outside',
        description:
            'Clock IN di luar radius diperbolehkan dengan alasan wajib dan perlu peninjauan.',
    },
    {
        id: 'overnight',
        label: 'Sesi lintas tanggal',
        at: '2026-11-13T06:00:00+07:00',
        locationId: 'inside',
        description:
            'Clock IN 13 Nov 06:00. Ubah waktu ke 14 Nov 03:00 lalu Clock OUT: 21 jam mentah.',
    },
] as const;
