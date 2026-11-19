import { HOME_SCENARIOS } from '@/mocks/home-scenarios';
import { TRIP_CASES } from '@/mocks/trip-demo';
import type { DriverDemoScenarioId } from '@/types/driver';

const KEY = 'ast-drivehub.demo-scenario.v1';
export const DEFAULT_SCENARIO: DriverDemoScenarioId = 'before-work';

export function restoreDemoScenario(): DriverDemoScenarioId {
    try {
        const saved: unknown = JSON.parse(localStorage.getItem(KEY) ?? 'null');
        if (
            typeof saved === 'object' &&
            saved !== null &&
            'version' in saved &&
            saved.version === 1 &&
            'id' in saved
        ) {
            return (
                [...HOME_SCENARIOS, ...TRIP_CASES].find((scenario) => scenario.id === saved.id)
                    ?.id ?? DEFAULT_SCENARIO
            );
        }
    } catch {
        /* Demo remains usable without persistent storage. */
    }
    return DEFAULT_SCENARIO;
}

export function saveDemoScenario(id: DriverDemoScenarioId): void {
    try {
        localStorage.setItem(KEY, JSON.stringify({ version: 1, id }));
    } catch {
        /* Keep the in-memory selection. */
    }
}

export function clearDemoScenario(): void {
    try {
        localStorage.removeItem(KEY);
    } catch {
        /* In-memory reset still applies. */
    }
}
