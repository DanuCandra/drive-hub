import type { PortalService, PortalOverview } from '../types/mobile-portal';

export function portalTime(value: string | null | undefined): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    })
        .format(new Date(value))
        .replace('.', ':');
}
export function portalDuration(minutes: number | null | undefined): string {
    if (minutes === null || minutes === undefined) return '—';
    return `${Math.floor(minutes / 60)} jam ${minutes % 60} menit`;
}
export function portalWorkMinutes(
    attendance: PortalOverview['attendance'],
    now: number,
): number | null {
    if (!attendance) return null;
    if (attendance.status === 'completed') return attendance.duration_minutes;
    if (!attendance.clock_in_at || !attendance.start_at) return null;
    const start = Date.parse(attendance.start_at);
    return Number.isFinite(start) && Number.isFinite(now)
        ? Math.max(0, Math.floor((now - start) / 60000))
        : null;
}
export function portalServiceStatus(service: PortalService): string {
    if (service.phase === 'departure' && service.boarding_exception_approved_at)
        return 'Disahkan GA/IT';
    if (service.phase === 'departure')
        return service.boarded_at
            ? 'User sudah naik'
            : service.drive_in_at
              ? 'Menuju penjemputan'
              : 'Belum berangkat';
    return service.dropped_off_at
        ? 'User sudah turun'
        : service.drive_in_at
          ? 'Dalam perjalanan pulang'
          : 'Belum berangkat';
}

export function portalServiceCompletedAt(service: PortalService): string | null {
    return service.phase === 'departure'
        ? (service.boarded_at ?? service.boarding_exception_approved_at ?? null)
        : service.dropped_off_at;
}

export function driverWorkStep(
    attendance: PortalOverview['attendance'],
    services: PortalService[],
    preparingReturn: boolean,
):
    | 'completed'
    | 'unavailable'
    | 'departure-form'
    | 'departure-active'
    | 'return-ready'
    | 'return-form'
    | 'return-active' {
    if (!attendance || !attendance.clock_in_at) return 'unavailable';
    if (attendance.status === 'completed' && attendance.clock_out_at) return 'completed';
    if (attendance.status !== 'open' || attendance.clock_out_at) return 'unavailable';
    if (services.some((service) => service.phase === 'return')) return 'return-active';
    if (attendance.can_start_return === true)
        return preparingReturn ? 'return-form' : 'return-ready';
    return services.some((service) => service.phase === 'departure')
        ? 'departure-active'
        : 'departure-form';
}

export function userServiceGroups(services: PortalService[]): {
    active: PortalService[];
    completed: PortalService[];
} {
    const active: PortalService[] = [];
    const completed: PortalService[] = [];
    for (const service of services) {
        (portalServiceCompletedAt(service) ? completed : active).push(service);
    }
    return { active, completed };
}
