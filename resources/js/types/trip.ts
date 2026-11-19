import type { DemoLocation } from './attendance';
import type { Vehicle } from './driver';

export interface BusinessTripAssignment {
    id: string;
    driverId: string;
    vehicleId: string;
    title: string;
    origin: string;
    destination: string;
    startsOn: string;
    endsOn: string;
    status: 'active' | 'completed';
    createdAt?: string;
    createdBy?: string;
    completedAt?: string;
    notes?: string;
}

export type TripKind = 'section-pickup' | 'inter-office' | 'management' | 'business';
export type TripConfirmationAction =
    | 'start-security'
    | 'start-guest'
    | 'start-management'
    | 'guest-drop'
    | 'end-security'
    | 'end-management'
    | 'management-drop';
// Stops at the visit are distinct from the final Management confirmation.
export type TripEventType =
    | 'created'
    | 'drive-in'
    | TripConfirmationAction
    | 'management-drop'
    | 'exception-start'
    | 'exception-end'
    | 'final-location-changed'
    | 'visit'
    | 'end-driver';

export interface TripEvent {
    id: string;
    type: TripEventType;
    at: string;
    actor: string;
    role: 'Driver' | 'Security' | 'Guest' | 'Management';
    location: DemoLocation | null;
    reason?: string;
    previousValue?: string;
    value?: string;
}

export interface TripWorkflow {
    workSessionId: string;
    vehicle: Vehicle;
    source: 'driver' | 'security';
    finalLocation: string;
    notes: string;
    businessTripId: string | null;
    events: TripEvent[];
    review: 'pending' | 'pending-ga';
    initialFinalLocation?: string;
    startRoles?: ('security' | 'guest' | 'management')[];
    passengerRole?: 'guest' | 'management' | 'none';
    purpose?: string;
    returnRequired?: boolean;
    protocol?: 'simple-v2';
}

export interface CreateTripInput {
    protocol?: 'simple-v2';
    returnRequired?: boolean;
    passengerRole?: 'guest' | 'management' | 'none';
    purpose?: string;
    kind: TripKind;
    vehicleId: string;
    origin: string;
    destination: string;
    passenger: string;
    finalLocation: string;
    notes: string;
}

export type TripCommand =
    | {
          type: 'trip-visit';
          id: string;
          at: string;
          location: DemoLocation | null;
          description: string;
      }
    | { type: 'trip-finish'; id: string; at: string; location: DemoLocation | null }
    | {
          type: 'trip-change-final';
          id: string;
          at: string;
          finalLocation: string;
          reason: string;
          location: DemoLocation | null;
      }
    | {
          type: 'trip-create';
          id: string;
          at: string;
          input: CreateTripInput;
          source: 'driver' | 'security';
          location: DemoLocation | null;
      }
    | {
          type: 'trip-confirm';
          id: string;
          at: string;
          action: TripConfirmationAction;
          location: DemoLocation | null;
      }
    | { type: 'trip-drive-in'; id: string; at: string; location: DemoLocation | null }
    | {
          type: 'trip-exception-start';
          id: string;
          at: string;
          location: DemoLocation | null;
          reason: string;
      }
    | {
          type: 'trip-exception-end';
          id: string;
          at: string;
          location: DemoLocation | null;
          reason: string;
          finalLocation: string;
      };

export interface CreateBusinessTripInput {
    title: string;
    origin: string;
    destination: string;
    startsOn: string;
    endsOn: string;
    vehicleId: string;
    notes: string;
}
export type BusinessTripCommand =
    | { type: 'business-create'; id: string; at: string; input: CreateBusinessTripInput }
    | { type: 'business-complete'; id: string; at: string };
