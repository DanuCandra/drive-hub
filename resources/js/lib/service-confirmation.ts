import type { GpsFix } from './gps';
import type { PortalService } from '../types/mobile-portal';

export interface ServiceConfirmationInput extends GpsFix {
    idempotency_key: string;
}
export interface ServiceConfirmationResult {
    id: string;
    service_id: string;
    confirmed_at: string;
    replayed: boolean;
}
export interface ServiceConfirmationState {
    busy: boolean;
    error: string;
    pending: ServiceConfirmationInput | null;
    confirmedAt: string | null;
}
export function serviceConfirmationState(): ServiceConfirmationState {
    return { busy: false, error: '', pending: null, confirmedAt: null };
}
export function canConfirmService(service: PortalService): boolean {
    return (
        !!service.drive_in_at &&
        (service.phase === 'departure'
            ? !service.boarded_at &&
              !service.boarding_exception_approved_at &&
              service.can_confirm_boarding === true
            : !service.dropped_off_at && service.can_confirm_dropoff === true)
    );
}
export function serviceConfirmationIdentity(service: PortalService): string {
    return JSON.stringify([
        service.id,
        service.phase,
        service.drive_in_at,
        service.boarded_at,
        service.boarding_exception_approved_at,
        service.dropped_off_at,
        service.can_confirm_dropoff,
        service.can_confirm_boarding,
        service.user_name,
        service.driver_name,
        service.plate_number,
        service.origin_type,
    ]);
}
export function createServiceConfirmationAction(
    state: ServiceConfirmationState,
    owner: () => string | null,
    service: () => PortalService,
    transport: {
        gps(signal: AbortSignal): Promise<GpsFix>;
        csrf(signal: AbortSignal): Promise<void>;
        send(
            id: string,
            input: ServiceConfirmationInput,
            signal: AbortSignal,
        ): Promise<ServiceConfirmationResult>;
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
    async function submit(): Promise<ServiceConfirmationResult | null> {
        if (state.busy || state.confirmedAt || !owner() || !canConfirmService(service()))
            return null;
        const account = owner();
        const identity = serviceConfirmationIdentity(service());
        const id = service().id;
        const currentGeneration = generation;
        const current = new AbortController();
        request = current;
        const valid = () =>
            !current.signal.aborted &&
            currentGeneration === generation &&
            account === owner() &&
            identity === serviceConfirmationIdentity(service());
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
                response.service_id !== id ||
                !response.confirmed_at ||
                !Number.isFinite(Date.parse(response.confirmed_at))
            )
                throw new Error('Hasil konfirmasi tidak valid.');
            state.pending = null;
            state.confirmedAt = response.confirmed_at;
            return response;
        } catch (reason) {
            if (!valid()) return null;
            const error = failure(reason);
            if (error.status && error.status >= 400 && error.status < 500 && error.status !== 408)
                state.pending = null;
            state.error = state.pending
                ? 'Status konfirmasi belum dapat dipastikan. Kirim ulang untuk memeriksa.'
                : error.message;
            return null;
        } finally {
            if (generation === currentGeneration) state.busy = false;
        }
    }
    return { submit, clear };
}
