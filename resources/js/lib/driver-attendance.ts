import type {
    AttendanceHistoryMeta,
    AttendanceHistoryFilters,
    AttendanceHistoryPage,
    AttendanceService,
    AttendanceSession,
    DriverContext,
    DriverPassenger,
    ServiceOrigin,
    ServicePhase,
    ServiceSelection,
    ServiceSelectionForm,
} from '../types/attendance';

const timeFormatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Jakarta',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});
const dateFormatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});
const readableDateFormatter = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

export function formatAttendanceTime(value: string | null, referenceDate?: string): string {
    if (!value || !Number.isFinite(Date.parse(value))) return '—';
    const date = new Date(value);
    const time = `${timeFormatter.format(date)} WIB`;
    const dateParts = dateFormatter.formatToParts(date);
    const localDate = ['year', 'month', 'day']
        .map((type) => dateParts.find((part) => part.type === type)?.value)
        .join('-');
    if (referenceDate && localDate !== referenceDate) {
        return `${readableDateFormatter.format(date)}, ${time}`;
    }
    return time;
}

export function formatAttendanceDuration(seconds: number | null): string {
    if (seconds === null || !Number.isFinite(seconds) || seconds < 0) return '—';
    const totalMinutes = Math.round(seconds / 60);
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;
    const parts: string[] = [];
    if (hours) parts.push(`${hours} jam`);
    if (minutes || !hours) parts.push(`${minutes} menit`);
    return parts.join(' ');
}

export function serviceForPhase(
    session: AttendanceSession | null,
    phase: ServicePhase,
): AttendanceService | null {
    return session?.services.find((service) => service.phase === phase) ?? null;
}

/** Planned schedule reference only; actual and recognized attendance come from the server. */
export function plannedDeparture(
    passenger:
        | (Omit<DriverPassenger, 'standard'> & {
              standard: DriverPassenger['standard'] | AttendanceService['standard'];
          })
        | null
        | undefined,
    origin: ServiceOrigin | '',
): string | null {
    const standard = passenger?.standard;
    if (!standard?.pickup_at || passenger?.standard_ambiguous || !origin) return null;
    const pickup = Date.parse(standard.pickup_at);
    if (!Number.isFinite(pickup)) return null;
    if (origin === 'MESS') return standard.pickup_at;
    if (standard.outbound_minutes === null) return null;
    return new Date(pickup - standard.outbound_minutes * 60_000).toISOString();
}

export function initialServiceSelection(
    context: DriverContext,
    phase: ServicePhase,
): ServiceSelectionForm {
    const existing = serviceForPhase(context.current_session, phase);
    const departure = serviceForPhase(context.current_session, 'departure');
    const origin = context.driver.default_origin_type ?? '';
    const defaultPassenger = context.passengers.find(
        (passenger) => passenger.id === context.driver.default_passenger_id,
    );
    const defaultVehicle = context.vehicles.find(
        (vehicle) => vehicle.id === context.driver.default_vehicle_id,
    );
    const departureVehicle = context.vehicles.find(
        (vehicle) => vehicle.id === departure?.vehicle.id,
    );
    return {
        passenger_id:
            existing?.passenger.id ??
            (defaultPassenger && (phase === 'return' || defaultPassenger.group === origin)
                ? defaultPassenger.id
                : ''),
        vehicle_id:
            existing?.vehicle.id ??
            (phase === 'return' ? departureVehicle?.id : undefined) ??
            defaultVehicle?.id ??
            '',
        origin_type: existing?.origin_type ?? origin,
        destination_type:
            existing?.destination_type ?? context.driver.default_return_destination_type ?? '',
    };
}

export type AttendanceRequestStatus = 'idle' | 'loading' | 'ready' | 'error';

export interface DriverAttendanceState {
    context: DriverContext | null;
    contextStatus: AttendanceRequestStatus;
    contextError: string;
    history: AttendanceSession[];
    historyMeta: AttendanceHistoryMeta;
    historyStatus: AttendanceRequestStatus;
    historyError: string;
    detail: AttendanceSession | null;
    detailStatus: AttendanceRequestStatus;
    detailError: string;
    saving: boolean;
    mutationError: string;
    fieldErrors: Record<string, string[]>;
    notice: string;
}

export interface DriverAttendanceTransport {
    context(signal: AbortSignal): Promise<DriverContext>;
    history(
        page: number,
        filters: AttendanceHistoryFilters,
        signal: AbortSignal,
    ): Promise<AttendanceHistoryPage>;
    detail(id: string, signal: AbortSignal): Promise<AttendanceSession>;
    csrf(): Promise<void>;
    createSession(selection: ServiceSelection): Promise<AttendanceSession>;
    selectService(
        id: string,
        phase: ServicePhase,
        selection: ServiceSelection & { lock_version: number },
    ): Promise<AttendanceSession>;
    addNote(
        id: string,
        input: { phase: ServicePhase; body: string; lock_version: number },
    ): Promise<AttendanceSession>;
}

export interface AttendanceFailure {
    message: string;
    fields: Record<string, string[]>;
    status?: number;
}

export function createDriverAttendanceState(): DriverAttendanceState {
    return {
        context: null,
        contextStatus: 'idle',
        contextError: '',
        history: [],
        historyMeta: { current_page: 1, last_page: 1, total: 0 },
        historyStatus: 'idle',
        historyError: '',
        detail: null,
        detailStatus: 'idle',
        detailError: '',
        saving: false,
        mutationError: '',
        fieldErrors: {},
        notice: '',
    };
}

export function createDriverAttendanceController(
    state: DriverAttendanceState,
    transport: DriverAttendanceTransport,
    accountId: () => string | null,
    describeFailure: (reason: unknown) => AttendanceFailure,
    isOnline: () => boolean = () => true,
) {
    let generation = 0;
    let contextSequence = 0;
    let historySequence = 0;
    let detailSequence = 0;
    let contextAbort: AbortController | null = null;
    let historyAbort: AbortController | null = null;
    let detailAbort: AbortController | null = null;
    let detailId: string | null = null;
    let historyFilters: AttendanceHistoryFilters = {};
    let writePending = false;
    let conflictNeedsReload = false;
    const latestSessions = new Map<string, AttendanceSession>();

    function current(requestGeneration: number, owner: string | null): boolean {
        return owner !== null && requestGeneration === generation && accountId() === owner;
    }

    function remember(session: AttendanceSession): AttendanceSession {
        const latest = latestSessions.get(session.id);
        if (latest && latest.lock_version > session.lock_version) return latest;
        latestSessions.set(session.id, session);
        return session;
    }

    function reset(): void {
        generation++;
        contextSequence++;
        historySequence++;
        detailSequence++;
        contextAbort?.abort();
        historyAbort?.abort();
        detailAbort?.abort();
        detailId = null;
        historyFilters = {};
        latestSessions.clear();
        conflictNeedsReload = false;
        Object.assign(state, createDriverAttendanceState(), { saving: writePending });
    }

    async function loadContext(silent = false): Promise<void> {
        const owner = accountId();
        if (owner === null) return;
        const requestGeneration = generation;
        const reloadsConflict = !silent && conflictNeedsReload;
        const sequence = ++contextSequence;
        contextAbort?.abort();
        const requestAbort = new AbortController();
        contextAbort = requestAbort;
        if (!silent || !state.context) state.contextStatus = 'loading';
        state.contextError = '';
        try {
            const context = await transport.context(requestAbort.signal);
            if (!current(requestGeneration, owner) || sequence !== contextSequence) return;
            state.context = {
                ...context,
                current_session: context.current_session ? remember(context.current_session) : null,
            };
            state.contextStatus = 'ready';
            if (reloadsConflict) {
                conflictNeedsReload = false;
                state.mutationError = '';
                state.fieldErrors = {};
            }
        } catch (reason) {
            if (!current(requestGeneration, owner) || sequence !== contextSequence) return;
            state.contextError = describeFailure(reason).message;
            state.contextStatus = silent && state.context ? 'ready' : 'error';
        }
    }

    async function loadHistory(page = 1, filters?: AttendanceHistoryFilters): Promise<void> {
        const owner = accountId();
        if (owner === null) return;
        const requestGeneration = generation;
        if (filters !== undefined) {
            historyFilters = {
                ...(filters.month ? { month: filters.month } : {}),
                ...(filters.status ? { status: filters.status } : {}),
            };
        }
        const requestFilters = { ...historyFilters };
        const sequence = ++historySequence;
        historyAbort?.abort();
        const requestAbort = new AbortController();
        historyAbort = requestAbort;
        state.historyStatus = 'loading';
        state.historyError = '';
        try {
            const response = await transport.history(page, requestFilters, requestAbort.signal);
            if (!current(requestGeneration, owner) || sequence !== historySequence) return;
            state.history = response.data.map(remember);
            state.historyMeta = response.meta;
            state.historyStatus = 'ready';
        } catch (reason) {
            if (!current(requestGeneration, owner) || sequence !== historySequence) return;
            state.historyError = describeFailure(reason).message;
            state.historyStatus = 'error';
        }
    }

    async function loadDetail(id: string): Promise<void> {
        const owner = accountId();
        if (owner === null) return;
        const requestGeneration = generation;
        const sequence = ++detailSequence;
        detailAbort?.abort();
        const requestAbort = new AbortController();
        detailAbort = requestAbort;
        detailId = id;
        state.detail = null;
        state.detailStatus = 'loading';
        state.detailError = '';
        try {
            const session = await transport.detail(id, requestAbort.signal);
            if (!current(requestGeneration, owner) || sequence !== detailSequence) return;
            state.detail = remember(session);
            state.detailStatus = 'ready';
        } catch (reason) {
            if (!current(requestGeneration, owner) || sequence !== detailSequence) return;
            const failure = describeFailure(reason);
            state.detailError =
                failure.status === 404 ? 'Layanan tidak ditemukan.' : failure.message;
            state.detailStatus = 'error';
        }
    }

    function applySession(session: AttendanceSession, created: boolean): void {
        const saved = remember(session);
        if (state.context && (created || state.context.current_session?.id === saved.id)) {
            contextSequence++;
            contextAbort?.abort();
            state.context = { ...state.context, current_session: saved };
            state.contextStatus = 'ready';
        }
        if (state.detail?.id === saved.id || detailId === saved.id) {
            detailSequence++;
            detailAbort?.abort();
            state.detail = saved;
            state.detailStatus = 'ready';
            state.detailError = '';
        }
        state.history = state.history.map((item) => (item.id === saved.id ? saved : item));
    }

    async function mutate(
        request: () => Promise<AttendanceSession>,
        notice: string,
        created = false,
    ): Promise<boolean> {
        if (writePending) return false;
        state.mutationError = '';
        state.fieldErrors = {};
        state.notice = '';
        if (conflictNeedsReload) {
            state.mutationError = 'Data telah berubah. Muat ulang data sebelum menyimpan kembali.';
            return false;
        }
        if (!isOnline()) {
            state.mutationError =
                'Koneksi terputus. Perubahan belum dikirim. Coba lagi setelah tersambung.';
            return false;
        }
        const owner = accountId();
        const requestGeneration = generation;
        if (owner === null) return false;
        writePending = true;
        state.saving = true;
        try {
            await transport.csrf();
            if (!current(requestGeneration, owner)) return false;
            const saved = await request();
            if (!current(requestGeneration, owner)) return false;
            applySession(saved, created);
            state.notice = notice;
            void loadContext(true);
            return true;
        } catch (reason) {
            if (!current(requestGeneration, owner)) return false;
            const failure = describeFailure(reason);
            conflictNeedsReload = failure.status === 409;
            state.mutationError = conflictNeedsReload
                ? `${failure.message} Muat ulang data sebelum menyimpan kembali.`
                : failure.message;
            state.fieldErrors = failure.fields;
            return false;
        } finally {
            writePending = false;
            state.saving = false;
        }
    }

    async function saveService(phase: ServicePhase, selection: ServiceSelection): Promise<boolean> {
        if (!state.context || state.contextStatus !== 'ready') {
            state.mutationError = 'Muat data layanan sebelum menyimpan pilihan.';
            return false;
        }
        const session = state.context.current_session;
        if (!session && phase === 'return') {
            state.mutationError = 'Simpan layanan berangkat terlebih dahulu.';
            return false;
        }
        const payload: ServiceSelection = {
            passenger_id: selection.passenger_id,
            vehicle_id: selection.vehicle_id,
            ...(phase === 'departure'
                ? { origin_type: selection.origin_type ?? '' }
                : { destination_type: selection.destination_type ?? '' }),
        };
        return mutate(
            () =>
                session
                    ? transport.selectService(session.id, phase, {
                          ...payload,
                          lock_version: selection.lock_version ?? session.lock_version,
                      })
                    : transport.createSession(payload),
            phase === 'departure' ? 'Layanan berangkat tersimpan.' : 'Layanan pulang tersimpan.',
            session === null,
        );
    }

    async function addNote(sessionId: string, phase: ServicePhase, body: string): Promise<boolean> {
        const session =
            latestSessions.get(sessionId) ??
            (state.detail?.id === sessionId ? state.detail : null) ??
            (state.context?.current_session?.id === sessionId
                ? state.context.current_session
                : null) ??
            state.history.find((item) => item.id === sessionId);
        if (!session) {
            state.mutationError = 'Muat rincian sesi sebelum menambahkan catatan.';
            return false;
        }
        return mutate(
            () =>
                transport.addNote(sessionId, {
                    phase,
                    body: body.trim(),
                    lock_version: session.lock_version,
                }),
            'Catatan tersimpan.',
        );
    }

    return { loadContext, loadHistory, loadDetail, saveService, addNote, reset };
}
