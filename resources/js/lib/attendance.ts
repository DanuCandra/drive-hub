import type {
    AttendanceRules,
    DemoAttendanceLog,
    DemoLocation,
    DemoLocationId,
} from '@/types/attendance';
import type { DriverOverview } from '@/types/driver';
import type { BusinessTripAssignment } from '../types/trip';
import { isBusinessTripActive } from './business-trip.ts';

export function isTimestamp(value: unknown): value is string {
    if (typeof value !== 'string') return false;
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    if (
        !year ||
        !month ||
        !day ||
        new Date(Date.UTC(year, month - 1, day)).toISOString().slice(0, 10) !== value.slice(0, 10)
    )
        return false;
    return (
        typeof value === 'string' &&
        /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{3})?(?:Z|[+-]\d{2}:\d{2})$/.test(value) &&
        Number.isFinite(Date.parse(value))
    );
}

export function demoDateTime(timestamp: string): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(timestamp));
    const part = (type: Intl.DateTimeFormatPartTypes) =>
        parts.find((item) => item.type === type)!.value;
    return `${part('year')}-${part('month')}-${part('day')}T${part('hour')}:${part('minute')}`;
}

export function fromDemoDateTime(value: string): string {
    const timestamp = `${value}:00+07:00`;
    if (
        !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value) ||
        !isTimestamp(timestamp) ||
        demoDateTime(timestamp) !== value
    )
        throw new Error('Tanggal atau waktu demo tidak valid.');
    return timestamp;
}

export function distanceMeters(
    location: Pick<DemoLocation, 'latitude' | 'longitude'>,
    center: AttendanceRules['geofence'],
): number {
    const radians = (value: number) => (value * Math.PI) / 180;
    const latitudeDifference = radians(location.latitude - center.latitude);
    const longitudeDifference = radians(location.longitude - center.longitude);
    const a =
        Math.sin(latitudeDifference / 2) ** 2 +
        Math.cos(radians(center.latitude)) *
            Math.cos(radians(location.latitude)) *
            Math.sin(longitudeDifference / 2) ** 2;
    return 6_371_000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

export function insideAttendanceArea(location: DemoLocation, rules: AttendanceRules): boolean {
    return [rules.geofence, ...(rules.additionalGeofences ?? [])].some(
        (fence) => distanceMeters(location, fence) <= fence.radiusMeters,
    );
}

export function assessClockIn(
    at: string,
    rules: AttendanceRules,
    location: DemoLocation | null,
    assignment?: BusinessTripAssignment | null,
) {
    if (!isTimestamp(at) || !isTimestamp(rules.shiftStartsAt))
        throw new Error('Waktu demo tidak valid.');
    if (!location) throw new Error('Lokasi simulasi belum tersedia. Atur lokasi melalui Demo.');
    const outsideRadius = !insideAttendanceArea(location, rules);
    if (assignment && isBusinessTripActive(assignment, assignment.driverId, at))
        return {
            kind: 'business-trip' as const,
            effectiveStartAt: at,
            ...(rules.allowOutsideRadius && outsideRadius ? { outsideRadius: true } : {}),
        };
    if (outsideRadius && !rules.allowOutsideRadius)
        throw new Error(`Clock IN harus di dalam area ${rules.geofence.name}.`);
    const earliest = Date.parse(rules.shiftStartsAt) - rules.earlyWindowMinutes * 60_000;
    if (Date.parse(at) < earliest)
        return {
            kind: 'early-exception' as const,
            effectiveStartAt: null,
            ...(outsideRadius ? { outsideRadius: true } : {}),
        };
    return {
        kind: outsideRadius ? ('outside-exception' as const) : ('normal' as const),
        ...(outsideRadius ? { outsideRadius: true } : {}),
        effectiveStartAt:
            Date.parse(at) < Date.parse(rules.shiftStartsAt) ? rules.shiftStartsAt : at,
    };
}

function validateActionTime(overview: DriverOverview, at: string): void {
    if (!isTimestamp(at) || Date.parse(at) < Date.parse(overview.asOf))
        throw new Error('Waktu aksi tidak boleh mendahului kondisi demo.');
}

export function recordClockIn(
    overview: DriverOverview,
    at: string,
    rules: AttendanceRules,
    location: DemoLocation | null,
    reason: string,
): DriverOverview {
    const businessActive = isBusinessTripActive(overview.businessTrip, overview.driver.id, at);
    const previous = overview.workSession;
    if (previous && (!previous.clockOutAt || !businessActive))
        throw new Error('Sesi sudah tercatat. Mulai kasus demo baru untuk mengulang.');
    validateActionTime(overview, at);
    const assessment = assessClockIn(
        at,
        rules,
        location,
        businessActive ? overview.businessTrip : null,
    );
    const explanation = reason.trim();
    if (assessment.kind === 'early-exception' && !explanation)
        throw new Error('Isi alasan Clock IN lebih awal.');
    if (assessment.outsideRadius && !explanation)
        throw new Error('Isi alasan absensi di luar radius.');
    if (explanation.length > 500) throw new Error('Alasan maksimal 500 karakter.');
    return {
        ...overview,
        asOf: at,
        ...(previous
            ? { previousWorkSessions: [...(overview.previousWorkSessions ?? []), previous] }
            : {}),
        workSession: {
            id: `attendance-${overview.driver.id}-${at}${previous ? `-${(overview.previousWorkSessions?.length ?? 0) + 1}` : ''}`,
            driverId: overview.driver.id,
            clockInAt: at,
            effectiveStartAt: assessment.effectiveStartAt,
            clockOutAt: null,
            effectiveEndAt: null,
            review: 'pending',
            ...(businessActive ? { businessTripId: overview.businessTrip!.id } : {}),
            attendance: {
                kind: assessment.kind,
                reason:
                    assessment.kind === 'early-exception' || assessment.outsideRadius
                        ? explanation
                        : null,
                clockInOutside: assessment.outsideRadius ?? false,
                rules: structuredClone(rules),
                clockInLocation: { ...location! },
                clockOutLocation: null,
            },
        },
    };
}

export function recordClockOut(
    overview: DriverOverview,
    at: string,
    location: DemoLocation | null,
    reason = '',
): DriverOverview {
    const session = overview.workSession;
    if (!session || session.clockOutAt) throw new Error('Tidak ada sesi aktif untuk Clock OUT.');
    validateActionTime(overview, at);
    if (Date.parse(at) < Date.parse(session.clockInAt))
        throw new Error('Clock OUT tidak boleh mendahului Clock IN.');
    if (overview.trips.some((trip) => !trip.completedAt))
        throw new Error('Clock OUT saat Trip belum selesai belum disimulasikan.');
    if (!location) throw new Error('Lokasi simulasi belum tersedia. Atur lokasi melalui Demo.');
    const outsideRadius =
        !!session.attendance?.rules?.allowOutsideRadius &&
        !insideAttendanceArea(location, session.attendance.rules);
    if (outsideRadius && !reason.trim()) throw new Error('Isi alasan absensi di luar radius.');
    if (reason.length > 500) throw new Error('Alasan maksimal 500 karakter.');
    return {
        ...overview,
        asOf: at,
        workSession: {
            ...session,
            clockOutAt: at,
            effectiveEndAt: at,
            workEndLocation: overview.vehicleLocation,
            attendance: {
                ...(session.attendance ?? {
                    kind: 'snapshot',
                    reason: null,
                    rules: null,
                    clockInLocation: null,
                }),
                clockOutLocation: { ...location },
                clockOutOutside: outsideRadius,
                clockOutReason: outsideRadius ? reason.trim() : null,
            },
        },
    };
}

const isObject = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
export const isDemoLocationId = (value: unknown): value is DemoLocationId =>
    value === 'inside' || value === 'outside' || value === 'unavailable' || value === 'ast-2';

export function isAttendanceRules(value: unknown): value is AttendanceRules {
    if (
        !isObject(value) ||
        !isTimestamp(value.shiftStartsAt) ||
        typeof value.earlyWindowMinutes !== 'number' ||
        !Number.isInteger(value.earlyWindowMinutes) ||
        value.earlyWindowMinutes < 0 ||
        value.earlyWindowMinutes > 1440 ||
        !isObject(value.geofence) ||
        (value.allowOutsideRadius !== undefined && typeof value.allowOutsideRadius !== 'boolean') ||
        (value.additionalGeofences !== undefined &&
            (!Array.isArray(value.additionalGeofences) ||
                value.additionalGeofences.length > 20 ||
                !value.additionalGeofences.every((fence) =>
                    isAttendanceRules({
                        ...value,
                        additionalGeofences: undefined,
                        geofence: fence,
                    }),
                )))
    )
        return false;
    const fence = value.geofence;
    return (
        typeof fence.id === 'string' &&
        typeof fence.name === 'string' &&
        typeof fence.latitude === 'number' &&
        Math.abs(fence.latitude) <= 90 &&
        typeof fence.longitude === 'number' &&
        Math.abs(fence.longitude) <= 180 &&
        typeof fence.radiusMeters === 'number' &&
        Number.isFinite(fence.radiusMeters) &&
        fence.radiusMeters > 0
    );
}

export function replayAttendanceLog(
    base: DriverOverview,
    saved: unknown,
    locations: readonly DemoLocation[],
): { overview: DriverOverview; log: DemoAttendanceLog } | null {
    try {
        if (
            !isObject(saved) ||
            saved.version !== 1 ||
            saved.driverId !== base.driver.id ||
            saved.scenarioId !== base.scenarioId ||
            !isTimestamp(saved.initialAsOf) ||
            !isTimestamp(saved.asOf) ||
            !isDemoLocationId(saved.locationId) ||
            !Array.isArray(saved.events) ||
            saved.events.length > 2
        )
            return null;
        if (
            (base.workSession || base.trips.length) &&
            Date.parse(saved.initialAsOf) < Date.parse(base.asOf)
        )
            return null;
        let result = { ...base, asOf: saved.initialAsOf };
        for (const event of saved.events) {
            if (!isObject(event) || !isTimestamp(event.at) || !isDemoLocationId(event.locationId))
                return null;
            const location = locations.find((item) => item.id === event.locationId) ?? null;
            if (
                event.type === 'clock-in' &&
                typeof event.reason === 'string' &&
                isAttendanceRules(event.rules)
            )
                result = recordClockIn(result, event.at, event.rules, location, event.reason);
            else if (event.type === 'clock-out')
                result = recordClockOut(result, event.at, location);
            else return null;
        }
        if (Date.parse(saved.asOf) < Date.parse(result.asOf)) return null;
        return {
            overview: { ...result, asOf: saved.asOf },
            log: saved as unknown as DemoAttendanceLog,
        };
    } catch {
        return null;
    }
}
