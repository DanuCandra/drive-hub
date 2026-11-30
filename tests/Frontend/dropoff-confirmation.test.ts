import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    canConfirmService,
    createServiceConfirmationAction,
    serviceConfirmationState,
    type ServiceConfirmationResult,
    type ServiceConfirmationInput,
} from '../../resources/js/lib/service-confirmation.ts';
import type { PortalService } from '../../resources/js/types/mobile-portal.ts';
const service = (): PortalService => ({
    id: 'return-1',
    phase: 'return',
    service_date: '2026-11-30',
    user_name: 'User pulang',
    driver_name: 'Driver',
    plate_number: 'H 1234 AA',
    origin_type: 'MESS',
    pickup_at: null,
    drive_in_at: '2026-11-30T09:00:00Z',
    boarded_at: null,
    dropped_off_at: null,
    can_confirm_dropoff: true,
});

test('dropoff requires actual return permission and cannot reuse boarding permission', () => {
    assert.equal(canConfirmService(service()), true);
    for (const change of [
        { can_confirm_dropoff: false },
        { can_confirm_dropoff: undefined, can_confirm_boarding: true },
        { drive_in_at: null },
        { dropped_off_at: '2026-11-30T09:30:00Z' },
        { phase: 'departure' as const },
    ])
        assert.equal(canConfirmService({ ...service(), ...change }), false);
});

test('return confirmation preserves exact evidence for unknown-response retry and clears only after server confirmation', async () => {
    const state = serviceConfirmationState();
    const inputs: ServiceConfirmationInput[] = [];
    let lost = true;
    let gpsCalls = 0;
    const result: ServiceConfirmationResult = {
        id: 'event',
        service_id: 'return-1',
        confirmed_at: '2026-11-30T09:30:00.000000Z',
        replayed: true,
    };
    const action = createServiceConfirmationAction(
        state,
        () => 'return-user',
        service,
        {
            gps: async () => {
                gpsCalls++;
                return {
                    latitude: -6.9,
                    longitude: 110.4,
                    accuracy_meters: 5,
                    captured_at: '2026-11-30T09:30:00.000Z',
                };
            },
            csrf: async () => {},
            send: async (id, input) => {
                assert.equal(id, 'return-1');
                inputs.push(input);
                if (lost) throw { message: 'Network lost' };
                return result;
            },
        },
        () => 'same-key',
        (reason) => reason as { message: string },
    );
    assert.equal(await action.submit(), null);
    assert.equal(state.confirmedAt, null);
    assert.ok(state.pending);
    lost = false;
    assert.equal((await action.submit())?.confirmed_at, result.confirmed_at);
    assert.deepEqual(inputs[0], inputs[1]);
    assert.equal(gpsCalls, 1);
    assert.equal(state.pending, null);
    assert.equal(await action.submit(), null);
});
