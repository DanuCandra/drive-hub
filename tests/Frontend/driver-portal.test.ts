import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    currentDriverSession,
    driverSessions,
    driverSessionStatus,
    filterDriverHistory,
    canChooseReturn,
} from '../../resources/js/lib/driver-portal.ts';
import { createWorkSession } from '../../resources/js/lib/prototype.ts';
import { prototypeAccounts } from '../../resources/js/mocks/prototype.ts';
import type { WorkSession } from '../../resources/js/types/prototype.ts';

function session(
    id: string,
    date: string,
    complete = false,
    driver = prototypeAccounts[0]!,
): WorkSession {
    const item = createWorkSession(
        driver,
        { userId: 'user-agus', vehicleId: 'avanza', origin: 'AST', serviceDate: date },
        {
            pickupAt: `${date}T06:00:00+07:00`,
            outboundMinutes: 30,
            returnMinutes: 30,
            version: 'test',
        },
        [],
        `${date}T05:00:00+07:00`,
        id,
    );
    if (complete)
        item.calculated = {
            startAt: `${date}T05:30:00+07:00`,
            endAt: `${date}T19:30:00+07:00`,
            durationMinutes: 840,
        };
    return item;
}
test('home retains the owning Driver overnight open session before a newer completed record', () => {
    const overnight = session('overnight', '2026-10-31');
    const today = session('today', '2026-11-01', true);
    const other = session('other', '2026-11-01', false, prototypeAccounts[1]!);
    assert.equal(
        currentDriverSession([today, other, overnight], 'driver-budi', '2026-11-01')?.id,
        'overnight',
    );
    assert.deepEqual(
        driverSessions([today, other, overnight], 'driver-budi').map((s) => s.id),
        ['today', 'overnight'],
    );
});
test('completed previous day is history and does not replace an empty home today', () => {
    assert.equal(
        currentDriverSession([session('old', '2026-10-31', true)], 'driver-budi', '2026-11-01'),
        undefined,
    );
    assert.equal(
        currentDriverSession([session('today', '2026-11-01', true)], 'driver-budi', '2026-11-01')
            ?.id,
        'today',
    );
});

test('home status follows boarding, return selection and completion without treating zero duration as missing', () => {
    const item = session('today', '2026-11-01');
    assert.equal(driverSessionStatus(item), 'Menunggu User naik');
    item.calculated.startAt = '2026-11-01T05:30:00+07:00';
    assert.equal(driverSessionStatus(item), 'Pilih layanan pulang');
    item.returnSelections.push({
        userId: 'user-omura',
        selectedAt: '2026-11-01T18:00:00+07:00',
        standard: { ...item.standard },
    });
    assert.equal(driverSessionStatus(item), 'Menunggu User turun');
    item.calculated.endAt = item.calculated.startAt;
    item.calculated.durationMinutes = 0;
    assert.equal(driverSessionStatus(item), 'Selesai');
    assert.equal(filterDriverHistory([item], 'all', 'complete').length, 1);
});
test('return-only evidence remains incomplete even with a calculated end', () => {
    const item = session('return-only', '2026-11-01');
    item.calculated.endAt = '2026-11-01T19:00:00+07:00';
    assert.equal(driverSessionStatus(item), 'Konfirmasi berangkat belum lengkap');
    assert.equal(filterDriverHistory([item], 'all', 'complete').length, 0);
    assert.equal(filterDriverHistory([item], 'all', 'incomplete').length, 1);
});
test('month filtering uses service date, including overnight attribution, and does not mutate records', () => {
    const october = session('oct', '2026-10-31', true);
    october.calculated.endAt = '2026-11-01T03:00:00+07:00';
    const november = session('nov', '2026-11-01');
    const records = [october, november];
    const before = structuredClone(records);
    assert.deepEqual(
        filterDriverHistory(records, '2026-10', 'complete').map((s) => s.id),
        ['oct'],
    );
    assert.deepEqual(
        filterDriverHistory(records, '2026-11', 'incomplete').map((s) => s.id),
        ['nov'],
    );
    assert.deepEqual(filterDriverHistory(records, '2026-12', 'all'), []);
    assert.deepEqual(records, before);
});

test('return stays locked until boarding evidence exists, independent of scheduled time', () => {
    const item = session('locked', '2026-11-19');
    assert.equal(canChooseReturn(item), false);
    item.confirmations.push({
        id: 'board',
        type: 'BOARDED',
        confirmedAt: '2026-11-19T05:55:00+07:00',
        actorId: item.userId,
        locationStatus: 'simulated_unavailable',
    });
    assert.equal(canChooseReturn(item), true);
});
