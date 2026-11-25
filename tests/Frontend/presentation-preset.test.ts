import assert from 'node:assert/strict';
import { test } from 'node:test';
import { presentationPreset } from '../../resources/js/mocks/prototype-presets.ts';
import {
    parsePrototypeData,
    calculateSessionWorkTimes,
    confirmService,
    selectReturnService,
} from '../../resources/js/lib/prototype.ts';
import { userServices } from '../../resources/js/lib/user-portal.ts';
import { prototypeAccounts, prototypeStandards } from '../../resources/js/mocks/prototype.ts';

const today = '2026-11-30';
const now = '2026-11-30T09:00:00+07:00';
test('presentation data round trips, uses current date and crosses month end without changing masters', () => {
    const masters = JSON.stringify({ prototypeAccounts, prototypeStandards });
    const data = presentationPreset(today, now);
    assert.deepEqual(parsePrototypeData(JSON.stringify(data)), data);
    assert.equal(data.requests![0]!.serviceDate, '2026-12-01');
    assert.equal(data.requests![0]!.status, 'pending');
    assert.equal(JSON.stringify({ prototypeAccounts, prototypeStandards }), masters);
    assert.deepEqual(presentationPreset(today, now), data);
    assert.throws(() => presentationPreset('2026-02-30', now), /Tanggal/);
});
test('AST presentation starts without fabricated attendance and User confirmation starts the same session', () => {
    const original = presentationPreset(today, now).sessions.find(
        (s) => s.serviceDate === today && s.driverId === 'driver-budi',
    )!;
    assert.deepEqual(original.confirmations, []);
    assert.equal(original.calculated.startAt, null);
    const saved = confirmService(
        original,
        prototypeAccounts[2]!,
        'BOARDED',
        `${today}T05:55:00+07:00`,
        'board',
    );
    assert.equal(saved.calculated.startAt, '2026-11-29T22:25:00.000Z');
    assert.equal(original.confirmations.length, 0);
});
test('MESS presentation has independent morning/return Users and ends directly at drop', () => {
    const original = presentationPreset(today, now).sessions.find(
        (s) => s.driverId === 'driver-dedi',
    )!;
    assert.equal(original.calculated.startAt, '2026-11-29T23:10:00.000Z');
    assert.deepEqual(
        userServices([original], 'user-agus').map((s) => s.phase),
        ['return'],
    );
    assert.deepEqual(
        userServices([original], 'user-omura').map((s) => s.phase),
        ['departure'],
    );
    const returned = confirmService(
        original,
        prototypeAccounts[2]!,
        'DROPPED_OFF',
        `${today}T18:30:00+07:00`,
        'drop',
    );
    assert.equal(returned.calculated.endAt, '2026-11-30T11:30:00.000Z');
    assert.throws(
        () =>
            confirmService(
                returned,
                prototypeAccounts[2]!,
                'DROPPED_OFF',
                `${today}T18:35:00+07:00`,
                'twice',
            ),
        /sudah tersimpan/,
    );
    const changed = selectReturnService(
        original,
        prototypeAccounts[1]!,
        'user-agus',
        original.returnSelections[0]!.standard,
        `${today}T17:30:00+07:00`,
        'AST',
    );
    const ast = confirmService(
        changed,
        prototypeAccounts[2]!,
        'DROPPED_OFF',
        `${today}T18:30:00+07:00`,
        'drop-ast',
    );
    assert.equal(ast.calculated.endAt, '2026-11-30T12:00:00.000Z');
});
test('historical AST presentation preserves raw evidence and the separate return standard', () => {
    const history = presentationPreset(today, now).sessions.find(
        (s) => s.serviceDate === '2026-11-29',
    )!;
    assert.equal(history.returnSelections[0]!.userId, 'user-omura');
    assert.deepEqual(calculateSessionWorkTimes(history), {
        startAt: '2026-11-28T22:25:00.000Z',
        endAt: '2026-11-29T12:05:00.000Z',
        durationMinutes: 820,
    });
    assert.equal(history.confirmations[1]!.confirmedAt, '2026-11-29T18:30:00+07:00');
});
