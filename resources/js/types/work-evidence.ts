import type { DemoLocation } from './attendance';

export interface WorkEvidence {
    at: string;
    role: 'Security' | 'Passenger';
    actor: string;
    kind: 'departure' | 'arrival' | 'session-end';
    location: DemoLocation | null;
    tripId?: string;
}
type WorkEvidenceAction = 'work-request-end' | 'work-confirm-end';
export type WorkEvidenceCommand = {
    [K in WorkEvidenceAction]: {
        type: K;
        at: string;
        sessionId: string;
        actor: string;
        role: 'Security' | 'Passenger';
        location: DemoLocation | null;
    };
}[WorkEvidenceAction];
