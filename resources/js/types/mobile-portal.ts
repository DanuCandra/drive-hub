import type { AccountProfile } from './api';

export interface DriverServiceNote {
    id: string;
    phase: 'departure' | 'return';
    body: string;
    created_at: string;
}

export interface PortalService {
    id: string;
    phase: 'departure' | 'return';
    service_date: string;
    user_name: string;
    driver_name: string;
    plate_number: string;
    origin_type: 'AST' | 'MESS';
    pickup_at: string | null;
    planned_departure_at?: string | null;
    drive_in_at: string | null;
    boarded_at: string | null;
    can_confirm_boarding?: boolean;
    can_confirm_dropoff?: boolean;
    notes?: DriverServiceNote[];
    can_add_note?: boolean;
    dropped_off_at: string | null;
}
export interface AttendanceEvidence {
    recorded_at: string;
    location_name: string | null;
    latitude: number;
    longitude: number;
    accuracy_meters: number;
    location_captured_at: string;
}
export interface PortalOverview {
    service_date: string;
    profile: AccountProfile;
    attendance: {
        id: string;
        service_date: string;
        status: 'open' | 'completed';
        clock_in_at: string | null;
        clock_out_at: string | null;
        clock_in_evidence?: AttendanceEvidence | null;
        clock_out_evidence?: AttendanceEvidence | null;
        start_at: string | null;
        end_at: string | null;
        duration_minutes: number | null;
        early_status: 'pending' | 'approved' | 'rejected' | 'cancelled' | null;
        can_start_return?: boolean;
        can_clock_out?: boolean;
    } | null;
    services: PortalService[];
    actions_available: false;
}
