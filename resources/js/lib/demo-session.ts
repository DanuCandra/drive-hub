import { driverAuth } from '@/services';
import type { DriverProfile } from '@/types/driver';

const SESSION_KEY = 'ast-drivehub.demo-session.v1';

export function restoreDemoSession(): DriverProfile | null {
    try {
        const saved: unknown = JSON.parse(localStorage.getItem(SESSION_KEY) ?? 'null');

        if (
            typeof saved === 'object' &&
            saved !== null &&
            'version' in saved &&
            saved.version === 1 &&
            'driverId' in saved &&
            typeof saved.driverId === 'string'
        ) {
            return driverAuth.resolveDriver(saved.driverId);
        }
    } catch {
        return null;
    }

    return null;
}

export function persistDemoSession(driverId: string): boolean {
    try {
        localStorage.setItem(SESSION_KEY, JSON.stringify({ version: 1, driverId }));
        return true;
    } catch {
        return false;
    }
}

export function removeDemoSession(): void {
    try {
        localStorage.removeItem(SESSION_KEY);
    } catch {
        // In-memory logout still works when browser storage is unavailable.
    }
}
