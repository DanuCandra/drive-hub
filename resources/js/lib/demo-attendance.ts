import { replayAttendanceLog } from '@/lib/attendance';
import { DEMO_LOCATIONS } from '@/mocks/attendance-demo';
import type { DemoAttendanceLog } from '@/types/attendance';
import type { DriverOverview } from '@/types/driver';

const KEY = 'ast-drivehub.demo-attendance.v1';

export function restoreDemoAttendance(base: DriverOverview) {
    try {
        return replayAttendanceLog(
            base,
            JSON.parse(localStorage.getItem(KEY) ?? 'null'),
            DEMO_LOCATIONS,
        );
    } catch {
        return null;
    }
}

export function saveDemoAttendance(log: DemoAttendanceLog): boolean {
    try {
        localStorage.setItem(KEY, JSON.stringify(log));
        return true;
    } catch {
        return false;
    }
}

export function clearDemoAttendance(): void {
    try {
        localStorage.removeItem(KEY);
    } catch {
        /* Reset still clears in-memory data. */
    }
}
