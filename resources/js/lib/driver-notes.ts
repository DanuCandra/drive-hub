import type { DriverServiceNote, PortalService } from '../types/mobile-portal';

export function appendDriverNote(
    services: PortalService[],
    serviceId: string,
    note: DriverServiceNote,
): PortalService[] {
    return services.map((service) =>
        service.id !== serviceId ||
        service.phase !== note.phase ||
        service.notes?.some((existing) => existing.id === note.id)
            ? service
            : { ...service, notes: [...(service.notes ?? []), note] },
    );
}
export interface DriverNoteInput {
    phase: 'departure' | 'return';
    body: string;
    idempotency_key: string;
}
export interface DriverNoteState {
    body: string;
    busy: boolean;
    error: string;
    pending: DriverNoteInput | null;
}
export function driverNoteState(): DriverNoteState {
    return { body: '', busy: false, error: '', pending: null };
}
export function normalizeDriverNote(body: string): string {
    return body.replace(/\r\n?/g, '\n').trim();
}
export function createDriverNoteAction(
    state: DriverNoteState,
    context: () => {
        owner: string | null;
        session: string;
        phase: 'departure' | 'return';
        available: boolean;
    },
    transport: {
        csrf(signal: AbortSignal): Promise<void>;
        send(
            session: string,
            input: DriverNoteInput,
            signal: AbortSignal,
        ): Promise<DriverServiceNote>;
    },
    uuid: () => string,
    failure: (reason: unknown) => { message: string; status?: number },
) {
    let request: AbortController | null = null;
    let generation = 0;
    function clear(): void {
        generation++;
        request?.abort();
        state.body = '';
        state.busy = false;
        state.error = '';
        state.pending = null;
    }
    async function save(): Promise<DriverServiceNote | null> {
        const selected = context();
        if (state.busy || !selected.owner || !selected.session || !selected.available) return null;
        const body = normalizeDriverNote(state.body);
        if (!state.pending && (!body || body.length > 2000)) {
            state.error = body
                ? 'Catatan maksimal 2.000 karakter.'
                : 'Tulis catatan terlebih dahulu.';
            return null;
        }
        const identity = JSON.stringify(selected);
        const currentGeneration = generation;
        const current = new AbortController();
        request = current;
        const valid = () =>
            !current.signal.aborted &&
            generation === currentGeneration &&
            JSON.stringify(context()) === identity;
        state.busy = true;
        state.error = '';
        try {
            state.pending ??= { phase: selected.phase, body, idempotency_key: uuid() };
            await transport.csrf(current.signal);
            if (!valid()) return null;
            const result = await transport.send(
                selected.session,
                { ...state.pending },
                current.signal,
            );
            if (!valid()) return null;
            if (
                !result.id ||
                result.phase !== state.pending.phase ||
                result.body !== state.pending.body ||
                !Number.isFinite(Date.parse(result.created_at))
            )
                throw new Error('Hasil penyimpanan tidak valid.');
            state.body = '';
            state.pending = null;
            return result;
        } catch (reason) {
            if (!valid()) return null;
            const error = failure(reason);
            if (error.status && error.status >= 400 && error.status < 500 && error.status !== 408)
                state.pending = null;
            state.error = state.pending
                ? 'Status catatan belum dapat dipastikan. Kirim ulang untuk memeriksa.'
                : error.message;
            return null;
        } finally {
            if (generation === currentGeneration) state.busy = false;
        }
    }
    return { clear, save };
}
