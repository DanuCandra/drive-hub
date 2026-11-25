export type PrototypeRole = 'driver' | 'user' | 'ga' | 'it';
export type Origin = 'AST' | 'MESS';
export interface PrototypeAccount {
    id: string;
    login: string;
    name: string;
    role: PrototypeRole;
}
export interface StandardSnapshot {
    pickupAt: string;
    outboundMinutes: number;
    returnMinutes: number;
    version: string;
}
export interface Confirmation {
    id: string;
    type: 'BOARDED' | 'DROPPED_OFF';
    confirmedAt: string;
    actorId: string;
    locationStatus: 'simulated_unavailable';
}
export interface WorkTimes {
    startAt: string | null;
    endAt: string | null;
    durationMinutes: number | null;
}
export interface SessionRevision {
    id: string;
    actorId: string;
    at: string;
    reason: string;
    before: WorkTimes;
    after: WorkTimes;
}
export interface SessionNote {
    actorId: string;
    at: string;
    text: string;
    phase: 'departure' | 'return' | 'general';
}
export interface ReturnSelection {
    userId: string;
    destination?: Origin;
    selectedAt: string;
    standard: StandardSnapshot;
}
export interface WorkSession {
    id: string;
    serviceDate: string;
    driverId: string;
    userId: string;
    vehicleId: string;
    origin: Origin;
    selectedAt: string;
    standard: StandardSnapshot;
    returnSelections: ReturnSelection[];
    confirmations: Confirmation[];
    calculated: WorkTimes;
    revisions: SessionRevision[];
    notes: SessionNote[];
    reviews: { actorId: string; at: string; action: 'verified' | 'reopened'; reason: string }[];
}
export interface PrototypeData {
    version: 5;
    sessions: WorkSession[];
    requests?: ScheduleChangeRequest[];
}
export interface ScheduleChangeRequest {
    id: string;
    userId: string;
    serviceDate: string;
    targetTime: string;
    referencePickupTime: string;
    reason: string;
    createdAt: string;
    status: 'pending' | 'cancelled';
    cancelledAt?: string;
}
