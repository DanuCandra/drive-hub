import {
    isAttendanceRules,
    isDemoLocationId,
    isTimestamp,
    recordClockIn,
    recordClockOut,
} from './attendance.ts';
import { applyTripCommand } from './trip-flow.ts';
import { applyBusinessTripCommand } from './business-trip.ts';
import { applyFleetCommand, syncTripFleet } from './fleet.ts';
import { applyWorkEvidence } from './work-evidence.ts';
import type { FlowCommand, DemoFlowLog } from '../types/flow';
import type { DemoLocation } from '../types/attendance';
import type { DriverOverview } from '../types/driver';

const object = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
export function isDemoLocation(value: unknown): value is DemoLocation {
    return (
        object(value) &&
        (value.id === 'inside' || value.id === 'outside') &&
        typeof value.name === 'string' &&
        value.name.length <= 200 &&
        value.method === 'demo' &&
        typeof value.latitude === 'number' &&
        Math.abs(value.latitude) <= 90 &&
        typeof value.longitude === 'number' &&
        Math.abs(value.longitude) <= 180 &&
        typeof value.accuracyMeters === 'number' &&
        Number.isFinite(value.accuracyMeters) &&
        value.accuracyMeters >= 0
    );
}

export function isFlowCommand(value: unknown): value is FlowCommand {
    if (!object(value) || !isTimestamp(value.at)) return false;
    if (value.location !== undefined && value.location !== null && !isDemoLocation(value.location))
        return false;
    if (value.type === 'clock-in')
        return (
            isDemoLocationId(value.locationId) &&
            typeof value.reason === 'string' &&
            isAttendanceRules(value.rules)
        );
    if (value.type === 'clock-out')
        return (
            isDemoLocationId(value.locationId) &&
            (value.reason === undefined || typeof value.reason === 'string')
        );
    if (
        [
            'vehicle-use',
            'vehicle-standby',
            'vehicle-activity',
            'vehicle-activity-end',
            'vehicle-ready',
            'vehicle-unavailable',
        ].includes(String(value.type))
    )
        return (
            typeof value.vehicleId === 'string' &&
            typeof value.value === 'string' &&
            (value.standbyLocation === undefined || typeof value.standbyLocation === 'string')
        );
    if (value.type === 'work-request-end' || value.type === 'work-confirm-end')
        return (
            typeof value.sessionId === 'string' &&
            typeof value.actor === 'string' &&
            (value.role === 'Security' || value.role === 'Passenger') &&
            (value.location === null || isDemoLocation(value.location))
        );
    if (value.type === 'business-complete') return typeof value.id === 'string';
    if (value.type === 'business-create') {
        const input = value.input;
        return (
            typeof value.id === 'string' &&
            object(input) &&
            ['title', 'origin', 'destination', 'startsOn', 'endsOn', 'vehicleId', 'notes'].every(
                (key) => typeof input[key] === 'string',
            )
        );
    }
    if (typeof value.id !== 'string' || value.location === undefined) return false;
    if (value.type === 'trip-visit') return typeof value.description === 'string';
    if (value.type === 'trip-finish') return true;
    if (value.type === 'trip-create') {
        const input = value.input;
        return (
            (value.source === 'driver' || value.source === 'security') &&
            object(input) &&
            (input.protocol === undefined || input.protocol === 'simple-v2') &&
            (input.purpose === undefined || typeof input.purpose === 'string') &&
            (input.returnRequired === undefined || typeof input.returnRequired === 'boolean') &&
            (input.passengerRole === undefined ||
                ['guest', 'management', 'none'].includes(String(input.passengerRole))) &&
            [
                'kind',
                'vehicleId',
                'origin',
                'destination',
                'passenger',
                'finalLocation',
                'notes',
            ].every((key) => typeof input[key] === 'string')
        );
    }
    if (value.type === 'trip-confirm')
        return [
            'start-security',
            'start-guest',
            'start-management',
            'guest-drop',
            'end-security',
            'end-management',
            'management-drop',
        ].includes(String(value.action));
    if (value.type === 'trip-drive-in') return true;
    if (value.type === 'trip-change-final')
        return typeof value.finalLocation === 'string' && typeof value.reason === 'string';
    if (value.type === 'trip-exception-start') return typeof value.reason === 'string';
    return (
        value.type === 'trip-exception-end' &&
        typeof value.reason === 'string' &&
        typeof value.finalLocation === 'string'
    );
}

export function applyFlowCommand(
    overview: DriverOverview,
    command: FlowCommand,
    fallbackLocations: readonly DemoLocation[] = [],
): DriverOverview {
    if (!isFlowCommand(command)) throw new Error('Aksi demo tidak valid.');
    if (
        command.type === 'vehicle-use' ||
        command.type === 'vehicle-standby' ||
        command.type === 'vehicle-activity' ||
        command.type === 'vehicle-activity-end' ||
        command.type === 'vehicle-ready' ||
        command.type === 'vehicle-unavailable'
    )
        return applyFleetCommand(overview, command);
    if (command.type === 'work-request-end' || command.type === 'work-confirm-end')
        return applyWorkEvidence(overview, command);
    if (command.type === 'clock-in' || command.type === 'clock-out') {
        const location =
            command.location === undefined
                ? (fallbackLocations.find((item) => item.id === command.locationId) ?? null)
                : command.location;
        return command.type === 'clock-in'
            ? recordClockIn(overview, command.at, command.rules, location, command.reason)
            : recordClockOut(overview, command.at, location, command.reason ?? '');
    }
    if (command.type === 'business-create' || command.type === 'business-complete')
        return applyBusinessTripCommand(overview, command);
    return syncTripFleet(overview, applyTripCommand(overview, command));
}

export function replayFlowLog(
    base: DriverOverview,
    saved: unknown,
    fallbackLocations: readonly DemoLocation[] = [],
): { overview: DriverOverview; log: DemoFlowLog } | null {
    try {
        if (
            !object(saved) ||
            saved.version !== 1 ||
            saved.driverId !== base.driver.id ||
            saved.scenarioId !== base.scenarioId ||
            !isTimestamp(saved.initialAsOf) ||
            !isTimestamp(saved.asOf) ||
            !isDemoLocationId(saved.locationId) ||
            !Array.isArray(saved.events) ||
            saved.events.length > 500
        )
            return null;
        if (
            (base.workSession || base.trips.length || base.previousWorkSessions?.length) &&
            Date.parse(saved.initialAsOf) < Date.parse(base.asOf)
        )
            return null;
        let result = { ...base, asOf: saved.initialAsOf };
        for (const event of saved.events) {
            if (!isFlowCommand(event)) return null;
            result = applyFlowCommand(result, event, fallbackLocations);
        }
        if (Date.parse(saved.asOf) < Date.parse(result.asOf)) return null;
        return { overview: { ...result, asOf: saved.asOf }, log: saved as unknown as DemoFlowLog };
    } catch {
        return null;
    }
}
