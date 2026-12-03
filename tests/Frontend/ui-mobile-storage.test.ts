import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    readUiMobileRole,
    writeUiMobileRole,
    UI_MOBILE_STORAGE_KEY,
} from '../../resources/js/lib/ui-mobile-storage.ts';

function storage(values = new Map<string, string>()) {
    return {
        values,
        getItem: (key: string) => values.get(key) ?? null,
        setItem: (key: string, value: string) => {
            values.set(key, value);
        },
        removeItem: (key: string) => {
            values.delete(key);
        },
    };
}

test('portal selection persists and resets only its own namespace', () => {
    const local = storage(
        new Map([
            ['drivehub-auth', 'existing account'],
            ['drivehub-v5', 'existing work'],
        ]),
    );
    assert.equal(readUiMobileRole(local), null);
    assert.equal(writeUiMobileRole(local, 'driver'), true);
    assert.equal(readUiMobileRole(local), 'driver');
    writeUiMobileRole(local, 'user');
    assert.equal(readUiMobileRole(local), 'user');
    writeUiMobileRole(local, null);
    assert.equal(readUiMobileRole(local), null);
    assert.deepEqual(
        [...local.values],
        [
            ['drivehub-auth', 'existing account'],
            ['drivehub-v5', 'existing work'],
        ],
    );
});

test('damaged, outdated and unsupported stored roles fall back safely', () => {
    for (const raw of [
        'invalid json',
        'null',
        '[]',
        '"driver"',
        '{"version":2,"role":"driver"}',
        '{"version":1,"role":"it"}',
        '{"version":1,"role":null}',
    ]) {
        assert.equal(readUiMobileRole(storage(new Map([[UI_MOBILE_STORAGE_KEY, raw]]))), null);
    }
});

test('unavailable browser storage does not prevent opening the dummy portal', () => {
    assert.equal(readUiMobileRole(null), null);
    assert.equal(writeUiMobileRole(null, 'user'), false);
    const blocked = {
        getItem() {
            throw new Error('Blocked');
        },
        setItem() {
            throw new Error('Blocked');
        },
        removeItem() {
            throw new Error('Blocked');
        },
    };
    assert.equal(readUiMobileRole(blocked), null);
    assert.equal(writeUiMobileRole(blocked, 'driver'), false);
    assert.equal(writeUiMobileRole(blocked, null), false);
});
