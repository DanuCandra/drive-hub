import type { GpsFix } from './gps';
import type { PortalOverview } from '../types/mobile-portal';
type Attendance = NonNullable<PortalOverview['attendance']>;

export interface ClockOutInput extends GpsFix {
    idempotency_key: string;
}
export interface ClockOutResult {
    id: string;
    work_session_id: string;
    clock_out_at: string;
    end_at: string;
    duration_minutes: number;
    location: { name: string } | null;
    location_status: string;
    replayed: boolean;
}
export interface ClockOutState {
    busy: boolean;
    error: string;
    pending: ClockOutInput | null;
    confirmedAt: string | null;
}
export function clockOutState(): ClockOutState {
    return { busy: false, error: '', pending: null, confirmedAt: null };
}
export function canClockOut(attendance: Attendance): boolean {
    return (
        attendance.status === 'open' &&
        !!attendance.clock_in_at &&
        !attendance.clock_out_at &&
        attendance.can_clock_out === true
    );
}
export function clockOutIdentity(attendance: Attendance): string {
    return JSON.stringify([
        attendance.id,
        attendance.status,
        attendance.clock_in_at,
        attendance.clock_out_at,
        attendance.can_clock_out,
    ]);
}
export function createClockOutAction(
    state: ClockOutState,
    owner: () => string | null,
    attendance: () => Attendance,
    transport: {
        gps(signal: AbortSignal): Promise<GpsFix>;
        csrf(signal: AbortSignal): Promise<void>;
        send(id: string, input: ClockOutInput, signal: AbortSignal): Promise<ClockOutResult>;
    },
    uuid: () => string,
    failure: (reason: unknown) => { message: string; status?: number },
) {
    let generation = 0;
    let request: AbortController | null = null;
    function clear(): void {
        generation++;
        request?.abort();
        state.busy = false;
        state.error = '';
        state.pending = null;
        state.confirmedAt = null;
    }
    async function submit(): Promise<ClockOutResult | null> {
        if (state.busy || state.confirmedAt || !owner() || !canClockOut(attendance())) return null;
        const account = owner();
        const identity = clockOutIdentity(attendance());
        const id = attendance().id;
        const currentGeneration = generation;
        const current = new AbortController();
        request = current;
        const valid = () =>
            !current.signal.aborted &&
            currentGeneration === generation &&
            account === owner() &&
            identity === clockOutIdentity(attendance());
        state.busy = true;
        state.error = '';
        try {
            if (!state.pending) {
                const fix = await transport.gps(current.signal);
                if (!valid()) return null;
                state.pending = { ...fix, idempotency_key: uuid() };
            }
            await transport.csrf(current.signal);
            if (!valid()) return null;
            const response = await transport.send(id, { ...state.pending }, current.signal);
            if (!valid()) return null;
            if (
                response.work_session_id !== id ||
                !response.clock_out_at ||
                !Number.isFinite(Date.parse(response.clock_out_at)) ||
                !Number.isInteger(response.duration_minutes) ||
                response.duration_minutes < 0
            )
                throw new Error('Hasil absensi tidak valid.');
            state.pending = null;
            state.confirmedAt = response.clock_out_at;
            return response;
        } catch (reason) {
            if (!valid()) return null;
            const error = failure(reason);
            if (error.status && error.status >= 400 && error.status < 500 && error.status !== 408)
                state.pending = null;
            state.error = state.pending
                ? 'Status absensi belum dapat dipastikan. Kirim ulang untuk memeriksa.'
                : error.message;
            return null;
        } finally {
            if (generation === currentGeneration) state.busy = false;
        }
    }
    return { submit, clear };
}
