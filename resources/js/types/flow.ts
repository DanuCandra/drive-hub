import type { AttendanceCommand, DemoLocation, DemoLocationId } from './attendance';
import type { DriverDemoScenarioId } from './driver';
import type { TripCommand, BusinessTripCommand } from './trip';
import type { FleetCommand } from './fleet';
import type { WorkEvidenceCommand } from './work-evidence';

export type FlowCommand =
    | (AttendanceCommand & { location?: DemoLocation | null })
    | TripCommand
    | BusinessTripCommand
    | FleetCommand
    | WorkEvidenceCommand;
export interface DemoFlowLog {
    version: 1;
    driverId: string;
    scenarioId: DriverDemoScenarioId;
    initialAsOf: string;
    asOf: string;
    locationId: DemoLocationId;
    events: FlowCommand[];
}
