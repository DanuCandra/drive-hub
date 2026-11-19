import type { AttendanceDetails } from './attendance';
import type { BusinessTripAssignment, TripWorkflow } from './trip';
import type { FleetVehicle, FleetEvent } from './fleet';
import type { WorkEvidence } from './work-evidence';

export interface Vehicle {
    id: string;
    code: string;
    plate: string;
    model: string;
}

export interface DriverProfile {
    id: string;
    nik: string;
    name: string;
    initials: string;
    role: 'driver';
    defaultVehicleId: string;
    location: { id: string; name: string };
    shift: { id: string; name: string; startsAt: string };
}

export interface DemoCredentials {
    nik: string;
    password: string;
}

export interface DriverOverview {
    driver: DriverProfile;
    vehicle: Vehicle;
    scenarioId: DriverDemoScenarioId;
    asOf: string;
    vehicleLocation: string;
    workSession: WorkSessionSnapshot | null;
    trips: TripSnapshot[];
    previousWorkSessions?: WorkSessionSnapshot[];
    businessTrip?: BusinessTripAssignment | null;
    previousBusinessTrips?: BusinessTripAssignment[];
    vehicleLocationNote?: string;
    fleet?: FleetVehicle[];
    fleetEvents?: FleetEvent[];
}

export type DriverDemoScenarioId =
    | 'before-work'
    | 'working'
    | 'awaiting-approval'
    | 'ready-to-drive'
    | 'on-trip'
    | 'day-complete'
    | 'trip-normal'
    | 'management-home'
    | 'business-trip'
    | 'security-assignment'
    | 'vehicle-pool'
    | 'vehicle-service';

export interface WorkSessionSnapshot {
    id: string;
    driverId: string;
    clockInAt: string;
    effectiveStartAt: string | null;
    clockOutAt: string | null;
    effectiveEndAt: string | null;
    review: 'pending' | 'verified';
    attendance?: AttendanceDetails;
    businessTripId?: string;
    workEvidence?: WorkEvidence[];
    endRequestedAt?: string;
    workEndLocation?: string;
}

export interface TripConfirmation {
    actor: string;
    at: string | null;
}

export interface TripSnapshot {
    id: string;
    driverId: string;
    kind: 'section-pickup' | 'inter-office' | 'management' | 'business';
    title: string;
    origin: string;
    destination: string;
    passenger: string;
    workType: 'Normal Duty' | 'Business Trip';
    createdAt: string;
    driveInAt: string | null;
    dropOffAt: string | null;
    completedAt: string | null;
    startConfirmations: TripConfirmation[];
    endConfirmation: TripConfirmation;
    workflow?: TripWorkflow;
}

export interface DriverDemoScenario {
    id: DriverDemoScenarioId;
    label: string;
    description: string;
    asOf: string;
    vehicleLocation: string;
    workSession: WorkSessionSnapshot | null;
    trips: TripSnapshot[];
}
