import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    adminSessions,
    adminAccounts,
    filterAdminAccounts,
    filterAdminSessions,
    formatMinutes,
} from '../../resources/js/mocks/admin-dashboard.ts';

test('session search combines review status with driver, passenger and vehicle terms', () => {
    const results = filterAdminSessions(adminSessions, '  OMURA   bhe ', 'attention');

    assert.deepEqual(
        results.map((session) => session.id),
        ['AST-2011-003'],
    );
    assert.equal(filterAdminSessions(adminSessions, 'H 1213', 'verified').length, 0);
    assert.equal(filterAdminSessions(adminSessions, 'H 1213', 'all')[0]?.driver, 'Bhe Wibowo');
});

test('account search retains leading zeros and applies role filters', () => {
    const results = filterAdminAccounts(adminAccounts, '0100001', 'driver');

    assert.deepEqual(
        results.map((account) => account.name),
        ['Anang Pratama'],
    );
    assert.equal(filterAdminAccounts(adminAccounts, '0100001', 'user').length, 0);
    assert.equal(filterAdminAccounts(adminAccounts, ' RINA ', 'ga')[0]?.nik, '0300001');
});

test('search returns a separate result array without changing the source order', () => {
    const ids = adminSessions.map((session) => session.id);
    const results = filterAdminSessions(adminSessions, '', 'all');
    results.reverse();

    assert.deepEqual(
        adminSessions.map((session) => session.id),
        ids,
    );
    assert.equal(filterAdminSessions(adminSessions, 'tidak ditemukan', 'all').length, 0);
});

test('working time distinguishes missing data from zero minutes', () => {
    assert.equal(formatMinutes(null), '—');
    assert.equal(formatMinutes(0), '0j 00m');
    assert.equal(formatMinutes(65), '1j 05m');
    assert.equal(formatMinutes(780), '13j 00m');
    assert.equal(formatMinutes(-5), '—');
});
