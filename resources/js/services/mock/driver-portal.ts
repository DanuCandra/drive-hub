import { DEMO_CREDENTIALS, DEMO_DRIVER, DEMO_VEHICLES } from '@/mocks/driver-demo';
import type { DriverAuthService, DriverPortalService } from '@/services/contracts/driver-portal';
import { findHomeScenario } from '@/mocks/home-scenarios';
import { buildTripCase } from '@/mocks/trip-demo';
import { applyFlowCommand } from '@/lib/flow-log';
import { prepareOperationalDemo } from '@/mocks/fleet-demo';

const delay = (milliseconds: number): Promise<void> =>
    new Promise((resolve) => window.setTimeout(resolve, milliseconds));

export const mockDriverAuth: DriverAuthService = {
    async signIn(credentials) {
        await delay(350);

        if (
            credentials.nik.trim().toUpperCase() !== DEMO_CREDENTIALS.nik ||
            credentials.password !== DEMO_CREDENTIALS.password
        ) {
            throw new Error('NIK atau kata sandi demo tidak sesuai.');
        }

        return structuredClone(DEMO_DRIVER);
    },
    resolveDriver(driverId) {
        return driverId === DEMO_DRIVER.id ? structuredClone(DEMO_DRIVER) : null;
    },
};

export const mockDriverPortal: DriverPortalService = {
    async executeCommand(overview, command) {
        await delay(250);
        return applyFlowCommand(overview, command);
    },
    async getOverview(driverId, scenarioId) {
        await delay(220);
        const driver = mockDriverAuth.resolveDriver(driverId);
        const vehicle = DEMO_VEHICLES.find((item) => item.id === driver?.defaultVehicleId);

        if (!driver || !vehicle) {
            throw new Error('Data sopir demo belum tersedia.');
        }

        const scenario = structuredClone(findHomeScenario(scenarioId));
        return prepareOperationalDemo(
            buildTripCase(
                {
                    driver,
                    vehicle: structuredClone(vehicle),
                    scenarioId: scenario.id,
                    asOf: scenario.asOf,
                    vehicleLocation: scenario.vehicleLocation,
                    workSession:
                        scenario.workSession?.driverId === driverId ? scenario.workSession : null,
                    trips: scenario.trips.filter((trip) => trip.driverId === driverId),
                },
                scenarioId,
            ),
        );
    },
};
