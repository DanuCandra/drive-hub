import assert from 'node:assert/strict';
import { test } from 'node:test';
import { reactive, watch } from 'vue';
import { createWorkRefreshGuard } from '../../resources/js/lib/work-refresh.ts';
import {
    createDriverNoteAction,
    driverNoteState,
    type DriverNoteInput,
} from '../../resources/js/lib/driver-notes.ts';

test('home refresh preserves busy and uncertain note evidence until exact retry succeeds', async () => {
    const state = reactive(driverNoteState());
    state.body = 'Menunggu User';
    let refreshes = 0;
    const guard = createWorkRefreshGuard(async () => {
        refreshes++;
    });
    const stop = watch(
        () => state.busy || !!state.pending,
        (active) => guard.lock('note', active),
        { flush: 'sync', immediate: true },
    );
    let release!: () => void;
    const waiting = new Promise<void>((resolve) => {
        release = resolve;
    });
    let lost = true;
    const requests: DriverNoteInput[] = [];
    const action = createDriverNoteAction(
        state,
        () => ({ owner: 'driver', session: '1', phase: 'return', available: true }),
        {
            csrf: async () => {},
            send: async (_session, input) => {
                requests.push(input);
                await waiting;
                if (lost) throw { message: 'Connection lost' };
                return {
                    id: 'note',
                    phase: input.phase,
                    body: input.body,
                    created_at: '2026-11-30T10:00:00Z',
                };
            },
        },
        () => 'original-key',
        (reason) => reason as { message: string },
    );
    const saving = action.save();
    assert.equal(await guard.run(), false);
    release();
    await saving;
    assert.equal(state.busy, false);
    assert.equal(state.pending?.idempotency_key, 'original-key');
    assert.equal(await guard.run(), false);
    assert.equal(refreshes, 0);
    lost = false;
    await action.save();
    assert.deepEqual(requests[0], requests[1]);
    assert.equal(await guard.run(), true);
    assert.equal(refreshes, 1);
    stop();
});

test('independent mutation and draft locks do not release each other and refresh recovers after failure', async () => {
    let calls = 0;
    const guard = createWorkRefreshGuard(async () => {
        calls++;
        if (calls === 1) throw new Error('Offline');
    });
    guard.lock('draft', true);
    guard.lock('clock-out', true);
    guard.lock('clock-out', false);
    assert.equal(await guard.run(), false);
    guard.lock('draft', false);
    await assert.rejects(guard.run(), /Offline/);
    assert.equal(await guard.run(), true);
    guard.lock('old-account', true);
    guard.clear();
    assert.equal(await guard.run(), true);
});
