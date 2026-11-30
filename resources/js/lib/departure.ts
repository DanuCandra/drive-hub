import type { PortalOverview } from '../types/mobile-portal';

export function canStartDriveIn(
    attendance: PortalOverview['attendance'],
    phase: 'departure' | 'return',
): boolean {
    return (
        attendance?.status === 'open' &&
        !!attendance.clock_in_at &&
        !attendance.clock_out_at &&
        (phase === 'departure' || attendance.can_start_return === true)
    );
}
export function isDriveInResult(
    value: unknown,
    session: string,
    phase: 'departure' | 'return',
): boolean {
    if (typeof value !== 'object' || value === null) return false;
    const result = value as Record<string, unknown>;
    return (
        typeof result.id === 'string' &&
        !!result.id &&
        result.work_session_id === session &&
        result.phase === phase &&
        typeof result.recorded_at === 'string' &&
        Number.isFinite(Date.parse(result.recorded_at))
    );
}

export interface DeparturePassenger {
    id: string;
    name: string;
    nik: string;
    origin_type: 'AST' | 'MESS';
    mess_location_id: string | null;
    pickup_time: string | null;
    outbound_minutes: number | null;
    return_minutes?: number | null;
    is_default: boolean;
    available: boolean;
}
export interface DepartureOptions {
    default_vehicle_id: string | null;
    preferred_passenger_id?: string | null;
    passengers: DeparturePassenger[];
    messes: { id: string; name: string }[];
    vehicles: {
        id: string;
        plate_number: string;
        brand: string;
        model: string;
        available: boolean;
        is_default?: boolean;
    }[];
}
export function departurePassengers(
    options: DepartureOptions,
    origin: 'AST' | 'MESS',
    mess: string,
): DeparturePassenger[] {
    return options.passengers.filter(
        (person) =>
            person.origin_type === origin && (origin === 'AST' || person.mess_location_id === mess),
    );
}
export function departureDefaults(options: DepartureOptions) {
    const person = preferredPassenger(options.passengers, options.preferred_passenger_id);
    return {
        origin: person?.origin_type ?? 'AST',
        mess: person?.mess_location_id ?? '',
        passenger: person?.id ?? '',
        vehicle:
            options.vehicles.find(
                (vehicle) => vehicle.id === options.default_vehicle_id && vehicle.available,
            )?.id ?? '',
    };
}
export function preferredPassenger(
    passengers: DeparturePassenger[],
    preferredId?: string | null,
): DeparturePassenger | undefined {
    return (
        passengers.find(
            (person) => person.id === preferredId && person.is_default && person.available,
        ) ?? passengers.find((person) => person.is_default && person.available)
    );
}
export function plannedDeparture(
    date: string,
    person: DeparturePassenger | undefined,
): string | null {
    if (!person?.pickup_time || (person.origin_type === 'AST' && person.outbound_minutes === null))
        return null;
    const time = new Date(`${date}T${person.pickup_time}:00+07:00`);
    if (!Number.isFinite(time.getTime())) return null;
    return new Date(
        time.getTime() - (person.origin_type === 'AST' ? person.outbound_minutes! * 60000 : 0),
    ).toISOString();
}
