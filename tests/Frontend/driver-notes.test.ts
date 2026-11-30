import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    driverNoteState,
    appendDriverNote,
    normalizeDriverNote,
    createDriverNoteAction,
    type DriverNoteInput,
} from '../../resources/js/lib/driver-notes.ts';
import type { DriverServiceNote } from '../../resources/js/types/mobile-portal.ts';
import type { PortalService } from '../../resources/js/types/mobile-portal.ts';

test('a saved note stays in the portal projection across phase remounts and is merged only once', () => {
    const departure = {
        id: 'departure',
        phase: 'departure',
        notes: [],
    } as unknown as PortalService;
    const returning = { id: 'return', phase: 'return', notes: [] } as unknown as PortalService;
    const note: DriverServiceNote = {
        id: '1',
        phase: 'departure',
        body: 'Menunggu User.',
        created_at: '2026-11-28T00:00:00Z',
    };
    const portal = appendDriverNote([departure, returning], departure.id, note);
    assert.deepEqual(portal.find((service) => service.id === 'departure')?.notes, [note]);
    assert.deepEqual(portal.find((service) => service.id === 'return')?.notes, []);
    assert.equal(appendDriverNote(portal, departure.id, note)[0]?.notes?.length, 1);
    assert.deepEqual(appendDriverNote([returning], returning.id, note)[0]?.notes, []);
});

function fixture() {
    const state = driverNoteState();
    state.body = '  Menunggu User.  ';
    let owner: string | null = 'driver-1';
    let phase: 'departure' | 'return' = 'departure';
    let available = true;
    let csrfGate: Promise<void> | null = null;
    let sendGate: Promise<void> | null = null;
    let error: { message: string; status?: number } | null = null;
    const inputs: DriverNoteInput[] = [];
    const result: DriverServiceNote = {
        id: '1',
        phase: 'departure',
        body: 'Menunggu User.',
        created_at: '2026-11-28T00:00:00.000Z',
    };
    let sequence = 0;
    const action = createDriverNoteAction(
        state,
        () => ({ owner, session: '1', phase, available }),
        {
            csrf: async () => {
                if (csrfGate) await csrfGate;
            },
            send: async (_session, input) => {
                inputs.push(input);
                if (sendGate) await sendGate;
                if (error) throw error;
                return result;
            },
        },
        () => `key-${++sequence}`,
        (reason) => reason as { message: string; status?: number },
    );
    return {
        state,
        action,
        inputs,
        result,
        owner: (value: string | null) => {
            owner = value;
        },
        phase: (value: typeof phase) => {
            phase = value;
        },
        available: (value: boolean) => {
            available = value;
        },
        csrf: (value: Promise<void>) => {
            csrfGate = value;
        },
        send: (value: Promise<void>) => {
            sendGate = value;
        },
        fail: (value: typeof error) => {
            error = value;
        },
    };
}
function deferred() {
    let resolve!: () => void;
    const promise = new Promise<void>((done) => {
        resolve = done;
    });
    return { promise, resolve };
}

test('notes normalize outer whitespace and line endings without changing the explanation', () => {
    assert.equal(normalizeDriverNote(' \r\nMenunggu.\r\nDi lobi. \r'), 'Menunggu.\nDi lobi.');
});

test('empty optional notes make no request and busy clicks cannot duplicate a save', async () => {
    const f = fixture();
    f.state.body = ' \n\t';
    await f.action.save();
    assert.equal(f.inputs.length, 0);
    f.state.body = 'Menunggu User.';
    const gate = deferred();
    f.csrf(gate.promise);
    const save = f.action.save();
    assert.equal(f.state.busy, true);
    assert.equal(await f.action.save(), null);
    gate.resolve();
    assert.equal((await save)?.body, 'Menunggu User.');
    assert.equal(f.state.body, '');
    assert.equal(f.inputs.length, 1);
});

test('uncertain failures keep the exact note and key, and retry clears the draft only after success', async () => {
    const f = fixture();
    f.fail({ message: 'Network error' });
    assert.equal(await f.action.save(), null);
    assert.equal(f.state.body, '  Menunggu User.  ');
    assert.match(f.state.error, /belum dapat dipastikan/);
    assert.ok(f.state.pending);
    f.fail(null);
    await f.action.save();
    assert.deepEqual(f.inputs[0], f.inputs[1]);
    assert.equal(f.state.body, '');
});

test('validation preserves draft text and permits a corrected request with a fresh key', async () => {
    const f = fixture();
    f.fail({ status: 422, message: 'Invalid' });
    await f.action.save();
    assert.equal(f.state.pending, null);
    assert.equal(f.state.body, '  Menunggu User.  ');
    f.state.body = 'Menunggu selesai rapat.';
    f.result.body = f.state.body;
    f.fail(null);
    await f.action.save();
    assert.notEqual(f.inputs[0]!.idempotency_key, f.inputs[1]!.idempotency_key);
});

test('account or phase changes after CSRF prevent saving into another context', async () => {
    for (const changed of ['owner', 'phase'] as const) {
        const f = fixture();
        const gate = deferred();
        f.csrf(gate.promise);
        const save = f.action.save();
        if (changed === 'owner') f.owner('driver-2');
        else f.phase('return');
        gate.resolve();
        assert.equal(await save, null);
        assert.equal(f.inputs.length, 0);
        assert.equal(f.state.busy, false);
    }
});

test('clearing an unmounted action suppresses late success and discards its draft', async () => {
    const f = fixture();
    const gate = deferred();
    f.send(gate.promise);
    const save = f.action.save();
    await Promise.resolve();
    f.action.clear();
    gate.resolve();
    assert.equal(await save, null);
    assert.equal(f.state.pending, null);
    assert.equal(f.state.body, '');
});

test('unavailable phases and malformed success results cannot claim a saved note', async () => {
    const f = fixture();
    f.available(false);
    assert.equal(await f.action.save(), null);
    assert.equal(f.inputs.length, 0);
    f.available(true);
    f.result.phase = 'return';
    assert.equal(await f.action.save(), null);
    assert.ok(f.state.pending);
    assert.notEqual(f.state.body, '');
});
