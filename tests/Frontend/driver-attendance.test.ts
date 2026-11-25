import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    createDriverAttendanceController,
    createDriverAttendanceState,
    formatAttendanceDuration,
    formatAttendanceTime,
    initialServiceSelection,
    plannedDeparture,
    serviceForPhase,
} from '../../resources/js/lib/driver-attendance.ts';
import type {
    AttendanceFailure,
    DriverAttendanceTransport,
} from '../../resources/js/lib/driver-attendance.ts';
import type {
    AttendanceHistoryPage,
    AttendanceService,
    AttendanceSession,
    DriverContext,
    ServiceSelection,
} from '../../resources/js/types/attendance.ts';

function session(id = '10', version = 1): AttendanceSession {
    return {
        id,
        driver: { id: '1', name: 'Driver A' },
        service_date: '2026-11-23',
        timezone: 'Asia/Jakarta',
        status: 'pending_departure',
        review_status: 'unreviewed',
        formula_version: 'v5',
        lock_version: version,
        return_available: false,
        missing_confirmations: { departure: true, return: true },
        calculated: {
            start_at: null,
            end_at: null,
            duration_seconds: null,
            duration_minutes: null,
        },
        recognized: {
            start_at: null,
            end_at: null,
            duration_seconds: null,
            duration_minutes: null,
        },
        services: [],
        notes: [],
        revisions: [],
        reviews: [],
    };
}

function service(
    phase: 'departure' | 'return',
    passengerId = '2',
    vehicleId = '5',
): AttendanceService {
    return {
        id: phase === 'departure' ? '11' : '12',
        work_session_id: '10',
        service_date: '2026-11-23',
        lock_version: 1,
        phase,
        passenger: { id: passengerId, name: 'User tersimpan' },
        driver: { id: '1', name: 'Driver A' },
        vehicle: { id: vehicleId, plate_number: 'B 1234 AST' },
        origin_type: phase === 'departure' ? 'AST' : null,
        destination_type: phase === 'return' ? 'MESS' : null,
        selected_at: '2026-11-22T22:00:01.000000Z',
        standard: {
            id: '100',
            version: 1,
            pickup_at: '2026-11-22T23:15:00.000000Z',
            outbound_minutes: 30,
            return_minutes: 25,
        },
        confirmation_type: phase === 'departure' ? 'BOARDED' : 'DROPPED_OFF',
        confirmation: null,
        can_confirm: false,
    };
}

function context(currentSession: AttendanceSession | null = null): DriverContext {
    return {
        server_time: '2026-11-22T22:00:00.000000Z',
        service_date: '2026-11-23',
        driver: {
            id: '1',
            name: 'Driver A',
            nik: '000001',
            default_origin_type: 'AST',
            default_return_destination_type: 'MESS',
            default_passenger_id: '2',
            default_vehicle_id: '5',
        },
        current_session: currentSession,
        passengers: [
            {
                id: '2',
                name: 'User AST',
                group: 'AST',
                standard_ambiguous: false,
                standard: {
                    id: '100',
                    version: 1,
                    pickup_at: '2026-11-22T23:15:00.000000Z',
                    outbound_minutes: 30,
                    return_minutes: 25,
                },
            },
            {
                id: '3',
                name: 'User MESS',
                group: 'MESS',
                standard: null,
                standard_ambiguous: false,
            },
        ],
        vehicles: [
            { id: '5', name: 'Mobil default', plate_number: 'B 1234 AST' },
            { id: '6', name: 'Mobil dipakai', plate_number: 'B 5678 AST' },
        ],
    };
}

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((resolvePromise, rejectPromise) => {
        resolve = resolvePromise;
        reject = rejectPromise;
    });
    return { promise, resolve, reject };
}

function failure(reason: unknown): AttendanceFailure {
    if (reason instanceof Error) return { message: reason.message, fields: {} };
    return reason as AttendanceFailure;
}

function harness(overrides: Partial<DriverAttendanceTransport> = {}) {
    const state = createDriverAttendanceState();
    let owner: string | null = 'account-1';
    let online = true;
    const transport: DriverAttendanceTransport = {
        context: async () => context(state.context?.current_session ?? null),
        history: async () => ({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }),
        detail: async (id) => session(id),
        csrf: async () => {},
        createSession: async () => {
            throw new Error('Unexpected write');
        },
        selectService: async () => {
            throw new Error('Unexpected write');
        },
        addNote: async () => {
            throw new Error('Unexpected write');
        },
        ...overrides,
    };
    const controller = createDriverAttendanceController(
        state,
        transport,
        () => owner,
        failure,
        () => online,
    );
    return {
        state,
        controller,
        ready(currentSession: AttendanceSession | null = session()) {
            state.context = context(currentSession);
            state.contextStatus = 'ready';
        },
        setOwner(value: string | null) {
            owner = value;
            controller.reset();
        },
        setOnline(value: boolean) {
            online = value;
        },
    };
}

const selection: ServiceSelection = { passenger_id: '2', vehicle_id: '5', origin_type: 'AST' };

test('authoritative times display seconds in WIB and identify overnight dates', () => {
    assert.equal(formatAttendanceTime('2026-11-22T22:30:01.000000Z', '2026-11-23'), '05:30:01 WIB');
    assert.equal(
        formatAttendanceTime('2026-11-23T17:15:02.000000Z', '2026-11-23'),
        '24 Nov 2026, 00:15:02 WIB',
    );
    assert.equal(
        formatAttendanceTime('2026-11-22T16:59:59.000000Z', '2026-11-23'),
        '22 Nov 2026, 23:59:59 WIB',
    );
    assert.equal(formatAttendanceTime(null), '—');
    assert.equal(formatAttendanceTime('invalid'), '—');
});

test('duration rounds display to the nearest minute and carries into hours', () => {
    assert.equal(formatAttendanceDuration(null), '—');
    assert.equal(formatAttendanceDuration(0), '0 menit');
    assert.equal(formatAttendanceDuration(3661), '1 jam 1 menit');
    assert.equal(formatAttendanceDuration(3661.125), '1 jam 1 menit');
    assert.equal(formatAttendanceDuration(59), '1 menit');
    assert.equal(formatAttendanceDuration(60), '1 menit');
    assert.equal(formatAttendanceDuration(0.000001), '0 menit');
    assert.equal(formatAttendanceDuration(29), '0 menit');
    assert.equal(formatAttendanceDuration(30), '1 menit');
    assert.equal(formatAttendanceDuration(3599), '1 jam');
    assert.equal(formatAttendanceDuration(-1), '—');
});

test('planned departure uses the supplied dated standard and preserves a configured zero', () => {
    const passenger = context().passengers[0]!;

    assert.equal(plannedDeparture(passenger, 'AST'), '2026-11-22T22:45:00.000Z');
    assert.equal(plannedDeparture(passenger, 'MESS'), '2026-11-22T23:15:00.000000Z');
    assert.equal(
        plannedDeparture(
            { ...passenger, standard: { ...passenger.standard!, outbound_minutes: 0 } },
            'AST',
        ),
        '2026-11-22T23:15:00.000Z',
    );
    assert.equal(
        plannedDeparture(
            { ...passenger, standard: { ...passenger.standard!, outbound_minutes: null } },
            'AST',
        ),
        null,
    );
    assert.equal(plannedDeparture({ ...passenger, standard: null }, 'MESS'), null);
    assert.equal(
        plannedDeparture(
            {
                ...passenger,
                standard: {
                    id: null,
                    version: null,
                    pickup_at: null,
                    outbound_minutes: 30,
                    return_minutes: null,
                },
            },
            'AST',
        ),
        null,
    );
    assert.equal(plannedDeparture({ ...passenger, standard_ambiguous: true }, 'AST'), null);
    assert.equal(plannedDeparture(passenger, ''), null);
});

test('unsaved phases use the one configured default User while return reuses the active departure vehicle', () => {
    const data = context(session());
    data.current_session!.services = [service('departure', '3', '6')];

    assert.equal(initialServiceSelection(data, 'departure').passenger_id, '3');
    assert.deepEqual(initialServiceSelection(data, 'return'), {
        passenger_id: '2',
        vehicle_id: '6',
        origin_type: 'AST',
        destination_type: 'MESS',
    });
    assert.equal(serviceForPhase(data.current_session, 'return'), null);
    assert.equal(serviceForPhase(null, 'departure'), null);
});

test('each saved phase keeps its own selection including inactive snapshot IDs', () => {
    const data = context(session());
    data.current_session!.services = [
        service('departure', '90', '91'),
        service('return', '92', '93'),
    ];

    assert.equal(initialServiceSelection(data, 'departure').passenger_id, '90');
    assert.equal(initialServiceSelection(data, 'departure').vehicle_id, '91');
    assert.equal(initialServiceSelection(data, 'return').passenger_id, '92');
    assert.equal(initialServiceSelection(data, 'return').vehicle_id, '93');
    assert.equal(initialServiceSelection(data, 'return').destination_type, 'MESS');
});

test('inactive or absent defaults stay blank without choosing the first active option', () => {
    const data = context();
    data.driver.default_passenger_id = 'inactive';
    data.driver.default_vehicle_id = null;
    data.driver.default_origin_type = null;
    data.driver.default_return_destination_type = null;

    for (const phase of ['departure', 'return'] as const) {
        assert.deepEqual(initialServiceSelection(data, phase), {
            passenger_id: '',
            vehicle_id: '',
            origin_type: '',
            destination_type: '',
        });
    }
});

test('departure default respects its origin group and return allows its independent group', () => {
    const data = context();
    data.driver.default_passenger_id = '3';

    assert.equal(initialServiceSelection(data, 'departure').passenger_id, '');
    assert.equal(initialServiceSelection(data, 'return').passenger_id, '3');
});

test('only the newest context read can replace displayed account data', async () => {
    const first = deferred<DriverContext>();
    const second = deferred<DriverContext>();
    let calls = 0;
    const app = harness({ context: () => (++calls === 1 ? first.promise : second.promise) });
    const firstRead = app.controller.loadContext();
    const secondRead = app.controller.loadContext();
    const newer = context(session('20'));
    second.resolve(newer);
    await secondRead;
    first.resolve(context(session('10')));
    await firstRead;

    assert.equal(app.state.context?.current_session?.id, '20');
    assert.equal(app.state.contextStatus, 'ready');
});

test('context history and detail read lanes do not cancel one another', async () => {
    const contextRead = deferred<DriverContext>();
    const historyRead = deferred<AttendanceHistoryPage>();
    const app = harness({ context: () => contextRead.promise, history: () => historyRead.promise });
    const loadingContext = app.controller.loadContext();
    const loadingHistory = app.controller.loadHistory(2);
    await app.controller.loadDetail('21');
    historyRead.resolve({
        data: [session('20')],
        meta: { current_page: 2, last_page: 3, total: 41 },
    });
    await loadingHistory;
    contextRead.resolve(context(session('22')));
    await loadingContext;

    assert.equal(app.state.detail?.id, '21');
    assert.equal(app.state.history[0]?.id, '20');
    assert.equal(app.state.historyMeta.current_page, 2);
    assert.equal(app.state.context?.current_session?.id, '22');
});

test('account reset clears personal state and rejects late reads from the previous account', async () => {
    const contextRead = deferred<DriverContext>();
    const detailRead = deferred<AttendanceSession>();
    const app = harness({ context: () => contextRead.promise, detail: () => detailRead.promise });
    app.ready();
    app.state.history = [session()];
    const readingContext = app.controller.loadContext();
    const readingDetail = app.controller.loadDetail('10');
    app.setOwner('account-2');
    contextRead.resolve(context(session()));
    detailRead.resolve(session());
    await Promise.all([readingContext, readingDetail]);

    assert.equal(app.state.context, null);
    assert.equal(app.state.detail, null);
    assert.deepEqual(app.state.history, []);
    assert.equal(app.state.contextStatus, 'idle');
    assert.equal(app.state.detailStatus, 'idle');
});

test('changing account during CSRF preparation prevents the write itself', async () => {
    const csrf = deferred<void>();
    let writes = 0;
    const app = harness({
        csrf: () => csrf.promise,
        selectService: async () => {
            writes++;
            return session();
        },
    });
    app.ready();
    const writing = app.controller.saveService('departure', selection);
    app.setOwner('account-2');

    assert.equal(app.state.saving, true);
    csrf.resolve();
    assert.equal(await writing, false);
    assert.equal(writes, 0);
    assert.equal(app.state.saving, false);
    assert.equal(app.state.context, null);
});

test('reset keeps an outstanding write locked and ignores its later success for the new account', async () => {
    const response = deferred<AttendanceSession>();
    let writes = 0;
    const app = harness({
        selectService: async () => {
            writes++;
            return response.promise;
        },
    });
    app.ready();
    const writing = app.controller.saveService('departure', selection);
    await Promise.resolve();
    app.setOwner('account-2');
    app.ready(session('30'));

    assert.equal(await app.controller.saveService('departure', selection), false);
    assert.equal(app.state.saving, true);
    response.resolve(session('10', 2));
    assert.equal(await writing, false);
    assert.equal(writes, 1);
    assert.equal(app.state.context?.current_session?.id, '30');
    assert.equal(app.state.notice, '');
    assert.equal(app.state.saving, false);
});

test('confirmed writes update each matching projection without calculating attendance', async () => {
    const saved = session('10', 2);
    saved.calculated.start_at = '2026-11-22T22:45:01.123456Z';
    saved.recognized.start_at = null;
    const app = harness({ selectService: async () => saved });
    app.ready();
    app.state.history = [session(), session('20')];
    await app.controller.loadDetail('10');

    assert.equal(await app.controller.saveService('departure', selection), true);
    assert.equal(app.state.context?.current_session?.lock_version, 2);
    assert.equal(app.state.detail?.lock_version, 2);
    assert.equal(app.state.history[0]?.lock_version, 2);
    assert.equal(app.state.history[1]?.id, '20');
    assert.equal(app.state.detail?.calculated.start_at, '2026-11-22T22:45:01.123456Z');
    assert.equal(app.state.detail?.recognized.start_at, null);
    assert.equal(app.state.detail?.recognized.duration_seconds, null);
    assert.equal(app.state.notice, 'Layanan berangkat tersimpan.');
});

test('a delayed read cannot roll a confirmed session back to an older lock version', async () => {
    const historyRead = deferred<AttendanceHistoryPage>();
    const detailRead = deferred<AttendanceSession>();
    const app = harness({
        history: () => historyRead.promise,
        detail: () => detailRead.promise,
        selectService: async () => session('10', 3),
    });
    app.ready();
    const loadingHistory = app.controller.loadHistory();
    const loadingDetail = app.controller.loadDetail('10');
    await app.controller.saveService('departure', selection);
    historyRead.resolve({
        data: [session('10', 1)],
        meta: { current_page: 1, last_page: 1, total: 1 },
    });
    detailRead.resolve(session('10', 1));
    await Promise.all([loadingHistory, loadingDetail]);

    assert.equal(app.state.history[0]?.lock_version, 3);
    assert.equal(app.state.detail?.lock_version, 3);
});

test('service writes whitelist the phase fields and preserve the form captured version', async () => {
    let payload: unknown;
    let sentPhase: unknown;
    const app = harness({
        selectService: async (_id, phase, input) => {
            payload = input;
            sentPhase = phase;
            return session('10', 4);
        },
    });
    app.ready(session('10', 3));

    assert.equal(
        await app.controller.saveService('return', {
            ...selection,
            destination_type: 'MESS',
            lock_version: 1,
        }),
        true,
    );
    assert.equal(sentPhase, 'return');
    assert.deepEqual(payload, {
        passenger_id: '2',
        vehicle_id: '5',
        destination_type: 'MESS',
        lock_version: 1,
    });
});

test('a delayed detail read failure cannot hide a newer confirmed mutation', async () => {
    const detailRead = deferred<AttendanceSession>();
    const app = harness({
        detail: () => detailRead.promise,
        selectService: async () => session('10', 2),
    });
    app.ready();
    const loadingDetail = app.controller.loadDetail('10');
    await app.controller.saveService('departure', selection);
    detailRead.reject(new Error('Koneksi terputus.'));
    await loadingDetail;

    assert.equal(app.state.detail?.lock_version, 2);
    assert.equal(app.state.detailStatus, 'ready');
    assert.equal(app.state.detailError, '');
});

test('first departure sends only selection and never a user-selected date or lock version', async () => {
    let payload: unknown;
    const app = harness({
        createSession: async (input) => {
            payload = input;
            return session('10', 1);
        },
    });
    app.ready(null);

    assert.equal(
        await app.controller.saveService('return', { ...selection, destination_type: 'AST' }),
        false,
    );
    assert.equal(
        await app.controller.saveService('departure', {
            ...selection,
            destination_type: 'MESS',
            lock_version: 99,
        }),
        true,
    );
    assert.deepEqual(payload, { passenger_id: '2', vehicle_id: '5', origin_type: 'AST' });
    assert.equal(app.state.context?.current_session?.id, '10');
});

test('422 errors preserve confirmed data and expose server field errors without retrying', async () => {
    let writes = 0;
    const errors = { passenger_id: ['User tidak aktif.'] };
    const app = harness({
        selectService: async () => {
            writes++;
            throw { message: 'Periksa pilihan.', fields: errors, status: 422 };
        },
    });
    app.ready();

    assert.equal(await app.controller.saveService('departure', selection), false);
    assert.equal(writes, 1);
    assert.equal(app.state.context?.current_session?.lock_version, 1);
    assert.deepEqual(app.state.fieldErrors, errors);
    assert.equal(app.state.mutationError, 'Periksa pilihan.');
    assert.equal(app.state.notice, '');
    assert.equal(app.state.saving, false);
});

test('409 requires an explicit successful reload and never resubmits after a background poll', async () => {
    let writes = 0;
    const app = harness({
        context: async () => context(session('10', 2)),
        selectService: async () => {
            if (++writes === 1) throw { message: 'Versi berbeda.', fields: {}, status: 409 };
            return session('10', 3);
        },
    });
    app.ready();

    assert.equal(await app.controller.saveService('departure', selection), false);
    await app.controller.loadContext(true);
    assert.equal(await app.controller.saveService('departure', selection), false);
    assert.equal(writes, 1);
    assert.match(app.state.mutationError, /Muat ulang/);
    await app.controller.loadContext();
    assert.equal(writes, 1);
    assert.equal(await app.controller.saveService('departure', selection), true);
    assert.equal(writes, 2);
});

test('offline submissions do not request CSRF or silently queue a write', async () => {
    let requests = 0;
    const app = harness({
        csrf: async () => {
            requests++;
        },
        selectService: async () => {
            requests++;
            return session();
        },
    });
    app.ready();
    app.setOnline(false);

    assert.equal(await app.controller.saveService('departure', selection), false);
    assert.equal(requests, 0);
    assert.equal(app.state.notice, '');
    assert.match(app.state.mutationError, /belum dikirim/);
});

test('notes use the loaded session version and expose only the confirmed server result', async () => {
    let payload: unknown;
    const saved = session('10', 4);
    saved.notes = [
        {
            id: '50',
            author_user_id: '1',
            phase: 'departure',
            body: 'Macet',
            created_at: '2026-11-22T22:00:01.000000Z',
        },
    ];
    const app = harness({
        detail: async () => session('10', 3),
        addNote: async (_id, input) => {
            payload = input;
            return saved;
        },
    });
    app.ready();
    await app.controller.loadDetail('10');

    assert.equal(await app.controller.addNote('10', 'departure', '  Macet  '), true);
    assert.deepEqual(payload, { phase: 'departure', body: 'Macet', lock_version: 3 });
    assert.equal(app.state.detail?.notes[0]?.id, '50');
    assert.equal(app.state.detail?.recognized.start_at, null);
});

test('history keeps server-side filters for pagination and drops them when account changes', async () => {
    const requests: unknown[] = [];
    const app = harness({
        history: async (page, filters) => {
            requests.push({ page, filters });
            return { data: [], meta: { current_page: page, last_page: 3, total: 41 } };
        },
    });

    await app.controller.loadHistory(1, { month: '2026-11', status: 'needs_review' });
    await app.controller.loadHistory(2);
    await app.controller.loadHistory(1, { month: '', status: '' });
    app.setOwner('account-2');
    await app.controller.loadHistory();

    assert.deepEqual(requests, [
        { page: 1, filters: { month: '2026-11', status: 'needs_review' } },
        { page: 2, filters: { month: '2026-11', status: 'needs_review' } },
        { page: 1, filters: {} },
        { page: 1, filters: {} },
    ]);
});

test('silent refresh retains useful context on failure and scoped missing detail has a recovery message', async () => {
    const app = harness({
        context: async () => {
            throw new Error('Jaringan terputus.');
        },
        detail: async () => {
            throw { status: 404, message: 'Not found', fields: {} };
        },
    });
    app.ready();

    await app.controller.loadContext(true);
    await app.controller.loadDetail('other-owner-session');

    assert.equal(app.state.context?.current_session?.id, '10');
    assert.equal(app.state.contextStatus, 'ready');
    assert.equal(app.state.contextError, 'Jaringan terputus.');
    assert.equal(app.state.detail, null);
    assert.equal(app.state.detailStatus, 'error');
    assert.equal(app.state.detailError, 'Layanan tidak ditemukan.');
});
