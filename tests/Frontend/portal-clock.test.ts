import assert from 'node:assert/strict';
import { test } from 'node:test';
import { portalClock } from '../../resources/js/lib/portal-clock.ts';

test('greeting changes at each Jakarta time boundary', () => {
    for (const [hour, greeting] of [
        [0, 'Selamat malam'],
        [4, 'Selamat malam'],
        [5, 'Selamat pagi'],
        [10, 'Selamat pagi'],
        [11, 'Selamat siang'],
        [14, 'Selamat siang'],
        [15, 'Selamat sore'],
        [17, 'Selamat sore'],
        [18, 'Selamat malam'],
        [23, 'Selamat malam'],
    ] as const) {
        assert.equal(
            portalClock(new Date(`2026-11-24T${String(hour).padStart(2, '0')}:00:00+07:00`))
                .greeting,
            greeting,
        );
    }
});

test('date and second precision clock use WIB across UTC midnight', () => {
    const clock = portalClock(new Date('2026-11-23T17:00:01Z'));
    assert.equal(clock.date, '24 November 2026');
    assert.equal(clock.time, '00:00:01');
});
