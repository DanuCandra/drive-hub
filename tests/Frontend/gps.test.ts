import assert from 'node:assert/strict';
import { test } from 'node:test';
import { attendanceLocationDeadline, readGps, GpsReadError } from '../../resources/js/lib/gps.ts';

test('Clock In requires a named in-radius check that has not expired during the request', () => {
    const inside = {
        status: 'inside',
        location_name: 'AST 1',
        nearest_location_name: null,
        valid_for_seconds: 10,
    } as const;
    assert.equal(attendanceLocationDeadline(inside, 1000, 3000), 11000);
    assert.equal(attendanceLocationDeadline(inside, 1000, 11000), null);
    assert.equal(attendanceLocationDeadline({ ...inside, location_name: null }, 1000, 3000), null);
    assert.equal(attendanceLocationDeadline({ ...inside, status: 'outside' }, 1000, 3000), null);
    assert.equal(attendanceLocationDeadline({ ...inside, status: 'uncertain' }, 1000, 3000), null);
});

const position = {
    coords: { latitude: -6.2, longitude: 110.4, accuracy: 12 },
    timestamp: 1764248400000,
} as GeolocationPosition;
const fails = (kind: string) => (error: unknown) =>
    error instanceof GpsReadError && error.kind === kind;
test('GPS rejects insecure and unsupported contexts before requesting a position', async () => {
    let called = false;
    const geo = {
        getCurrentPosition() {
            called = true;
        },
    };
    await assert.rejects(readGps(false, geo, new AbortController().signal), fails('insecure'));
    await assert.rejects(
        readGps(true, undefined, new AbortController().signal),
        fails('unsupported'),
    );
    assert.equal(called, false);
});
test('GPS requests a fresh accurate fix and preserves the device evidence', async () => {
    const geo = {
        getCurrentPosition(
            success: PositionCallback,
            _error?: PositionErrorCallback | null,
            options?: PositionOptions,
        ) {
            assert.deepEqual(options, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
            success(position);
        },
    };
    const fix = await readGps(true, geo, new AbortController().signal);
    assert.deepEqual(fix, {
        latitude: -6.2,
        longitude: 110.4,
        accuracy_meters: 12,
        captured_at: new Date(position.timestamp).toISOString(),
    });
});
test('GPS separates denied, unavailable and timeout errors', async () => {
    for (const [code, kind] of [
        [1, 'denied'],
        [2, 'unavailable'],
        [3, 'timeout'],
    ] as const) {
        const geo = {
            getCurrentPosition(_success: PositionCallback, error?: PositionErrorCallback | null) {
                error?.({ code } as GeolocationPositionError);
            },
        };
        await assert.rejects(readGps(true, geo, new AbortController().signal), fails(kind));
    }
});
test('cancelling GPS rejects immediately and ignores a late browser result', async () => {
    const controller = new AbortController();
    let success: PositionCallback = () => {};
    const pending = readGps(
        true,
        {
            getCurrentPosition(callback: PositionCallback) {
                success = callback;
            },
        },
        controller.signal,
    );
    const rejected = assert.rejects(pending, fails('cancelled'));
    controller.abort();
    success(position);
    await rejected;
});
test('invalid coordinate evidence is rejected instead of sending a fabricated fix', async () => {
    const geo = {
        getCurrentPosition(success: PositionCallback) {
            success({ ...position, coords: { ...position.coords, latitude: NaN } });
        },
    };
    await assert.rejects(readGps(true, geo, new AbortController().signal), fails('unavailable'));
});
