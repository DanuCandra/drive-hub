import type { DriverDemoScenarioId } from './driver';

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
