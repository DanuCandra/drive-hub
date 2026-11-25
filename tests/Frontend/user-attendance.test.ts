import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    createUserAttendanceController,
    createUserAttendanceState,
    userConfirmationStatus,
    type UserAttendanceTransport,
    type ConfirmationInput,
} from '../../resources/js/lib/user-attendance.ts';
import type { AttendanceService } from '../../resources/js/types/attendance.ts';

function service(version = 1): AttendanceService {
    return {
        id: '10',
        work_session_id: '1',
        service_date: '2026-11-24',
        lock_version: version,
        phase: 'departure',
        passenger: { id: '2', name: 'User' },
        driver: { id: '3', name: 'Driver' },
        vehicle: { id: '4', plate_number: 'H 1 AST' },
        origin_type: 'AST',
        destination_type: null,
        selected_at: '2026-11-23T22:00:00Z',
        standard: {
            id: '1',
            version: 1,
            pickup_at: '2026-11-23T23:00:00Z',
            outbound_minutes: 30,
            return_minutes: 45,
        },
        confirmation_type: 'BOARDED',
        confirmation: null,
        can_confirm: true,
    };
}
function confirmed(): AttendanceService {
    return {
        ...service(2),
        can_confirm: false,
        confirmation_state: 'confirmed',
        confirmation: {
            id: '7',
            type: 'BOARDED',
            confirmed_at: '2026-11-23T22:55:12.000000Z',
            received_at: '2026-11-23T22:55:12.000000Z',
            location: {
                status: 'permission_denied',
                latitude: null,
                longitude: null,
                accuracy_meters: null,
                captured_at: null,
            },
        },
    };
}
function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
}
const page = (rows = [service()]) => ({
    data: rows,
    meta: { current_page: 1, last_page: 1, total: rows.length },
    service_date: '2026-11-24',
});
function setup() {
    let owner: string | null = 'user-1';
    let network = true;
    let serial = 0;
    const memory = new Map<string, string>();
    const calls: ConfirmationInput[] = [];
    const state = createUserAttendanceState();
    const transport: UserAttendanceTransport = {
        list: async () => page(),
        detail: async () => service(),
        csrf: async () => {},
        confirm: async (_id, input) => {
            calls.push(structuredClone(input));
            return confirmed();
        },
    };
    const storage = {
        getItem: (key: string) => memory.get(key) ?? null,
        setItem: (key: string, value: string) => {
            memory.set(key, value);
        },
        removeItem: (key: string) => {
            memory.delete(key);
        },
    };
    const controller = createUserAttendanceController(
        state,
        transport,
        () => owner,
        (error) => ({
            message: error instanceof Error ? error.message : 'Gagal',
            status: (error as { status?: number })?.status,
        }),
        storage,
        () => `00000000-0000-4000-8000-${String(++serial).padStart(12, '0')}`,
        () => network,
    );
    return {
        state,
        transport,
        controller,
        memory,
        calls,
        storage,
        owner: (value: string | null) => {
            owner = value;
        },
        network: (value: boolean) => {
            network = value;
        },
    };
}
test('confirmation is only shown after server acceptance and retains exact raw timestamp', async () => {
    const f = setup();
    await f.controller.loadList('home');
    await f.controller.loadDetail('10');
    const pending = deferred<AttendanceService>();
    f.transport.confirm = async () => pending.promise;
    const operation = f.controller.confirm(service());
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(f.state.saving, true);
    assert.equal(f.state.notice, '');
    assert.equal(f.state.detail?.confirmation, null);
    pending.resolve(confirmed());
    assert.equal(await operation, true);
    assert.equal(f.state.detail?.confirmation?.confirmed_at, '2026-11-23T22:55:12.000000Z');
    assert.equal(f.state.home[0]?.confirmation?.id, '7');
    assert.equal(f.memory.size, 0);
});
test('network failure preserves the UUID and original version for retry without collecting location', async () => {
    const f = setup();
    f.transport.confirm = async (_id, input) => {
        f.calls.push(structuredClone(input));
        throw new Error('Network');
    };
    assert.equal(await f.controller.confirm(service()), false);
    const original = f.calls[0];
    assert.deepEqual(Object.keys(original).sort(), ['idempotency_key', 'lock_version']);
    assert.equal(f.state.notice, '');
    assert.equal(f.memory.size, 1);
    const state = createUserAttendanceState();
    const calls: ConfirmationInput[] = [];
    const retry = createUserAttendanceController(
        state,
        {
            ...f.transport,
            confirm: async (_id, input) => {
                calls.push(input);
                return confirmed();
            },
        },
        () => 'user-1',
        () => ({ message: 'Gagal' }),
        f.storage,
        () => {
            throw new Error('UUID must not change');
        },
    );
    assert.equal(await retry.confirm(service(3)), true);
    assert.deepEqual(calls[0], original);
    assert.equal(f.memory.size, 0);
});
test('offline and closed services never send a confirmation', async () => {
    const f = setup();
    f.network(false);
    assert.equal(await f.controller.confirm(service()), false);
    f.network(true);
    assert.equal(await f.controller.confirm({ ...service(), can_confirm: false }), false);
    assert.equal(f.calls.length, 0);
    assert.equal(f.memory.size, 0);
});
test('conflict requires explicit successful reload and silent polling cannot clear it', async () => {
    const f = setup();
    let posts = 0;
    f.transport.confirm = async () => {
        posts++;
        throw Object.assign(new Error('Changed'), { status: 409 });
    };
    await f.controller.confirm(service());
    await f.controller.loadList('home', 1, {}, true);
    await f.controller.confirm(service());
    assert.equal(posts, 1);
    f.transport.detail = async () => service(4);
    await f.controller.loadDetail('10');
    f.transport.confirm = async (_id, input) => {
        posts++;
        assert.equal(input.lock_version, 4);
        return confirmed();
    };
    assert.equal(await f.controller.confirm(service(4)), true);
    assert.equal(posts, 2);
});
test('new service selection does not reuse a previous selection attempt', async () => {
    const f = setup();
    f.transport.confirm = async (_id, input) => {
        f.calls.push(input);
        throw new Error('Network');
    };
    await f.controller.confirm(service());
    await f.controller.confirm({
        ...service(3),
        vehicle: { id: '9', plate_number: 'Other' },
        selected_at: '2026-11-24T00:00:00Z',
    });
    assert.notEqual(f.calls[0]?.idempotency_key, f.calls[1]?.idempotency_key);
    assert.equal(f.calls[1]?.lock_version, 3);
});
test('account changes invalidate reads and prevent writes after CSRF', async () => {
    const f = setup();
    const late = deferred<ReturnType<typeof page>>();
    f.transport.list = async () => late.promise;
    const reading = f.controller.loadList('home');
    f.owner('user-2');
    f.controller.reset();
    late.resolve(page());
    await reading;
    assert.equal(f.state.home.length, 0);
    f.transport.csrf = async () => {
        f.owner('user-3');
        f.controller.reset();
    };
    assert.equal(await f.controller.confirm(service()), false);
    assert.equal(f.calls.length, 0);
    assert.equal(f.state.saving, false);
});
test('duplicate clicks remain locked and late success from a signed-out account stays hidden', async () => {
    const f = setup();
    const pending = deferred<AttendanceService>();
    f.transport.confirm = async () => pending.promise;
    const first = f.controller.confirm(service());
    assert.equal(await f.controller.confirm(service()), false);
    await new Promise((resolve) => setImmediate(resolve));
    f.owner(null);
    f.controller.reset();
    assert.equal(f.state.saving, true);
    pending.resolve(confirmed());
    assert.equal(await first, false);
    assert.equal(f.state.notice, '');
    assert.equal(f.state.saving, false);
});

test('legacy pending GPS is not retransmitted by the current confirmation flow', async () => {
    const f = setup();
    f.memory.set('drivehub:user-confirmation:v1:user-1:10', JSON.stringify({
        owner: 'user-1', input: { lock_version: 1, idempotency_key: 'old-key',
            location: { status: 'available', latitude: -6.1, longitude: 110.4 } },
    }));
    assert.equal(await f.controller.confirm(service()), true);
    assert.deepEqual(Object.keys(f.calls[0]).sort(), ['idempotency_key', 'lock_version']);
    assert.notEqual(f.calls[0].idempotency_key, 'old-key');
});

test('unavailable local storage prevents an unprotected write and releases the busy state', async () => {
    const f = setup();
    f.storage.setItem = () => {
        throw new Error('Quota exceeded');
    };
    assert.equal(await f.controller.confirm(service()), false);
    assert.equal(f.calls.length, 0);
    assert.equal(f.state.saving, false);
    assert.match(f.state.mutationError, /penyimpanan/);
});
test('a read started before successful confirmation cannot undo the accepted projection', async () => {
    const f = setup();
    await f.controller.loadList('home');
    const late = deferred<ReturnType<typeof page>>();
    f.transport.list = async () => late.promise;
    const read = f.controller.loadList('home', 1, {}, true);
    await f.controller.confirm(service());
    late.resolve(page());
    await read;
    assert.equal(f.state.home[0]?.confirmation?.id, '7');
});
test('history forwards server filters and missing detail reports a recoverable message', async () => {
    const f = setup();
    f.transport.list = async (scope, pageNumber, filters) => {
        assert.equal(scope, 'history');
        assert.equal(pageNumber, 2);
        assert.deepEqual(filters, { month: '2026-11', status: 'confirmed' });
        return page([]);
    };
    await f.controller.loadList('history', 2, { month: '2026-11', status: 'confirmed' });
    assert.equal(f.state.historyStatus, 'ready');
    f.transport.detail = async () => {
        throw { status: 404 };
    };
    await f.controller.loadDetail('99');
    assert.equal(f.state.detail, null);
    assert.equal(f.state.detailError, 'Layanan tidak ditemukan.');
});
test('retry payload only reuses confirmation identifiers even if local data contains coordinates', async () => {
    const f = setup();
    f.transport.confirm = async () => { throw new Error('Network'); };
    await f.controller.confirm(service());
    const [key, raw] = [...f.memory.entries()][0];
    const saved = JSON.parse(raw);
    saved.input.location = { status: 'available', latitude: -6.1, longitude: 110.4 };
    f.memory.set(key, JSON.stringify(saved));
    f.transport.confirm = async (_id, input) => { f.calls.push(input); return confirmed(); };
    assert.equal(await f.controller.confirm(service()), true);
    assert.deepEqual(f.calls[0], {
        lock_version: saved.input.lock_version, idempotency_key: saved.input.idempotency_key,
    });
});
test('status distinguishes confirmed, closed and awaiting departure', () => {
    assert.equal(userConfirmationStatus(confirmed()), 'Tercatat');
    assert.equal(
        userConfirmationStatus({ ...service(), confirmation_state: 'closed' }),
        'Konfirmasi ditutup',
    );
    assert.equal(
        userConfirmationStatus({ ...service(), confirmation_state: 'waiting_departure' }),
        'Menunggu Berangkat',
    );
});
