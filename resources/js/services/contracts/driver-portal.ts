import type {
    DemoCredentials,
    DriverDemoScenarioId,
    DriverOverview,
    DriverProfile,
} from '@/types/driver';
import type { FlowCommand } from '@/types/flow';

export interface DriverAuthService {
    signIn(credentials: DemoCredentials): Promise<DriverProfile>;
    resolveDriver(driverId: string): DriverProfile | null;
}

export interface DriverPortalService {
    getOverview(driverId: string, scenarioId: DriverDemoScenarioId): Promise<DriverOverview>;
    executeCommand(overview: DriverOverview, command: FlowCommand): Promise<DriverOverview>;
}
