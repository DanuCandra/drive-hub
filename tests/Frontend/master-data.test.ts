import test from 'node:test';
import assert from 'node:assert/strict';
import { masterPayload } from '../../resources/js/lib/master-data.ts';

test('unconfigured travel standards stay null while configured zero stays zero', () => {
    const payload = masterPayload('standards', { outbound_minutes: '', return_minutes: 0, pickup_time: '06:00', origin_type: 'AST' });
    assert.equal(payload.outbound_minutes, null);
    assert.equal(payload.return_minutes, 0);
    assert.equal(payload.pickup_time, '06:00');
});

test('MESS standards have no travel offsets and forms do not send location, validity or version fields', () => {
    const payload = masterPayload('standards', {
        passenger_id: '7', origin_type: 'MESS', pickup_time: '06:00',
        outbound_minutes: 30, return_minutes: 45, ast_location_id: '3',
        effective_from: '2026-01-01', effective_until: '2026-12-31', version: 1,
    });
    assert.deepEqual(payload, {
        passenger_id: '7', origin_type: 'MESS', pickup_time: '06:00',
        outbound_minutes: 0, return_minutes: 0,
    });
});

test('driver default payload does not submit identity or alter the passenger default driver', () => {
    const payload = masterPayload('drivers', { name: 'Driver', id: '15', role: 'it', default_passenger_id: '9', default_driver_id: '99', default_origin_type: 'AST', default_return_destination_type: 'MESS' });
    assert.equal(payload.default_passenger_id, '9');
    assert.equal(payload.default_return_destination_type, 'MESS');
    assert.equal(payload.default_driver_id, undefined);
    assert.equal(payload.role, undefined);
    assert.equal(payload.id, undefined);
});

test('account deactivation remains boolean and NIK retains leading zeroes', () => {
    const payload = masterPayload('accounts', { nik: '000007', is_active: false, email: '' });
    assert.equal(payload.nik, '000007');
    assert.equal(payload.is_active, false);
    assert.equal(payload.email, null);
});
