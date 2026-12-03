import { defineStore } from 'pinia';
import { ref } from 'vue';
import { readUiMobileRole, writeUiMobileRole, type UiMobileRole } from '@/lib/ui-mobile-storage';
import {
    uiMobileDriverAttendance,
    uiMobileProfiles,
    uiMobileSamplePassword,
    uiMobileVehicle,
} from '@/mocks/ui-mobile';
import {
    formatUiMobileAttendanceTime,
    uiMobileTimeOnDay,
    type createUiMobileClockIn,
} from '@/mocks/ui-mobile-attendance';
import type {
    UiMobileActiveDeparture,
    UiMobileDepartureCompletion,
    UiMobileDriveInRecord,
} from '@/mocks/ui-mobile-departure';
import { uiMobileDepartureUsers } from '@/mocks/ui-mobile-departure';
import {
    uiMobileBusinessDay,
    type UiMobileDriverHistoryEntry,
    type UiMobileUserHistoryTrip,
} from '@/mocks/ui-mobile-history';

type PreviewClockIn = ReturnType<typeof createUiMobileClockIn> & {
    timeOffset: number;
    earlyRequest: { note: string; status: 'pending' } | null;
};
type PreviewClockOut = {
    actualAt: number;
    time: string;
    location: string;
    durationMinutes: number;
};
type PreviewReturn = UiMobileDriveInRecord & { droppedAt: number | null };

function previewStorage(): Storage | null {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

const businessDate = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'short',
});

function isLiveDay(day: unknown): boolean {
    return (
        day == null ||
        day === 'siap-berangkat' ||
        day === 'siap-pulang' ||
        day === 'siap-absen-pulang'
    );
}

export const useUiMobileStore = defineStore('ui-mobile-foundation', () => {
    const selectedRole = ref<UiMobileRole | null>(readUiMobileRole(previewStorage()));
    const clockIn = ref<PreviewClockIn | null>(null);
    const departure = ref<UiMobileActiveDeparture | null>(null);
    const returnService = ref<PreviewReturn | null>(null);
    const clockOut = ref<PreviewClockOut | null>(null);
    const attendanceHistory = ref<UiMobileDriverHistoryEntry[]>([]);
    const userTripHistory = ref<UiMobileUserHistoryTrip[]>([]);
    const previewPasswords: Record<UiMobileRole, string> = {
        driver: uiMobileSamplePassword,
        user: uiMobileSamplePassword,
    };

    function selectPortal(role: UiMobileRole): void {
        selectedRole.value = role;
        writeUiMobileRole(previewStorage(), role);
    }

    function clearPortal(): void {
        selectedRole.value = null;
        writeUiMobileRole(previewStorage(), null);
    }

    function acceptsPassword(role: UiMobileRole, password: string): boolean {
        return previewPasswords[role] === password;
    }

    function changePreviewPassword(role: UiMobileRole, current: string, next: string): boolean {
        if (!acceptsPassword(role, current)) return false;
        previewPasswords[role] = next;
        return true;
    }

    function recordClockIn(record: PreviewClockIn): void {
        clockIn.value = record;
        departure.value = null;
        returnService.value = null;
        clockOut.value = null;
    }

    function clockInToday(now: number): PreviewClockIn | null {
        return clockIn.value &&
            businessDate.format(clockIn.value.actualAt) === businessDate.format(now)
            ? clockIn.value
            : null;
    }

    function departureToday(day: unknown, now: number): UiMobileActiveDeparture | null {
        const record = departure.value;
        if (!isLiveDay(day)) return null;
        return record && businessDate.format(record.startedAt) === businessDate.format(now)
            ? record
            : null;
    }

    function returnToday(day: unknown, now: number): PreviewReturn | null {
        const record = returnService.value;
        return isLiveDay(day) &&
            record &&
            businessDate.format(record.startedAt) === businessDate.format(now)
            ? record
            : null;
    }

    function recordDeparture(record: UiMobileDriveInRecord): boolean {
        if (
            departureToday(undefined, record.startedAt) ||
            returnToday(undefined, record.startedAt) ||
            clockOutToday(undefined, record.startedAt)
        )
            return false;
        departure.value = { ...record, completion: null, notes: [] };
        return true;
    }

    function recordReturn(record: UiMobileDriveInRecord, day: unknown): boolean {
        const currentDeparture = departureToday(undefined, record.startedAt);
        const completed = currentDeparture ? !!currentDeparture.completion : day === 'siap-pulang';
        if (
            !isLiveDay(day) ||
            !completed ||
            returnToday(undefined, record.startedAt) ||
            clockOutToday(undefined, record.startedAt)
        )
            return false;

        returnService.value = { ...record, droppedAt: null };
        return true;
    }

    function confirmDropoff(userId: string): boolean {
        const now = Date.now();
        const record = returnToday(undefined, now);
        if (record?.userId !== userId || record.droppedAt !== null || clockOutToday(undefined, now))
            return false;

        record.droppedAt = Math.max(record.startedAt, now + record.timeOffset);
        rememberTrip('return', record, record.droppedAt, 'confirmed');
        return true;
    }

    function clockOutToday(day: unknown, now: number): PreviewClockOut | null {
        const record = clockOut.value;
        return isLiveDay(day) &&
            record &&
            businessDate.format(record.actualAt) === businessDate.format(now)
            ? record
            : null;
    }

    function recordClockOut(location: string, actualAt: number, day: unknown): boolean {
        if (!isLiveDay(day) || clockOutToday(undefined, actualAt)) return false;
        const service = returnToday(undefined, actualAt);
        const checkedIn = clockInToday(actualAt);
        const hasPreset =
            day === 'siap-absen-pulang' && !departureToday(undefined, actualAt) && !checkedIn;
        const canClose = service
            ? service.droppedAt !== null && actualAt >= service.droppedAt
            : hasPreset;
        if (!canClose) return false;

        const start =
            checkedIn?.effectiveAt ??
            uiMobileTimeOnDay(uiMobileDriverAttendance.clockIn.time.replace('.', ':'), actualAt);
        clockOut.value = {
            actualAt,
            time: formatUiMobileAttendanceTime(actualAt),
            location,
            durationMinutes: Math.max(0, Math.floor((actualAt - start) / 60_000)),
        };
        const outbound = departureToday(undefined, actualAt);
        const entry: UiMobileDriverHistoryEntry = {
            day: uiMobileBusinessDay(actualAt),
            clockIn: checkedIn
                ? { time: checkedIn.time, location: checkedIn.location }
                : { ...uiMobileDriverAttendance.clockIn },
            clockOut: { time: clockOut.value.time, location },
            durationMinutes: clockOut.value.durationMinutes,
            departureUser: uiMobileDepartureUsers.find((user) => user.id === outbound?.userId)
                ?.name,
            returnUser: uiMobileDepartureUsers.find((user) => user.id === service?.userId)?.name,
            notes: outbound?.notes.map((note) => ({ ...note })),
            earlyPending: checkedIn?.earlyRequest?.status === 'pending',
        };
        attendanceHistory.value = [
            entry,
            ...attendanceHistory.value.filter((item) => item.day !== entry.day),
        ];
        return true;
    }

    function completeDeparture(kind: UiMobileDepartureCompletion): boolean {
        const now = Date.now();
        const record = departureToday(undefined, now);
        if (!record || record.completion) return false;

        record.completion = { kind, at: Math.max(record.startedAt, now + record.timeOffset) };
        rememberTrip(
            'departure',
            record,
            record.completion.at,
            kind === 'exception' ? 'exception' : 'confirmed',
        );
        return true;
    }

    function rememberTrip(
        phase: UiMobileUserHistoryTrip['phase'],
        record: UiMobileDriveInRecord,
        recordedAt: number,
        outcome: UiMobileUserHistoryTrip['outcome'],
    ): void {
        const day = uiMobileBusinessDay(record.startedAt);
        const trip = {
            day,
            phase,
            userId: record.userId,
            vehicleId: record.vehicleId,
            startedAt: record.startedAt,
            recordedAt,
            outcome,
        };
        userTripHistory.value = [
            trip,
            ...userTripHistory.value.filter(
                (item) => item.day !== day || item.phase !== phase || item.userId !== record.userId,
            ),
        ];
    }

    function confirmBoarding(userId: string): boolean {
        const now = Date.now();
        const record = departureToday(undefined, now);
        if (record?.userId !== userId || clockOutToday(undefined, now)) return false;

        return completeDeparture('boarding');
    }

    function addDepartureNote(body: string): boolean {
        const now = Date.now();
        const record = departureToday(undefined, now);
        const note = body.trim();
        if (!record || !note || note.length > 2000) return false;

        const item = { body: note, at: Math.max(record.startedAt, now + record.timeOffset) };
        record.notes.push(item);
        const historyEntry = attendanceHistory.value.find(
            (entry) => entry.day === uiMobileBusinessDay(record.startedAt),
        );
        if (historyEntry) historyEntry.notes = [...(historyEntry.notes ?? []), item];
        return true;
    }

    return {
        selectedRole,
        profiles: uiMobileProfiles,
        vehicle: uiMobileVehicle,
        selectPortal,
        clearPortal,
        acceptsPassword,
        changePreviewPassword,
        clockIn,
        clockInToday,
        recordClockIn,
        departure,
        departureToday,
        returnService,
        returnToday,
        recordReturn,
        confirmDropoff,
        clockOut,
        clockOutToday,
        recordClockOut,
        attendanceHistory,
        userTripHistory,
        recordDeparture,
        completeDeparture,
        confirmBoarding,
        addDepartureNote,
    };
});
