import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readGps, GpsReadError, gpsTimeToLive } from '../../resources/js/lib/gps.ts';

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

test('preview lifetime excludes response delay and expired fixes have no ready window', () => {
    assert.equal(gpsTimeToLive(5, 1000, 11000), 0);
    assert.equal(gpsTimeToLive(5, 1000, 2200), 3800);
    assert.equal(gpsTimeToLive(0, 1000, 1001), 0);
    assert.equal(gpsTimeToLive(NaN, 1000, 1100), 0);
});
