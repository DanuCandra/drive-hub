import type { AttendanceService, AttendanceHistoryMeta } from '../types/attendance';

export type UserListScope = 'home' | 'history';
export type RequestStatus = 'idle' | 'loading' | 'ready' | 'error';
export interface UserServicePage {
    data: AttendanceService[];
    meta: AttendanceHistoryMeta;
    service_date: string;
}
export interface UserServiceFilters {
    month?: string;
    status?: '' | 'pending' | 'confirmed';
}
export interface ConfirmationInput {
    lock_version: number;
    idempotency_key: string;
}
export interface UserAttendanceTransport {
    list(
        scope: UserListScope,
        page: number,
        filters: UserServiceFilters,
        signal: AbortSignal,
    ): Promise<UserServicePage>;
    detail(id: string, signal: AbortSignal): Promise<AttendanceService>;
    csrf(): Promise<void>;
    confirm(id: string, input: ConfirmationInput): Promise<AttendanceService>;
}
export interface UserAttendanceState {
    home: AttendanceService[];
    history: AttendanceService[];
    detail: AttendanceService | null;
    homeMeta: AttendanceHistoryMeta;
    historyMeta: AttendanceHistoryMeta;
    today: string;
    homeStatus: RequestStatus;
    historyStatus: RequestStatus;
    detailStatus: RequestStatus;
    homeError: string;
    historyError: string;
    detailError: string;
    saving: boolean;
    busyId: string;
    mutationError: string;
    notice: string;
}
export function createUserAttendanceState(): UserAttendanceState {
    return {
        home: [],
        history: [],
        detail: null,
        today: '',
        homeMeta: { current_page: 1, last_page: 1, total: 0 },
        historyMeta: { current_page: 1, last_page: 1, total: 0 },
        homeStatus: 'idle',
        historyStatus: 'idle',
        detailStatus: 'idle',
        homeError: '',
        historyError: '',
        detailError: '',
        saving: false,
        busyId: '',
        mutationError: '',
        notice: '',
    };
}
export function userConfirmationStatus(service: AttendanceService): string {
    if (service.confirmation) return 'Tercatat';
    if (service.confirmation_state === 'closed') return 'Konfirmasi ditutup';
    if (service.confirmation_state === 'waiting_departure') return 'Menunggu Berangkat';
    return service.can_confirm ? 'Menunggu konfirmasi' : 'Konfirmasi belum tersedia';
}
export function createUserAttendanceController(
    state: UserAttendanceState,
    transport: UserAttendanceTransport,
    accountId: () => string | null,
    failure: (error: unknown) => { message: string; status?: number },
    storage: Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>,
    uuid: () => string,
    online: () => boolean = () => true,
) {
    let generation = 0;
    let pending = false;
    const sequences = { home: 0, history: 0, detail: 0 };
    const aborts: Partial<Record<UserListScope | 'detail', AbortController>> = {};
    const latest = new Map<string, AttendanceService>();
    const conflicts = new Set<string>();
    let detailId = '';
    const valid = (gen: number, owner: string | null) =>
        owner !== null && gen === generation && owner === accountId();
    const key = (owner: string, id: string) => `drivehub:user-confirmation:v2:${owner}:${id}`;
    const fingerprint = (service: AttendanceService) =>
        JSON.stringify([
            service.id,
            service.passenger.id,
            service.driver.id,
            service.vehicle.id,
            service.origin_type,
            service.destination_type,
            service.selected_at,
        ]);
    function discard(owner: string, id: string): void {
        try {
            storage.removeItem(key(owner, id));
        } catch {
            /* Confirmed server state remains authoritative. */
        }
    }
    function remember(service: AttendanceService, owner: string): AttendanceService {
        const previous = latest.get(service.id);
        const result =
            previous && previous.lock_version > service.lock_version ? previous : service;
        latest.set(result.id, result);
        if (result.confirmation) discard(owner, result.id);
        return result;
    }
    function reset(): void {
        generation++;
        for (const lane of ['home', 'history', 'detail'] as const) {
            sequences[lane]++;
            aborts[lane]?.abort();
        }
        latest.clear();
        conflicts.clear();
        detailId = '';
        Object.assign(state, createUserAttendanceState(), { saving: pending });
    }
    async function loadList(
        scope: UserListScope,
        page = 1,
        filters: UserServiceFilters = {},
        silent = false,
    ): Promise<void> {
        const owner = accountId();
        if (!owner) return;
        const gen = generation;
        const seq = ++sequences[scope];
        aborts[scope]?.abort();
        const controller = new AbortController();
        aborts[scope] = controller;
        if (!silent || state[(scope + 'Status') as 'homeStatus' | 'historyStatus'] !== 'ready')
            state[(scope + 'Status') as 'homeStatus' | 'historyStatus'] = 'loading';
        state[(scope + 'Error') as 'homeError' | 'historyError'] = '';
        try {
            const response = await transport.list(scope, page, filters, controller.signal);
            if (!valid(gen, owner) || seq !== sequences[scope]) return;
            state[scope] = response.data.map((s) => remember(s, owner));
            state[(scope + 'Meta') as 'homeMeta' | 'historyMeta'] = response.meta;
            state.today = response.service_date;
            state[(scope + 'Status') as 'homeStatus' | 'historyStatus'] = 'ready';
            if (!silent) for (const service of response.data) releaseConflict(owner, service.id);
        } catch (error) {
            if (!valid(gen, owner) || seq !== sequences[scope]) return;
            state[(scope + 'Error') as 'homeError' | 'historyError'] = failure(error).message;
            state[(scope + 'Status') as 'homeStatus' | 'historyStatus'] =
                silent && state[scope].length ? 'ready' : 'error';
        }
    }
    function releaseConflict(owner: string, id: string): void {
        if (conflicts.delete(id)) {
            discard(owner, id);
            state.mutationError = '';
        }
    }
    async function loadDetail(id: string, silent = false): Promise<void> {
        const owner = accountId();
        if (!owner) return;
        const gen = generation;
        const seq = ++sequences.detail;
        aborts.detail?.abort();
        const controller = new AbortController();
        aborts.detail = controller;
        detailId = id;
        if (!silent || state.detail?.id !== id) {
            state.detail = null;
            state.detailStatus = 'loading';
        }
        state.detailError = '';
        try {
            const service = await transport.detail(id, controller.signal);
            if (!valid(gen, owner) || seq !== sequences.detail) return;
            state.detail = remember(service, owner);
            state.detailStatus = 'ready';
            if (!silent) releaseConflict(owner, id);
        } catch (error) {
            if (!valid(gen, owner) || seq !== sequences.detail) return;
            const info = failure(error);
            state.detailError = info.status === 404 ? 'Layanan tidak ditemukan.' : info.message;
            state.detail = null;
            state.detailStatus = 'error';
        }
    }
    async function confirm(service: AttendanceService): Promise<boolean> {
        if (pending) return false;
        const owner = accountId();
        const gen = generation;
        if (!owner) return false;
        state.notice = '';
        state.mutationError = '';
        if (conflicts.has(service.id)) {
            state.mutationError = 'Data berubah. Muat ulang layanan sebelum konfirmasi.';
            return false;
        }
        if (!service.can_confirm || service.confirmation) {
            state.mutationError = 'Konfirmasi belum tersedia. Muat ulang layanan.';
            return false;
        }
        if (!online()) {
            state.mutationError =
                'Offline. Konfirmasi belum dikirim. Coba lagi setelah tersambung.';
            return false;
        }
        pending = true;
        state.saving = true;
        state.busyId = service.id;
        try {
            let input: ConfirmationInput | null = null;
            try {
                const raw = storage.getItem(key(owner, service.id));
                if (raw) {
                    const saved = JSON.parse(raw);
                    if (
                        saved.owner === owner &&
                        saved.fingerprint === fingerprint(service) &&
                        Number.isInteger(saved.input?.lock_version) &&
                        saved.input.lock_version >= 0 &&
                        typeof saved.input.idempotency_key === 'string' &&
                        /^[0-9a-f-]{36}$/i.test(saved.input.idempotency_key)
                    )
                        input = {
                            lock_version: saved.input.lock_version,
                            idempotency_key: saved.input.idempotency_key,
                        };
                }
            } catch {
                throw new Error('Konfirmasi belum dapat disimpan di perangkat. Coba lagi.');
            }
            if (!input) {
                input = {
                    lock_version: service.lock_version,
                    idempotency_key: uuid(),
                };
                try {
                    storage.setItem(
                        key(owner, service.id),
                        JSON.stringify({ owner, fingerprint: fingerprint(service), input }),
                    );
                } catch {
                    throw new Error(
                        'Konfirmasi belum dapat disimpan di perangkat. Periksa penyimpanan lalu coba lagi.',
                    );
                }
            }
            await transport.csrf();
            if (!valid(gen, owner)) return false;
            const result = await transport.confirm(service.id, input);
            if (!valid(gen, owner)) return false;
            const saved = remember(result, owner);
            for (const lane of ['home', 'history'] as const) {
                sequences[lane]++;
                aborts[lane]?.abort();
                state[lane] = state[lane].map((s) => (s.id === saved.id ? saved : s));
            }
            if (detailId === saved.id) {
                sequences.detail++;
                aborts.detail?.abort();
                state.detail = saved;
                state.detailStatus = 'ready';
                state.detailError = '';
            }
            discard(owner, saved.id);
            state.notice = 'Konfirmasi tersimpan.';
            return true;
        } catch (error) {
            if (!valid(gen, owner)) return false;
            const info = failure(error);
            if (info.status === 409) conflicts.add(service.id);
            if (info.status && info.status >= 400 && info.status < 500 && info.status !== 409)
                discard(owner, service.id);
            state.mutationError =
                info.status === 409
                    ? info.message + ' Muat ulang layanan sebelum konfirmasi.'
                    : info.message;
            return false;
        } finally {
            pending = false;
            state.saving = false;
            state.busyId = '';
        }
    }
    return { reset, loadList, loadDetail, confirm };
}
