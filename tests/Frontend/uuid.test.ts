import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createUuid } from '../../resources/js/lib/uuid.ts';

test('uses native UUID generation when available', () => {
    const expected = 'f4e5b853-d9ea-4a52-bd47-0c44b2ad68c7';
    assert.equal(
        createUuid({
            randomUUID: () => expected,
            getRandomValues: () => {
                throw new Error('Fallback should not run');
            },
        }),
        expected,
    );
});

test('HTTP fallback creates a UUID v4 with the required version and variant', () => {
    assert.equal(
        createUuid({ getRandomValues: (bytes) => bytes.fill(255) }),
        'ffffffff-ffff-4fff-bfff-ffffffffffff',
    );
});

test('HTTP fallback generates distinct valid confirmation IDs without randomUUID', () => {
    const source = {
        getRandomValues: (bytes: Uint8Array) => globalThis.crypto.getRandomValues(bytes),
    };
    const ids = Array.from({ length: 100 }, () => createUuid(source));
    assert.equal(new Set(ids).size, ids.length);
    for (const id of ids) {
        assert.match(id, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    }
});
