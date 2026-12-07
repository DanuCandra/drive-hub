export type ApiId = string;
export type ApiTimestamp = string;
export type AccountRole = 'driver' | 'user' | 'ga' | 'it' | 'security';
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
        }[];
    } | null;
    passenger: {
        id: ApiId;
        default_driver: {
            id: ApiId;
            nik: string;
            name: string;
            default_vehicle: AccountProfileVehicle | null;
        } | null;
    } | null;
}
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
