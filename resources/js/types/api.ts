export type ApiId = string;
export type ApiTimestamp = string;
export type AccountRole = 'driver' | 'user' | 'ga' | 'it';
export interface AuthAccount {
    id: ApiId;
    nik: string;
    name: string;
    role: AccountRole;
    is_active: boolean;
    must_change_password: boolean;
}

export interface AccountProfileVehicle {
    id: ApiId;
    plate_number: string;
    brand: string;
    model: string;
}

export interface AccountProfile {
    role: AccountRole;
    driver: {
        id: ApiId;
        default_vehicle: AccountProfileVehicle | null;
        default_passengers: {
            id: ApiId;
            nik: string;
            name: string;
            origin_type: 'AST' | 'MESS';
            mess_name: string | null;
        }[];
    } | null;
    passenger: {
        id: ApiId;
        origin_type: 'AST' | 'MESS';
        pickup_time: string | null;
        mess: { id: ApiId; name: string } | null;
        default_driver: {
            id: ApiId;
            nik: string;
            name: string;
            default_vehicle: AccountProfileVehicle | null;
        } | null;
    } | null;
}
export type ServiceOrigin = 'AST' | 'MESS';
export type ServicePhase = 'departure' | 'return';

export interface ApiResponse<T> {
    data: T;
}

export interface ApiValidationError {
    message: string;
    errors: Record<string, string[]>;
}

export interface ApiStatus {
    application: 'AST DriveHub';
    api_version: 'v1';
    server_time: ApiTimestamp;
    service_timezone: 'Asia/Jakarta';
    sync_protocol_version: 1;
}

export type SyncEventType =
    | 'service.departure_selected'
    | 'service.return_selected'
    | 'service.note_added'
    | 'service.user_boarded'
    | 'service.user_dropped_off';

export interface SyncLocation {
    status: 'available' | 'unavailable' | 'permission_denied' | 'timeout' | 'unsupported';
    latitude?: number | null;
    longitude?: number | null;
    accuracy_meters?: number | null;
    captured_at?: ApiTimestamp | null;
}

export interface SyncPayloads {
    'service.departure_selected': {
        passenger_id: ApiId;
        vehicle_id: ApiId;
        origin_type: ServiceOrigin;
    };
    'service.return_selected': {
        passenger_id: ApiId;
        vehicle_id: ApiId;
        destination_type: ServiceOrigin;
    };
    'service.note_added': { phase: ServicePhase; body: string };
    'service.user_boarded': { work_session_service_id: ApiId; location: SyncLocation };
    'service.user_dropped_off': { work_session_service_id: ApiId; location: SyncLocation };
}

export type SyncEventInput = {
    [T in SyncEventType]: {
        client_event_id: string;
        client_session_id: string;
        work_session_id?: ApiId | null;
        event_type: T;
        /** Device-reported time; it is not an accepted attendance timestamp. */
        client_recorded_at: ApiTimestamp;
        recorded_offline: boolean;
        depends_on_event_id?: string | null;
        base_version?: number | null;
        payload: SyncPayloads[T];
    };
}[SyncEventType];

export interface SyncBatchInput {
    protocol_version: 1;
    /** Installation identifier only; identity comes from server authentication. */
    device_id: string;
    events: SyncEventInput[];
}

export type SyncServerStatus =
    'received' | 'pending_dependency' | 'applied' | 'needs_review' | 'rejected';

/** Future ingestion response contract. No business sync POST endpoint is active in Stage 2. */
export interface SyncEventReceipt {
    client_event_id: string;
    status: SyncServerStatus;
    received_at: ApiTimestamp;
    processed_at: ApiTimestamp | null;
    work_session_id: ApiId | null;
    rejection_code: string | null;
}

export type LocalQueueStatus = 'pending' | 'syncing' | 'received' | 'needs_login' | 'conflict';

/** Queue storage/worker implementation belongs to the Driver/User integration stages. */
export interface LocalQueuedEvent {
    owner_account_id: ApiId;
    device_id: string;
    event: SyncEventInput;
    status: LocalQueueStatus;
    attempts: number;
    last_attempt_at: ApiTimestamp | null;
    receipt: SyncEventReceipt | null;
}
