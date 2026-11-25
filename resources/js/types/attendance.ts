import type { DriverDemoScenarioId } from './driver';
import type { ApiId, ApiTimestamp, ServiceOrigin, ServicePhase } from './api';

export type { ServiceOrigin, ServicePhase } from './api';

export interface AttendanceTimes {
    start_at: ApiTimestamp | null;
    end_at: ApiTimestamp | null;
    duration_seconds: number | null;
    duration_minutes: number | null;
}

export interface AttendanceConfirmation {
    id: ApiId;
    type: 'BOARDED' | 'DROPPED_OFF';
    confirmed_at: ApiTimestamp;
    received_at: ApiTimestamp;
    location: {
        status: string;
        latitude: string | null;
        longitude: string | null;
        accuracy_meters: string | null;
        captured_at: ApiTimestamp | null;
    };
}

export interface AttendanceService {
    id: ApiId;
    work_session_id: ApiId;
    service_date: string;
    lock_version: number;
    phase: ServicePhase;
    passenger: { id: ApiId; name: string };
    driver: { id: ApiId; name: string };
    vehicle: { id: ApiId; plate_number: string };
    origin_type: ServiceOrigin | null;
    destination_type: ServiceOrigin | null;
    selected_at: ApiTimestamp;
    standard: {
        id: ApiId | null;
        version: number | null;
        pickup_at: ApiTimestamp | null;
        outbound_minutes: number | null;
        return_minutes: number | null;
    };
    confirmation_type: 'BOARDED' | 'DROPPED_OFF';
    confirmation: AttendanceConfirmation | null;
    confirmation_state?: 'confirmed' | 'closed' | 'pending' | 'waiting_departure';
    can_confirm: boolean;
}

export interface AttendanceSession {
    id: ApiId;
    driver: { id: ApiId; name: string };
    service_date: string;
    timezone: string;
    status: 'pending_departure' | 'active' | 'completed';
    review_status: 'unreviewed' | 'needs_review' | 'verified';
    formula_version: string;
    lock_version: number;
    return_available: boolean;
    missing_confirmations: { departure: boolean; return: boolean };
    calculated: AttendanceTimes;
    recognized: AttendanceTimes;
    services: AttendanceService[];
    notes: {
        id: ApiId;
        author_user_id: ApiId;
        phase: ServicePhase | 'general';
        body: string;
        created_at: ApiTimestamp;
    }[];
    revisions: {
        id: ApiId;
        number: number;
        revised_by_user_id: ApiId;
        before: AttendanceTimes;
        after: AttendanceTimes;
        reason: string;
        evidence: {
            changed_fields: string[];
            authorize_departure: boolean;
            description: string | null;
        } | null;
        revised_at: ApiTimestamp;
    }[];
    reviews: {
        id: ApiId;
        reviewed_by_user_id: ApiId;
        action: 'verified' | 'reopened' | 'commented' | 'exceptional_start_authorized';
        previous_status: string;
        new_status: string;
        reason: string;
        reviewed_at: ApiTimestamp;
    }[];
}

export interface DriverPassenger {
    id: ApiId;
    name: string;
    group: ServiceOrigin;
    standard: {
        id: ApiId;
        version: number;
        pickup_at: ApiTimestamp;
        outbound_minutes: number | null;
        return_minutes: number | null;
    } | null;
    standard_ambiguous: boolean;
}

export interface DriverVehicle {
    id: ApiId;
    name: string;
    plate_number: string;
}

export interface DriverContext {
    server_time: ApiTimestamp;
    service_date: string;
    driver: {
        id: ApiId;
        name: string;
        nik: string;
        default_origin_type: ServiceOrigin | null;
        default_return_destination_type: ServiceOrigin | null;
        default_passenger_id: ApiId | null;
        default_vehicle_id: ApiId | null;
    };
    current_session: AttendanceSession | null;
    passengers: DriverPassenger[];
    vehicles: DriverVehicle[];
}

export interface AttendanceHistoryMeta {
    current_page: number;
    last_page: number;
    total: number;
}

export interface AttendanceHistoryPage {
    data: AttendanceSession[];
    meta: AttendanceHistoryMeta;
}

export interface AttendanceHistoryFilters {
    month?: string;
    status?: 'pending' | 'completed' | 'needs_review' | '';
}

export interface ServiceSelection {
    passenger_id: ApiId;
    vehicle_id: ApiId;
    origin_type?: ServiceOrigin | '';
    destination_type?: ServiceOrigin | '';
    lock_version?: number;
}

export interface ServiceSelectionForm {
    passenger_id: ApiId | '';
    vehicle_id: ApiId | '';
    origin_type: ServiceOrigin | '';
    destination_type: ServiceOrigin | '';
}

export type DemoLocationId = 'inside' | 'outside' | 'unavailable' | 'ast-2';

export interface DemoLocation {
    id: 'inside' | 'outside';
    name: string;
    latitude: number;
    longitude: number;
    accuracyMeters: number;
    method: 'demo';
}

export interface AttendanceRules {
    shiftStartsAt: string;
    earlyWindowMinutes: number;
    allowOutsideRadius?: boolean;
    additionalGeofences?: AttendanceRules['geofence'][];
    geofence: {
        id: string;
        name: string;
        latitude: number;
        longitude: number;
        radiusMeters: number;
    };
}

export interface AttendanceDetails {
    kind: 'normal' | 'early-exception' | 'outside-exception' | 'snapshot' | 'business-trip';
    reason: string | null;
    rules: AttendanceRules | null;
    clockInLocation: DemoLocation | null;
    clockOutLocation: DemoLocation | null;
    clockInOutside?: boolean;
    clockOutOutside?: boolean;
    clockOutReason?: string | null;
}

export type AttendanceCommand =
    | {
          type: 'clock-in';
          at: string;
          locationId: DemoLocationId;
          reason: string;
          rules: AttendanceRules;
      }
    | { type: 'clock-out'; at: string; locationId: DemoLocationId; reason?: string };

export interface DemoAttendanceLog {
    version: 1;
    driverId: string;
    scenarioId: DriverDemoScenarioId;
    initialAsOf: string;
    asOf: string;
    locationId: DemoLocationId;
    events: AttendanceCommand[];
}

export interface AttendanceActionInput {
    at: string;
    locationId: DemoLocationId;
    reason?: string;
}
