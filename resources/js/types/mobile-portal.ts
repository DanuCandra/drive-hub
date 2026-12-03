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
    boarding_exception_approved_at?: string | null;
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
export interface PortalHistoryService {
    id: string;
    phase: 'departure' | 'return';
    driver_name: string;
    user_name: string;
    vehicle_model: string;
    plate_number: string;
    drive_in_at: string | null;
    confirmed_at: string | null;
    boarding_approved_at: string | null;
}

export interface PortalHistoryAttendance {
    start_at: string | null;
    end_at: string | null;
    duration_minutes: number | null;
    clock_in_location: string | null;
    clock_out_location: string | null;
    early_status: 'pending' | 'approved' | 'rejected' | 'cancelled' | null;
    correction: { previous_start_at: string | null; previous_end_at: string | null } | null;
}

export interface PortalHistoryDay {
    day: string;
    attendance: PortalHistoryAttendance | null;
    services: PortalHistoryService[];
}

export interface PortalHistory {
    days: PortalHistoryDay[];
    page_count: number;
    total_work_days: number | null;
    total_minutes: number | null;
}
