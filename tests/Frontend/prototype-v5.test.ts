import assert from 'node:assert/strict';
import { test } from 'node:test';
import { prototypeAccounts, prototypeStandards } from '../../resources/js/mocks/prototype.ts';
import {
    addChronology,
    calculateWorkTimes,
    checkedTimes,
    confirmService,
    createWorkSession,
    parsePrototypeData,
    recognizedTimes,
    reviseWorkTimes,
    reviewSession,
    selectReturnService,
    calculateSessionWorkTimes,
    plannedDepartureAt,
} from '../../resources/js/lib/prototype.ts';
import { canAccessRole, roleHome } from '../../resources/js/lib/prototype-navigation.ts';
import type {
    Confirmation,
    Origin,
    StandardSnapshot,
    WorkSession,
} from '../../resources/js/types/prototype.ts';

const driver = prototypeAccounts[0]!;
const user = prototypeAccounts[2]!;
const ga = prototypeAccounts[4]!;
const at = (time: string) => `2026-11-19T${time}:00+07:00`;
const standard = (): StandardSnapshot => ({
    pickupAt: at('06:00'),
    outboundMinutes: 30,
    returnMinutes: 30,
    version: 'test-v1',
});
const event = (type: Confirmation['type'], time: string): Confirmation => ({
    id: type,
    type,
    confirmedAt: at(time),
    actorId: user.id,
    locationStatus: 'simulated_unavailable',
});
const session = (origin: Origin = 'AST'): WorkSession =>
    createWorkSession(
        driver,
        { userId: user.id, vehicleId: 'avanza', origin, serviceDate: '2026-11-19' },
        standard(),
        [],
        at('05:00'),
        'one',
    );
const complete = (origin: Origin = 'AST') =>
    confirmService(
        selectReturnService(
            confirmService(session(origin), user, 'BOARDED', at('06:00'), 'board'),
            driver,
            user.id,
            standard(),
            at('17:00'),
        ),
        user,
        'DROPPED_OFF',
        at('19:00'),
        'drop',
    );
for (const [name, origin, board, drop, start, end, duration] of [
    ['AST-01', 'AST', '06:00', null, '2026-11-18T22:30:00.000Z', null, null],
    ['AST-02', 'AST', '05:50', null, '2026-11-18T22:20:00.000Z', null, null],
    ['AST-03', 'AST', '06:20', null, '2026-11-18T22:50:00.000Z', null, null],
    ['AST-04', 'AST', null, '19:00', null, '2026-11-19T12:30:00.000Z', null],
    [
        'AST-06',
        'AST',
        '06:00',
        '19:00',
        '2026-11-18T22:30:00.000Z',
        '2026-11-19T12:30:00.000Z',
        840,
    ],
    ['MESS-01', 'MESS', '06:00', null, '2026-11-18T23:00:00.000Z', null, null],
    ['MESS-02', 'MESS', '06:30', null, '2026-11-18T23:30:00.000Z', null, null],
    ['MESS-03', 'MESS', null, '18:30', null, '2026-11-19T11:30:00.000Z', null],
    [
        'MESS-04',
        'MESS',
        '06:00',
        '19:00',
        '2026-11-18T23:00:00.000Z',
        '2026-11-19T12:00:00.000Z',
        780,
    ],
] as const) {
    test(`${name}: V5 formula uses actual confirmation`, () => {
        const evidence: Confirmation[] = [];
        if (board) evidence.push(event('BOARDED', board));
        if (drop) evidence.push(event('DROPPED_OFF', drop));
        assert.deepEqual(calculateWorkTimes(origin, standard(), evidence), {
            startAt: start,
            endAt: end,
            durationMinutes: duration,
        });
    });
}
test('AST-05 / BOTH-04: correction preserves raw and formula and appends before/after/actor/reason', () => {
    const original = complete();
    const before = structuredClone(original);
    const revised = reviseWorkTimes(
        original,
        ga,
        checkedTimes(at('05:30'), at('20:00')),
        'Macet kembali AST; kronologi diperiksa',
        at('21:00'),
        'rev',
    );
    assert.deepEqual(original, before);
    assert.deepEqual(revised.confirmations, before.confirmations);
    assert.equal(
        calculateWorkTimes(revised.origin, revised.standard, revised.confirmations).endAt,
        '2026-11-19T12:30:00.000Z',
    );
    assert.equal(recognizedTimes(revised).endAt, at('20:00'));
    assert.equal(revised.revisions[0]!.actorId, ga.id);
    assert.equal(revised.revisions[0]!.before.durationMinutes, 840);
    assert.equal(revised.revisions[0]!.after.durationMinutes, 870);
});
test('BOTH-01: selecting a User never starts the clock, even when selected after the scheduled time', () => {
    const selected = { ...session(), selectedAt: at('08:00') };
    assert.deepEqual(recognizedTimes(selected), {
        startAt: null,
        endAt: null,
        durationMinutes: null,
    });
    const confirmed = confirmService(selected, user, 'BOARDED', at('06:20'), 'x');
    assert.equal(recognizedTimes(confirmed).startAt, '2026-11-18T22:50:00.000Z');
});
test('BOTH-02/03: missing evidence stays incomplete and cannot be replaced by GA correction', () => {
    const morning = confirmService(session(), user, 'BOARDED', at('06:00'), 'x');
    assert.equal(recognizedTimes(morning).endAt, null);
    assert.equal(recognizedTimes(morning).durationMinutes, null);
    assert.throws(
        () =>
            reviseWorkTimes(
                morning,
                ga,
                checkedTimes(at('05:30'), at('19:30')),
                'fallback',
                at('20:00'),
                'r',
            ),
        /Lengkapi/,
    );
});
test('BOTH-05: datetime across midnight/month end is not clipped', () => {
    const times = calculateWorkTimes('MESS', standard(), [
        { ...event('BOARDED', '06:00'), confirmedAt: '2026-11-30T06:00:00+07:00' },
        { ...event('DROPPED_OFF', '03:00'), confirmedAt: '2026-12-01T03:00:00+07:00' },
    ]);
    assert.equal(times.durationMinutes, 1260);
});
test('BOTH-06: selected snapshot stays unchanged when master changes', () => {
    const source = standard();
    const selected = createWorkSession(
        driver,
        { userId: user.id, vehicleId: 'avanza', origin: 'AST', serviceDate: '2026-11-19' },
        source,
        [],
        at('05:00'),
        's',
    );
    source.outboundMinutes = 90;
    assert.equal(selected.standard.outboundMinutes, 30);
    assert.equal(prototypeStandards[0]!.outboundMinutes, 30);
});
test('BOTH-07: verified data can reopen and a later correction clears old verification', () => {
    const verified = reviewSession(complete(), ga, 'verified', 'Bukti demo diperiksa', at('20:00'));
    const reopened = reviewSession(verified, ga, 'reopened', 'Kronologi tambahan', at('20:30'));
    assert.equal(reopened.reviews.at(-1)!.action, 'reopened');
    const revised = reviseWorkTimes(
        verified,
        ga,
        checkedTimes(at('05:30'), at('20:00')),
        'Bukti tambahan',
        at('21:00'),
        'r',
    );
    assert.equal(revised.reviews.at(-1)!.action, 'reopened');
    assert.equal(verified.reviews.length, 1);
});
test('BOTH-08: changed pickup reference never replaces actual confirmation formula', () => {
    assert.equal(
        calculateWorkTimes('AST', { ...standard(), pickupAt: at('05:00') }, [
            event('BOARDED', '06:20'),
        ]).startAt,
        '2026-11-18T22:50:00.000Z',
    );
});
test('outbound and return minutes are independent and MESS ignores both', () => {
    const evidence = [event('BOARDED', '06:00'), event('DROPPED_OFF', '19:00')];
    const asymmetric = { ...standard(), outboundMinutes: 40, returnMinutes: 35 };
    assert.equal(calculateWorkTimes('AST', asymmetric, evidence).durationMinutes, 855);
    assert.equal(calculateWorkTimes('MESS', asymmetric, evidence).durationMinutes, 780);
});
test('duplicate or ambiguous confirmations are rejected without overwriting existing evidence', () => {
    const morning = confirmService(session(), user, 'BOARDED', at('06:00'), 'x');
    assert.throws(
        () => confirmService(morning, user, 'BOARDED', at('06:10'), 'y'),
        /sudah tersimpan/,
    );
    assert.throws(
        () =>
            calculateWorkTimes('AST', standard(), [
                event('BOARDED', '06:00'),
                event('BOARDED', '06:10'),
            ]),
        /beberapa event/,
    );
    assert.equal(morning.confirmations.length, 1);
});
test('actor boundaries reject wrong User, Driver self confirmation, and self approval', () => {
    assert.throws(
        () => confirmService(session(), prototypeAccounts[3]!, 'BOARDED', at('06:00'), 'x'),
        /User yang dilayani/,
    );
    assert.throws(
        () => confirmService(session(), driver, 'BOARDED', at('06:00'), 'x'),
        /User yang dilayani/,
    );
    assert.throws(
        () =>
            reviseWorkTimes(
                complete(),
                driver,
                checkedTimes(at('05:30'), at('19:30')),
                'own approval',
                at('20:00'),
                'r',
            ),
        /GA\/IT/,
    );
    assert.throws(
        () =>
            createWorkSession(
                user,
                { userId: user.id, vehicleId: 'avanza', origin: 'AST', serviceDate: '2026-11-19' },
                standard(),
                [],
                at('05:00'),
                's',
            ),
        /Driver/,
    );
});
test('driver chronology appends audit while preserving confirmation and recognized time', () => {
    const original = complete();
    const noted = addChronology(original, driver, 'Menunggu User', at('20:00'));
    assert.equal(noted.notes[0]!.text, 'Menunggu User');
    assert.equal(original.notes.length, 0);
    assert.deepEqual(recognizedTimes(noted), recognizedTimes(original));
    assert.throws(
        () => addChronology(original, prototypeAccounts[1]!, 'unrelated', at('20:00')),
        /Driver terkait/,
    );
});
test('duplicate daily sessions and unclosed sessions are rejected', () => {
    const input = {
        userId: user.id,
        vehicleId: 'avanza',
        origin: 'AST' as const,
        serviceDate: '2026-11-19',
    };
    assert.throws(
        () => createWorkSession(driver, input, standard(), [session()], at('05:00'), 'two'),
        /sudah tersedia/,
    );
    assert.throws(
        () =>
            createWorkSession(
                driver,
                { ...input, serviceDate: '2026-11-20' },
                standard(),
                [session()],
                at('05:00'),
                'two',
            ),
        /sudah tersedia/,
    );
});
test('negative chronology, invalid dates and negative standards never become duration', () => {
    assert.throws(
        () =>
            calculateWorkTimes('AST', standard(), [
                event('BOARDED', '19:00'),
                event('DROPPED_OFF', '06:00'),
            ]),
        /mendahului/,
    );
    assert.throws(() => checkedTimes(at('19:00'), at('06:00')), /mendahului/);
    assert.throws(
        () => calculateWorkTimes('AST', { ...standard(), returnMinutes: -1 }, []),
        /tempuh/,
    );
    assert.throws(
        () =>
            calculateWorkTimes('AST', standard(), [
                { ...event('BOARDED', '06:00'), confirmedAt: '06:00' },
            ]),
        /tidak valid/,
    );
});
test('storage round trip preserves complete evidence, notes, corrections and review', () => {
    const noted = addChronology(complete(), driver, 'Macet', at('20:00'));
    const revised = reviseWorkTimes(
        noted,
        ga,
        checkedTimes(at('05:30'), at('20:00')),
        'Bukti diterima',
        at('21:00'),
        'r',
    );
    const data = {
        version: 5,
        sessions: [reviewSession(revised, ga, 'verified', 'Diperiksa', at('22:00'))],
    };
    assert.deepEqual(parsePrototypeData(JSON.stringify(data)), data);
    assert.deepEqual(parsePrototypeData(null), { version: 5, sessions: [] });
    assert.throws(() => parsePrototypeData('{broken'));
    assert.throws(() => parsePrototypeData(JSON.stringify({ ...data, version: 1 })));
});
test('role routes reject cross-role navigation including malicious unknown areas', () => {
    assert.equal(roleHome('driver'), '/driver');
    assert.equal(roleHome('user'), '/user');
    assert.equal(roleHome('it'), '/review');
    assert.equal(canAccessRole('driver', 'review'), false);
    assert.equal(canAccessRole('user', 'driver'), false);
    assert.equal(canAccessRole('ga', 'review'), true);
    assert.equal(canAccessRole('it', 'review'), true);
    assert.equal(canAccessRole('ga', 'https://example.com'), false);
});
test('return confirmation can be preserved when morning evidence is missing', () => {
    const returned = confirmService(
        selectReturnService(session(), driver, user.id, standard(), at('17:00')),
        user,
        'DROPPED_OFF',
        at('19:00'),
        'drop',
    );
    assert.equal(recognizedTimes(returned).startAt, null);
    assert.equal(recognizedTimes(returned).endAt, '2026-11-19T12:30:00.000Z');
    assert.equal(recognizedTimes(returned).durationMinutes, null);
});

test('GA plan appears before boarding; early actual boarding is not clamped to the plan', () => {
    const selected = session();
    assert.equal(plannedDepartureAt('AST', selected.standard), '2026-11-18T22:30:00.000Z');
    assert.equal(selected.calculated.startAt, null);

    const boarded = confirmService(selected, user, 'BOARDED', at('05:55'), 'early');
    assert.equal(boarded.calculated.startAt, '2026-11-18T22:25:00.000Z');
    assert.equal(selected.confirmations.length, 0);
});

test('different return User owns the drop confirmation and uses their independent snapshot', () => {
    const morning = confirmService(session(), user, 'BOARDED', at('05:55'), 'board');
    const returnMaster = { ...standard(), returnMinutes: 35, version: 'omura-v1' };
    const selected = selectReturnService(morning, driver, 'user-omura', returnMaster, at('17:00'));
    returnMaster.returnMinutes = 99;

    assert.throws(
        () => confirmService(selected, user, 'DROPPED_OFF', at('19:00'), 'wrong'),
        /fase ini/,
    );
    const returned = confirmService(
        selected,
        prototypeAccounts[3]!,
        'DROPPED_OFF',
        at('19:00'),
        'drop',
    );
    assert.deepEqual(calculateSessionWorkTimes(returned), {
        startAt: '2026-11-18T22:25:00.000Z',
        endAt: '2026-11-19T12:35:00.000Z',
        durationMinutes: 850,
    });
    assert.equal(returned.confirmations[1]!.actorId, 'user-omura');
    assert.equal(returned.standard.returnMinutes, 30);
    assert.deepEqual(
        parsePrototypeData(JSON.stringify({ version: 5, sessions: [returned] })).sessions[0],
        returned,
    );
});

test('MESS with different return User ends at drop time with no travel or extra 15 minutes', () => {
    const selected = selectReturnService(
        session('MESS'),
        driver,
        'user-omura',
        { ...standard(), returnMinutes: 35 },
        at('17:00'),
    );
    const returned = confirmService(
        selected,
        prototypeAccounts[3]!,
        'DROPPED_OFF',
        at('18:30'),
        'drop',
    );
    assert.equal(returned.calculated.endAt, '2026-11-19T11:30:00.000Z');
});

test('return selection requires owning Driver and preserves changes until evidence locks it', () => {
    const original = session();
    assert.throws(
        () => confirmService(original, user, 'DROPPED_OFF', at('19:00'), 'drop'),
        /memilih layanan pulang/,
    );
    for (const actor of [user, ga, prototypeAccounts[1]!]) {
        assert.throws(
            () => selectReturnService(original, actor, user.id, standard(), at('17:00')),
            /Driver terkait/,
        );
    }
    const first = selectReturnService(original, driver, user.id, standard(), at('17:00'));
    const second = selectReturnService(
        first,
        driver,
        'user-omura',
        { ...standard(), returnMinutes: 35 },
        at('17:30'),
    );
    assert.equal(original.returnSelections.length, 0);
    assert.equal(second.returnSelections.length, 2);
    assert.equal(second.returnSelections[0]!.userId, user.id);
    const returned = confirmService(
        second,
        prototypeAccounts[3]!,
        'DROPPED_OFF',
        at('19:00'),
        'drop',
    );
    assert.throws(
        () => selectReturnService(returned, driver, user.id, standard(), at('20:00')),
        /setelah konfirmasi/,
    );
});

test('optional phase notes preserve both contexts without altering automatic or reviewed times', () => {
    const original = complete();
    const departure = addChronology(
        original,
        driver,
        'User terlambat naik',
        at('08:00'),
        'departure',
    );
    const noted = addChronology(departure, driver, 'Macet kembali AST', at('20:00'), 'return');
    assert.deepEqual(
        noted.notes.map((note) => note.phase),
        ['departure', 'return'],
    );
    assert.equal(original.notes.length, 0);
    assert.deepEqual(noted.calculated, original.calculated);
    assert.deepEqual(recognizedTimes(noted), recognizedTimes(original));
});

test('old V5 evidence, corrections and unscoped notes survive migration without relabeling', () => {
    const saved = addChronology(complete(), driver, 'Catatan lama', at('20:00'));
    const legacy = JSON.parse(JSON.stringify(saved));
    delete legacy.returnSelections;
    delete legacy.notes[0].phase;
    const restored = parsePrototypeData(JSON.stringify({ version: 5, sessions: [legacy] }))
        .sessions[0]!;
    assert.deepEqual(restored.calculated, saved.calculated);
    assert.deepEqual(restored.confirmations, saved.confirmations);
    assert.equal(restored.returnSelections[0]!.userId, user.id);
    assert.equal(restored.notes[0]!.phase, 'general');
    const pending = JSON.parse(JSON.stringify(session()));
    delete pending.returnSelections;
    assert.deepEqual(
        parsePrototypeData(JSON.stringify({ version: 5, sessions: [pending] })).sessions[0]!
            .returnSelections,
        [],
    );
});
test('impossible calendar dates are rejected', () => {
    assert.throws(
        () =>
            calculateWorkTimes('MESS', standard(), [
                { ...event('BOARDED', '06:00'), confirmedAt: '2026-02-30T06:00:00+07:00' },
            ]),
        /tidak valid/,
    );
});

for (const origin of ['AST', 'MESS'] as const) {
    for (const destination of ['AST', 'MESS'] as const) {
        test(`${origin} departure and ${destination} return use independent attendance rules`, () => {
            const morning = confirmService(session(origin), user, 'BOARDED', at('05:55'), 'board');
            const selected = selectReturnService(
                morning,
                driver,
                'user-omura',
                { ...standard(), returnMinutes: 35 },
                at('17:00'),
                destination,
            );
            const returned = confirmService(
                selected,
                prototypeAccounts[3]!,
                'DROPPED_OFF',
                at('18:30'),
                'drop',
            );
            assert.equal(
                returned.calculated.startAt,
                origin === 'AST' ? '2026-11-18T22:25:00.000Z' : '2026-11-18T22:55:00.000Z',
            );
            assert.equal(
                returned.calculated.endAt,
                destination === 'AST' ? '2026-11-19T12:05:00.000Z' : '2026-11-19T11:30:00.000Z',
            );
            assert.deepEqual(
                parsePrototypeData(JSON.stringify({ version: 5, sessions: [returned] }))
                    .sessions[0],
                returned,
            );
        });
    }
}

test('changing only return destination preserves selection history and locks after drop', () => {
    const first = selectReturnService(session(), driver, user.id, standard(), at('17:00'), 'AST');
    const second = selectReturnService(first, driver, user.id, standard(), at('17:30'), 'MESS');
    assert.deepEqual(
        second.returnSelections.map((s) => s.destination),
        ['AST', 'MESS'],
    );
    assert.equal(first.returnSelections.length, 1);
    assert.equal(second.origin, 'AST');
    const returned = confirmService(second, user, 'DROPPED_OFF', at('19:00'), 'drop');
    assert.equal(returned.calculated.endAt, '2026-11-19T12:00:00.000Z');
    assert.throws(
        () => selectReturnService(returned, driver, user.id, standard(), at('20:00'), 'AST'),
        /setelah konfirmasi/,
    );
});

test('legacy return selections inherit their original origin without changing evidence or GA review', () => {
    for (const origin of ['AST', 'MESS'] as const) {
        const revised = reviseWorkTimes(
            complete(origin),
            ga,
            checkedTimes(at('05:30'), at('20:00')),
            'Bukti diterima',
            at('21:00'),
            'r',
        );
        const saved = reviewSession(revised, ga, 'verified', 'Diperiksa', at('22:00'));
        const legacy = JSON.parse(JSON.stringify(saved));
        delete legacy.returnSelections[0].destination;
        const restored = parsePrototypeData(JSON.stringify({ version: 5, sessions: [legacy] }))
            .sessions[0]!;
        assert.equal(restored.returnSelections[0]!.destination, origin);
        assert.deepEqual(restored, saved);
    }
});

test('invalid return destinations and raw drop before boarding are rejected', () => {
    assert.throws(
        () =>
            selectReturnService(
                session(),
                driver,
                user.id,
                standard(),
                at('17:00'),
                'HOTEL' as Origin,
            ),
        /belum valid/,
    );
    const malformed = JSON.parse(JSON.stringify(complete()));
    malformed.returnSelections[0].destination = 'HOTEL';
    assert.throws(
        () => parsePrototypeData(JSON.stringify({ version: 5, sessions: [malformed] })),
        /Tujuan pulang/,
    );
    const morning = confirmService(session(), user, 'BOARDED', at('06:00'), 'board');
    const selected = selectReturnService(morning, driver, user.id, standard(), at('17:00'), 'MESS');
    assert.throws(
        () => confirmService(selected, user, 'DROPPED_OFF', at('05:50'), 'drop'),
        /mendahului/,
    );
});
