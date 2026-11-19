import { ref, toRaw } from 'vue';
import { defineStore } from 'pinia';
import { driverPortal } from '@/services';
import type { DriverOverview, DriverDemoScenarioId } from '@/types/driver';
import type { DemoLocationId } from '@/types/attendance';
import type { DemoFlowLog, FlowCommand } from '@/types/flow';
import type {
    CreateTripInput,
    TripConfirmationAction,
    CreateBusinessTripInput,
} from '@/types/trip';
import {
    DEFAULT_SCENARIO,
    clearDemoScenario,
    restoreDemoScenario,
    saveDemoScenario,
} from '@/lib/demo-scenario';
import { clearDemoFlow, restoreDemoFlow, saveDemoFlow } from '@/lib/demo-flow';
import { isTimestamp } from '@/lib/attendance';
import { nextTripId, plannedFinal } from '@/lib/trip-flow';
import { ATTENDANCE_PRESETS, demoAttendanceRules, locationFor } from '@/mocks/attendance-demo';
import { TRIP_CASES, demoEventLocation } from '@/mocks/trip-demo';
import type { FleetAction } from '@/types/fleet';
import { expectedEndRole } from '@/lib/work-evidence';

export const useDriverPortalStore = defineStore('driver-portal', () => {
    const overview = ref<DriverOverview | null>(null);
    const state = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
    const scenarioId = ref(restoreDemoScenario());
    const locationId = ref<DemoLocationId>('inside');
    const saving = ref(false);
    const isAttendancePersistent = ref(true);
    let requestVersion = 0;
    let pendingKey: string | null = null;
    let flowLog: DemoFlowLog | null = null;

    function initialLog(base: DriverOverview): DemoFlowLog {
        return {
            version: 1,
            driverId: base.driver.id,
            scenarioId: base.scenarioId,
            initialAsOf: base.asOf,
            asOf: base.asOf,
            locationId: locationId.value,
            events: [],
        };
    }
    function persist(log: DemoFlowLog): void {
        flowLog = log;
        isAttendancePersistent.value = saveDemoFlow(log);
    }
    function readyOverview(): DriverOverview {
        if (!overview.value || state.value !== 'ready') throw new Error('Tunggu data demo siap.');
        return overview.value;
    }

    async function load(driverId: string, force = false): Promise<void> {
        const key = `${driverId}:${scenarioId.value}`;
        if (
            !force &&
            state.value === 'ready' &&
            overview.value?.driver.id === driverId &&
            overview.value.scenarioId === scenarioId.value
        )
            return;
        if (!force && state.value === 'loading' && pendingKey === key) return;
        const version = ++requestVersion;
        pendingKey = key;
        state.value = 'loading';
        try {
            const result = await driverPortal.getOverview(driverId, scenarioId.value);
            if (version !== requestVersion) return;
            const restored = restoreDemoFlow(result);
            flowLog = restored?.log ?? null;
            overview.value = restored?.overview ?? result;
            locationId.value =
                restored?.log.locationId ?? (result.businessTrip ? 'outside' : 'inside');
            state.value = 'ready';
        } catch {
            if (version === requestVersion) state.value = 'error';
        } finally {
            if (version === requestVersion) pendingKey = null;
        }
    }

    async function selectScenario(id: DriverDemoScenarioId, driverId: string): Promise<void> {
        if (saving.value) throw new Error('Tunggu pencatatan selesai.');
        scenarioId.value = id;
        saveDemoScenario(id);
        flowLog = null;
        clearDemoFlow();
        await load(driverId, true);
    }

    function applyDemoContext(at: string, location: DemoLocationId): void {
        const base = readyOverview();
        if (saving.value) throw new Error('Tunggu pencatatan selesai.');
        if (!isTimestamp(at)) throw new Error('Waktu demo tidak valid.');
        if (Date.parse(at) < Date.parse(base.asOf))
            throw new Error('Waktu tidak boleh mundur. Mulai kasus baru untuk mengulang.');
        const log = flowLog ?? initialLog(base);
        base.asOf = at;
        locationId.value = location;
        persist({ ...log, asOf: at, locationId: location });
    }

    async function startAttendanceCase(id: string, driverId: string): Promise<boolean> {
        const preset = ATTENDANCE_PRESETS.find((item) => item.id === id);
        if (!preset) throw new Error('Kasus absensi tidak tersedia.');
        const expected = requestVersion + 1;
        await selectScenario('before-work', driverId);
        if (
            requestVersion !== expected ||
            state.value !== 'ready' ||
            !overview.value ||
            overview.value.driver.id !== driverId
        )
            return false;
        overview.value.asOf = preset.at;
        locationId.value = preset.locationId;
        persist(initialLog(overview.value));
        return true;
    }

    async function startTripCase(id: string, driverId: string): Promise<boolean> {
        const preset = TRIP_CASES.find((item) => item.id === id);
        if (!preset) throw new Error('Kasus Trip tidak tersedia.');
        const expected = requestVersion + 1;
        await selectScenario(preset.id, driverId);
        return requestVersion === expected && state.value === 'ready';
    }

    async function perform(command: FlowCommand): Promise<boolean> {
        const base = readyOverview();
        if (saving.value) return false;
        if ((flowLog?.events.length ?? 0) >= 500)
            throw new Error('Data demo penuh. Mulai kasus baru.');
        const snapshot = structuredClone(toRaw(base));
        const version = ++requestVersion;
        saving.value = true;
        try {
            const result = await driverPortal.executeCommand(snapshot, command);
            if (version !== requestVersion) return false;
            const log = flowLog ?? initialLog(snapshot);
            overview.value = result;
            persist({
                ...log,
                asOf: result.asOf,
                locationId: locationId.value,
                events: [...log.events, command],
            });
            return true;
        } catch (error) {
            if (version === requestVersion) throw error;
            return false;
        } finally {
            if (version === requestVersion) saving.value = false;
        }
    }

    function recordAttendance(type: 'clock-in' | 'clock-out', reason = ''): Promise<boolean> {
        const base = readyOverview();
        const common = {
            at: base.asOf,
            locationId: locationId.value,
            location: locationFor(locationId.value, base),
        };
        return perform(
            type === 'clock-in'
                ? { ...common, type, reason: reason.trim(), rules: demoAttendanceRules(base) }
                : { ...common, type, reason: reason.trim() },
        );
    }

    async function createTrip(
        input: CreateTripInput,
        source: 'driver' | 'security' = 'driver',
    ): Promise<string | null> {
        const base = readyOverview();
        const id = nextTripId(base);
        const result = await perform({
            type: 'trip-create',
            id,
            at: base.asOf,
            input: { ...input },
            source,
            location: locationFor(locationId.value, base),
        });
        return result ? id : null;
    }

    function confirmTrip(id: string, action: TripConfirmationAction): Promise<boolean> {
        const base = readyOverview();
        const trip = base.trips.find((item) => item.id === id);
        if (!trip) throw new Error('Trip tidak ditemukan.');
        const finalLocation = plannedFinal(trip);
        const place = action.startsWith('start-')
            ? trip.origin
            : action === 'end-security' || action === 'end-management'
              ? finalLocation
              : trip.destination;
        return perform({
            type: 'trip-confirm',
            id,
            at: base.asOf,
            action,
            location: demoEventLocation(place),
        });
    }

    function driveIn(id: string): Promise<boolean> {
        const base = readyOverview();
        return perform({
            type: 'trip-drive-in',
            id,
            at: base.asOf,
            location: locationFor(locationId.value, base),
        });
    }
    function tripException(
        id: string,
        step: 'start' | 'end',
        reason: string,
        finalLocation: string,
    ): Promise<boolean> {
        const base = readyOverview();
        const common = { id, at: base.asOf, location: locationFor(locationId.value, base), reason };
        return perform(
            step === 'start'
                ? { ...common, type: 'trip-exception-start' }
                : {
                      ...common,
                      type: 'trip-exception-end',
                      finalLocation,
                      location: demoEventLocation(finalLocation),
                  },
        );
    }

    function reset(): void {
        requestVersion++;
        overview.value = null;
        state.value = 'idle';
        pendingKey = null;
        saving.value = false;
        scenarioId.value = DEFAULT_SCENARIO;
        locationId.value = 'inside';
        flowLog = null;
        isAttendancePersistent.value = true;
        clearDemoScenario();
        clearDemoFlow();
    }
    function changeTripFinal(id: string, finalLocation: string, reason: string): Promise<boolean> {
        const base = readyOverview();
        return perform({
            type: 'trip-change-final',
            id,
            at: base.asOf,
            finalLocation,
            reason,
            location: locationFor(locationId.value, base),
        });
    }
    async function createBusinessTrip(input: CreateBusinessTripInput): Promise<string | null> {
        const base = readyOverview();
        const maximum = [base.businessTrip, ...(base.previousBusinessTrips ?? [])].reduce(
            (max, item) => Math.max(max, Number(item?.id.replace(/^BT-/, '')) || 0),
            0,
        );
        const id = `BT-${String(maximum + 1).padStart(3, '0')}`;
        return (await perform({ type: 'business-create', id, at: base.asOf, input: { ...input } }))
            ? id
            : null;
    }
    function completeBusinessTrip(id: string): Promise<boolean> {
        return perform({ type: 'business-complete', id, at: readyOverview().asOf });
    }
    function vehicleAction(
        type: FleetAction,
        vehicleId: string,
        value = '',
        standbyLocation?: string,
    ): Promise<boolean> {
        return perform({
            type,
            at: readyOverview().asOf,
            vehicleId,
            value,
            ...(standbyLocation === undefined ? {} : { standbyLocation }),
        });
    }
    function recordTripVisit(id: string, description: string): Promise<boolean> {
        const base = readyOverview();
        return perform({
            type: 'trip-visit',
            id,
            at: base.asOf,
            description,
            location: locationFor(locationId.value, base),
        });
    }
    function finishTrip(id: string): Promise<boolean> {
        const base = readyOverview();
        const trip = base.trips.find((item) => item.id === id);
        return perform({
            type: 'trip-finish',
            id,
            at: base.asOf,
            location: trip ? demoEventLocation(plannedFinal(trip)) : null,
        });
    }
    function requestWorkEnd(): Promise<boolean> {
        const base = readyOverview();
        if (!base.workSession) throw new Error('Mulai sesi kerja terlebih dahulu.');
        return perform({
            type: 'work-request-end',
            at: base.asOf,
            sessionId: base.workSession.id,
            actor: base.driver.name,
            role: expectedEndRole(base),
            location: locationFor(locationId.value, base),
        });
    }
    function confirmWorkEnd(actor: string): Promise<boolean> {
        const base = readyOverview();
        if (!base.workSession) throw new Error('Sesi tidak ditemukan.');
        return perform({
            type: 'work-confirm-end',
            at: base.asOf,
            sessionId: base.workSession.id,
            actor,
            role: expectedEndRole(base),
            location: demoEventLocation(base.vehicleLocation),
        });
    }
    return {
        overview,
        state,
        scenarioId,
        locationId,
        saving,
        isAttendancePersistent,
        load,
        selectScenario,
        applyDemoContext,
        startAttendanceCase,
        startTripCase,
        recordAttendance,
        createTrip,
        confirmTrip,
        driveIn,
        tripException,
        reset,
        changeTripFinal,
        createBusinessTrip,
        completeBusinessTrip,
        vehicleAction,
        recordTripVisit,
        finishTrip,
        requestWorkEnd,
        confirmWorkEnd,
    };
});
