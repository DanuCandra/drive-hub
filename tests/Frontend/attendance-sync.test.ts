import assert from 'node:assert/strict';
import test from 'node:test';
import { attendanceQueue, isAttendanceRetryable } from '../../resources/js/lib/attendance-sync.ts';

function storage() {
    const entries = new Map<string, string>();
    return {
        getItem: (key: string) => entries.get(key) ?? null,
        setItem: (key: string, value: string) => entries.set(key, value),
        removeItem: (key: string) => entries.delete(key),
    } as Storage;
}

test('a retry after reload keeps the original payload and is scoped to account and action', () => {
    const local = storage();
    const attempt = { idempotency_key: 'original', assignment_id: '5', latitude: -6.9 };
    const current = attendanceQueue<typeof attempt>('12', 'mess-clock-out', () => local);
    current.keep(attempt);

    const afterReload = attendanceQueue<typeof attempt>('12', 'mess-clock-out', () => local);
    assert.equal(afterReload.headers['X-DriveHub-Actor'], '12');
    assert.deepEqual(afterReload.keep({ ...attempt, idempotency_key: 'second-click' }), attempt);
    assert.equal(attendanceQueue('13', 'mess-clock-out', () => local).read(), null);
    assert.equal(attendanceQueue('12', 'clock-in', () => local).read(), null);

    afterReload.clear(attempt);
    afterReload.keep({ ...attempt, idempotency_key: 'next' });
    current.clear(attempt);
    assert.equal(afterReload.read()?.idempotency_key, 'next');
});

test('storage failure permits a same-page retry', () => {
    const queue = attendanceQueue('12', 'clock-in', () => {
        throw new Error('Storage unavailable');
    });
    const attempt = { idempotency_key: 'original' };
    queue.keep(attempt);
    assert.deepEqual(queue.read(), attempt);
    queue.clear(attempt);
    assert.equal(queue.read(), null);
});

test('retryable responses retain the request while definitive rejections release it', () => {
    for (const code of [undefined, 401, 408, 412, 419, 429, 500, 503]) {
        assert.equal(isAttendanceRetryable(code), true, String(code));
    }
    for (const code of [403, 404, 409, 422]) {
        assert.equal(isAttendanceRetryable(code), false, String(code));
    }
});
