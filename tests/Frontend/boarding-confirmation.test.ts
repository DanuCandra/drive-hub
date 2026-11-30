import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    serviceConfirmationState,
    canConfirmService,
    createServiceConfirmationAction,
    type ServiceConfirmationInput,
    type ServiceConfirmationResult,
} from '../../resources/js/lib/service-confirmation.ts';
import type { PortalService } from '../../resources/js/types/mobile-portal.ts';

const fix = {
    latitude: -6.9,
    longitude: 110.4,
    accuracy_meters: 5,
    captured_at: '2026-11-27T23:00:00.000Z',
};
function service(): PortalService {
    return {
        id: '1',
        phase: 'departure',
        service_date: '2026-11-28',
        user_name: 'Andreas',
        driver_name: 'Anang',
        plate_number: 'H 1234 AA',
        origin_type: 'AST',
        pickup_at: null,
        drive_in_at: '2026-11-27T22:30:00Z',
        boarded_at: null,
        dropped_off_at: null,
        can_confirm_boarding: true,
    };
}
function fixture() {
    const state = serviceConfirmationState();
    let owner: string | null = 'user-1';
    let current = service();
    const inputs: ServiceConfirmationInput[] = [];
    let gpsCalls = 0;
    let failure: { status?: number; message: string } | null = null;
    let waitGps: Promise<void> | null = null;
    let waitCsrf: Promise<void> | null = null;
    let waitSend: Promise<void> | null = null;
    const result: ServiceConfirmationResult = {
        id: '9',
        service_id: '1',
        confirmed_at: '2026-11-27T23:00:00.000000Z',
        replayed: false,
    };
    const action = createServiceConfirmationAction(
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
        setService: (value: PortalService) => {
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

test('boarding requires the actual departure permission and an unconfirmed Drive In', () => {
    assert.equal(canConfirmService(service()), true);
    for (const change of [
        { phase: 'return' as const },
        { drive_in_at: null },
        { boarded_at: '2026-11-28T00:00:00Z' },
        { can_confirm_boarding: false },
        { can_confirm_boarding: undefined },
    ])
        assert.equal(canConfirmService({ ...service(), ...change }), false);
});

test('success preserves fresh GPS, records confirmed time and prevents duplicate clicks', async () => {
    const f = fixture();
    const wait = deferred();
    f.waitGps(wait.promise);
    const first = f.action.submit();
    assert.equal(f.state.busy, true);
    assert.equal(await f.action.submit(), null);
    wait.resolve();
    assert.equal((await first)?.service_id, '1');
    assert.deepEqual(f.inputs[0], { ...fix, idempotency_key: 'same-uuid' });
    assert.equal(f.state.confirmedAt, f.result.confirmed_at);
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

test('selection changes and late responses cannot confirm another service or account', async () => {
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

test('an unexpected service response never invents successful boarding', async () => {
    const f = fixture();
    f.result.service_id = 'another-service';
    assert.equal(await f.action.submit(), null);
    assert.equal(f.state.confirmedAt, null);
    assert.ok(f.state.pending);
});
