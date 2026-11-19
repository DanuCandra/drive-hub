import { replayFlowLog } from './flow-log';
import { restoreDemoAttendance, clearDemoAttendance } from './demo-attendance';
import { locationFor } from '@/mocks/attendance-demo';
import type { DriverOverview } from '@/types/driver';
import type { DemoFlowLog } from '@/types/flow';

const KEY = 'ast-drivehub.demo-flow.v1';

export function restoreDemoFlow(base: DriverOverview) {
    try {
        const saved = localStorage.getItem(KEY);
        if (saved !== null)
            return replayFlowLog(base, JSON.parse(saved), [
                locationFor('inside', base)!,
                locationFor('outside', base)!,
            ]);
        const legacy = restoreDemoAttendance(base);
        return legacy ? { overview: legacy.overview, log: { ...legacy.log } as DemoFlowLog } : null;
    } catch {
        return null;
    }
}

export function saveDemoFlow(log: DemoFlowLog): boolean {
    try {
        localStorage.setItem(KEY, JSON.stringify(log));
        clearDemoAttendance();
        return true;
    } catch {
        return false;
    }
}

export function clearDemoFlow(): void {
    try {
        localStorage.removeItem(KEY);
    } catch {
        /* In-memory reset still works. */
    }
    clearDemoAttendance();
}
