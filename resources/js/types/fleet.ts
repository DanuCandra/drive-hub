import type { Vehicle } from './driver';

export interface FleetVehicle extends Vehicle {
    defaultDriverId: string;
    defaultDriverName: string;
    usedById: string | null;
    usedByName: string | null;
    status: 'available' | 'held' | 'unavailable';
    standbyLocation: string;
    activity: string;
    activityStartedAt?: string | null;
    updatedAt: string;
}
export interface FleetEvent {
    workSessionId?: string;
    at: string;
    vehicleId: string;
    actor: string;
    label: string;
    detail: string;
    previousValue?: string;
    value?: string;
    durationMinutes?: number;
}
export type FleetAction =
    | 'vehicle-use'
    | 'vehicle-standby'
    | 'vehicle-activity'
    | 'vehicle-activity-end'
    | 'vehicle-ready'
    | 'vehicle-unavailable';
export type FleetCommand = {
    [K in FleetAction]: {
        type: K;
        at: string;
        vehicleId: string;
        value: string;
        standbyLocation?: string;
    };
}[FleetAction];
