import assert from 'node:assert/strict';
import { test } from 'node:test';
import { prototypeAccounts } from '../../resources/js/mocks/prototype.ts';
import {
    createWorkSession,
    selectReturnService,
    createScheduleRequest,
    cancelScheduleRequest,
    parsePrototypeData,
} from '../../resources/js/lib/prototype.ts';
import {
    userServices,
    currentUserServices,
    confirmUserService,
    userServiceStatus,
} from '../../resources/js/lib/user-portal.ts';
const driver = prototypeAccounts[0]!;
const agus = prototypeAccounts[2]!;
const omura = prototypeAccounts[3]!;
const at = (time: string) => `2026-11-20T${time}:00+07:00`;
const standard = { pickupAt: at('06:00'), outboundMinutes: 30, returnMinutes: 35, version: 'test' };
function session() {
    return createWorkSession(
        driver,
        { userId: agus.id, vehicleId: 'avanza', origin: 'AST', serviceDate: '2026-11-20' },
        standard,
        [],
        at('05:00'),
        's',
    );
}
test('User sees only their current phase, and replacing return User revokes previous access', () => {
    const first = selectReturnService(session(), driver, omura.id, standard, at('17:00'), 'MESS');
    assert.deepEqual(
        userServices([first], agus.id).map((s) => s.phase),
        ['departure'],
    );
    assert.deepEqual(
        userServices([first], omura.id).map((s) => s.phase),
        ['return'],
    );
    assert.deepEqual(userServices([first], 'unrelated'), []);
    const replaced = selectReturnService(first, driver, agus.id, standard, at('17:30'), 'AST');
    assert.deepEqual(userServices([replaced], omura.id), []);
    assert.equal(userServices([replaced], agus.id).length, 2);
});
test('User confirms only owned phases, in order, without duplicate or Driver confirmation', () => {
    const selected = selectReturnService(session(), driver, omura.id, standard, at('17:00'), 'AST');
    assert.equal(
        userServiceStatus(userServices([selected], omura.id)[0]!),
        'Menunggu layanan berangkat',
    );
    assert.throws(
        () => confirmUserService(selected, omura, 'DROPPED_OFF', at('18:30'), 'drop'),
        /berangkat belum/,
    );
    assert.throws(
        () => confirmUserService(selected, omura, 'BOARDED', at('05:55'), 'board'),
        /User yang dilayani/,
    );
    assert.throws(
        () => confirmUserService(selected, driver, 'BOARDED', at('05:55'), 'board'),
        /User yang dilayani/,
    );
    const morning = confirmUserService(selected, agus, 'BOARDED', at('05:55'), 'board');
    assert.throws(
        () => confirmUserService(morning, agus, 'BOARDED', at('06:00'), 'again'),
        /sudah tersimpan/,
    );
    assert.throws(
        () => confirmUserService(morning, agus, 'DROPPED_OFF', at('18:30'), 'drop'),
        /User yang dilayani/,
    );
    const returned = confirmUserService(morning, omura, 'DROPPED_OFF', at('18:30'), 'drop');
    assert.equal(returned.calculated.startAt, '2026-11-19T22:25:00.000Z');
    assert.equal(returned.calculated.endAt, '2026-11-20T12:05:00.000Z');
    assert.equal(selected.confirmations.length, 0);
});
test('User home retains pending overnight phases but moves previous confirmed phases to history', () => {
    const morning = confirmUserService(session(), agus, 'BOARDED', at('06:00'), 'board');
    const selected = selectReturnService(morning, driver, omura.id, standard, at('17:00'), 'MESS');
    assert.equal(currentUserServices(userServices([selected], agus.id), '2026-11-21').length, 0);
    assert.equal(currentUserServices(userServices([selected], omura.id), '2026-11-21').length, 1);
    assert.equal(currentUserServices(userServices([selected], agus.id), '2026-11-20').length, 1);
});
const input = () => ({
    serviceDate: '2026-11-21',
    targetTime: '05:30',
    reason: 'Perjalanan ke bandara',
});
test('schedule request snapshots reference and persists independently without changing session evidence', () => {
    const original = session();
    const request = createScheduleRequest(agus, input(), '06:00', [], at('10:00'), 'r');
    assert.equal(request.status, 'pending');
    assert.equal(request.referencePickupTime, '06:00');
    const data = { version: 5 as const, sessions: [original], requests: [request] };
    assert.deepEqual(parsePrototypeData(JSON.stringify(data)), data);
    assert.equal(original.standard.pickupAt, at('06:00'));
    assert.equal(original.confirmations.length, 0);
    assert.deepEqual(original.calculated, { startAt: null, endAt: null, durationMinutes: null });
});
test('requests reject past/invalid dates, non-earlier times, blank/long reasons, wrong role and duplicate pending dates', () => {
    for (const patch of [
        { serviceDate: '2026-11-19' },
        { serviceDate: '2026-02-30' },
        { targetTime: '06:00' },
        { targetTime: '25:00' },
        { reason: '  ' },
        { reason: 'x'.repeat(501) },
    ]) {
        assert.throws(() =>
            createScheduleRequest(agus, { ...input(), ...patch }, '06:00', [], at('10:00'), 'r'),
        );
    }
    assert.throws(
        () => createScheduleRequest(driver, input(), '06:00', [], at('10:00'), 'r'),
        /User/,
    );
    const first = createScheduleRequest(agus, input(), '06:00', [], at('10:00'), 'r');
    assert.throws(
        () => createScheduleRequest(agus, input(), '06:00', [first], at('11:00'), 'two'),
        /Masih ada permintaan/,
    );
    assert.equal(
        createScheduleRequest(omura, input(), '06:00', [first], at('11:00'), 'other').userId,
        omura.id,
    );
});
test('only request owner cancels, preserving reason/history and allowing a replacement', () => {
    const first = createScheduleRequest(agus, input(), '06:00', [], at('10:00'), 'r');
    assert.throws(() => cancelScheduleRequest(first, omura, at('11:00')), /tidak tersedia/);
    assert.throws(() => cancelScheduleRequest(first, driver, at('11:00')), /tidak tersedia/);
    const cancelled = cancelScheduleRequest(first, agus, at('11:00'));
    assert.equal(first.status, 'pending');
    assert.equal(cancelled.reason, first.reason);
    assert.equal(cancelled.cancelledAt, at('11:00'));
    assert.throws(() => cancelScheduleRequest(cancelled, agus, at('12:00')), /sudah dibatalkan/);
    assert.equal(
        createScheduleRequest(agus, input(), '06:00', [cancelled], at('12:00'), 'two').status,
        'pending',
    );
});
test('request storage rejects malformed and duplicate records while legacy storage stays compatible', () => {
    const request = createScheduleRequest(agus, input(), '06:00', [], at('10:00'), 'r');
    assert.throws(
        () =>
            parsePrototypeData(
                JSON.stringify({ version: 5, sessions: [], requests: [request, request] }),
            ),
        /duplikat/,
    );
    assert.throws(() =>
        parsePrototypeData(
            JSON.stringify({
                version: 5,
                sessions: [],
                requests: [{ ...request, status: 'approved' }],
            }),
        ),
    );
    assert.throws(() =>
        parsePrototypeData(JSON.stringify({ version: 5, sessions: [], requests: [null] })),
    );
    assert.deepEqual(parsePrototypeData(JSON.stringify({ version: 5, sessions: [] })), {
        version: 5,
        sessions: [],
    });
});

test('User home places pending services before confirmed services without losing today history', () => {
    const confirmed = confirmUserService(session(), agus, 'BOARDED', at('06:00'), 'board');
    const pending = createWorkSession(
        driver,
        { userId: agus.id, vehicleId: 'avanza', origin: 'AST', serviceDate: '2026-11-19' },
        { ...standard, pickupAt: '2026-11-19T06:00:00+07:00' },
        [],
        '2026-11-19T05:00:00+07:00',
        'pending',
    );
    assert.deepEqual(
        currentUserServices(userServices([confirmed, pending], agus.id), '2026-11-20').map(
            (s) => s.session.id,
        ),
        ['pending', confirmed.id],
    );
});
