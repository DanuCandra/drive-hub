import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    clockOutState,
    canClockOut,
    createClockOutAction,
    type ClockOutInput,
    type ClockOutResult,
} from '../../resources/js/lib/clock-out.ts';
import type { PortalOverview } from '../../resources/js/types/mobile-portal.ts';

const fix = {
    latitude: -6.9,
    longitude: 110.4,
    accuracy_meters: 5,
    captured_at: '2026-11-27T23:00:00.000Z',
};
function service(): NonNullable<PortalOverview['attendance']> {
    return {
        id: '1',
        service_date: '2026-11-30',
        status: 'open',
        clock_in_at: '2026-11-29T22:15:00Z',
        clock_out_at: null,
        start_at: '2026-11-29T22:30:00Z',
        end_at: null,
        duration_minutes: null,
        early_status: null,
        can_clock_out: true,
    };
}
function fixture() {
    const state = clockOutState();
    let owner: string | null = 'user-1';
    let current = service();
    const inputs: ClockOutInput[] = [];
    let gpsCalls = 0;
    let failure: { status?: number; message: string } | null = null;
    let waitGps: Promise<void> | null = null;
    let waitCsrf: Promise<void> | null = null;
    let waitSend: Promise<void> | null = null;
    const result: ClockOutResult = {
        id: '9',
        work_session_id: '1',
        clock_out_at: '2026-11-30T10:30:00.000000Z',
        end_at: '2026-11-30T10:30:00.000000Z',
        duration_minutes: 720,
        location: null,
        location_status: 'outside',
        replayed: false,
    };
    const action = createClockOutAction(
        state,
        () => owner,
        () => current,
        {
            gps: async () => {
                gpsCalls++;
                if (waitGps) await waitGps;
                return fix;
            },
            csrf: async () => {
                if (waitCsrf) await waitCsrf;
            },
            send: async (_id, input) => {
                inputs.push(input);
                if (waitSend) await waitSend;
                if (failure) throw failure;
                return result;
            },
        },
        () => 'same-uuid',
        (error) => error as { status?: number; message: string },
    );
    return {
        state,
        action,
        inputs,
        result,
        gpsCalls: () => gpsCalls,
        setOwner: (value: string | null) => {
            owner = value;
        },
        setService: (value: NonNullable<PortalOverview['attendance']>) => {
            current = value;
        },
        fail: (value: typeof failure) => {
            failure = value;
        },
        waitGps: (value: Promise<void>) => {
            waitGps = value;
        },
        waitCsrf: (value: Promise<void>) => {
            waitCsrf = value;
        },
        waitSend: (value: Promise<void>) => {
            waitSend = value;
        },
    };
}
const deferred = () => {
    let resolve!: () => void;
    const promise = new Promise<void>((done) => {
        resolve = done;
    });
    return { promise, resolve };
};

test('clock out requires an open clocked in session and server permission', () => {
    assert.equal(canClockOut(service()), true);
    for (const change of [
        { status: 'completed' as const },
        { clock_in_at: null },
        { clock_out_at: '2026-11-30T10:30:00Z' },
        { can_clock_out: false },
        { can_clock_out: undefined },
    ])
        assert.equal(canClockOut({ ...service(), ...change }), false);
});

test('success preserves fresh GPS, records confirmed time and prevents duplicate clicks', async () => {
    const f = fixture();
    const wait = deferred();
    f.waitGps(wait.promise);
    const first = f.action.submit();
    assert.equal(f.state.busy, true);
    assert.equal(await f.action.submit(), null);
    wait.resolve();
    assert.equal((await first)?.work_session_id, '1');
    assert.deepEqual(f.inputs[0], { ...fix, idempotency_key: 'same-uuid' });
    assert.equal(f.state.confirmedAt, f.result.clock_out_at);
    assert.equal(f.state.busy, false);
    assert.equal(await f.action.submit(), null);
    assert.equal(f.inputs.length, 1);
});

test('uncertain network failure retains exact evidence and key for retry without acquiring another position', async () => {
    const f = fixture();
    f.fail({ message: 'Network lost' });
    assert.equal(await f.action.submit(), null);
    assert.equal(f.state.confirmedAt, null);
    assert.ok(f.state.pending);
    assert.match(f.state.error, /belum dapat dipastikan/);
    f.fail(null);
    await f.action.submit();
    assert.deepEqual(f.inputs[0], f.inputs[1]);
    assert.equal(f.gpsCalls(), 1);
});

test('server validation clears a rejected attempt so the next click can capture fresh GPS', async () => {
    const f = fixture();
    f.fail({ status: 422, message: 'GPS sudah tidak mutakhir.' });
    await f.action.submit();
    assert.equal(f.state.pending, null);
    assert.equal(f.state.error, 'GPS sudah tidak mutakhir.');
    f.fail(null);
    await f.action.submit();
    assert.equal(f.gpsCalls(), 2);
});

test('account changes after GPS or CSRF stop the write', async () => {
    for (const phase of ['gps', 'csrf'] as const) {
        const f = fixture();
        const wait = deferred();
        if (phase === 'gps') f.waitGps(wait.promise);
        else f.waitCsrf(wait.promise);
        const pending = f.action.submit();
        await Promise.resolve();
        f.setOwner('user-2');
        wait.resolve();
        assert.equal(await pending, null);
        assert.equal(f.inputs.length, 0);
        assert.equal(f.state.confirmedAt, null);
        assert.equal(f.state.busy, false);
    }
});

test('selection changes and late responses cannot confirm another session or account', async () => {
    const f = fixture();
    const wait = deferred();
    f.waitSend(wait.promise);
    const pending = f.action.submit();
    await Promise.resolve();
    await Promise.resolve();
    await Promise.resolve();
    f.setService({ ...service(), id: '2' });
    f.action.clear();
    wait.resolve();
    assert.equal(await pending, null);
    assert.equal(f.state.confirmedAt, null);
    assert.equal(f.state.pending, null);
});

test('an unexpected session response never invents successful clock out', async () => {
    const f = fixture();
    f.result.work_session_id = 'another-service';
    assert.equal(await f.action.submit(), null);
    assert.equal(f.state.confirmedAt, null);
    assert.ok(f.state.pending);
});

test('invalid server duration never reports a completed clock out', async () => {
    for (const duration of [-1, 1.5, NaN]) {
        const f = fixture();
        f.result.duration_minutes = duration;
        assert.equal(await f.action.submit(), null);
        assert.equal(f.state.confirmedAt, null);
        assert.ok(f.state.pending);
    }
});

test('GPS failure leaves no pending request and enables a fresh retry', async () => {
    const state = clockOutState();
    let sends = 0;
    const action = createClockOutAction(
        state,
        () => 'driver',
        service,
        {
            gps: async () => {
                throw { message: 'Aktifkan lokasi HP.' };
            },
            csrf: async () => {},
            send: async () => {
                sends++;
                throw new Error('Unexpected send');
            },
        },
        () => 'uuid',
        (error) => error as { message: string },
    );
    assert.equal(await action.submit(), null);
    assert.equal(sends, 0);
    assert.equal(state.pending, null);
    assert.equal(state.busy, false);
    assert.equal(state.error, 'Aktifkan lokasi HP.');
});
