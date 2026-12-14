import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    DEFAULT_MAP_MODE,
    MAP_MODES,
    geofenceCircleStyle,
    googleMapsUrl,
} from '../../resources/js/admin-map-layers.js';

test('admin maps default to satellite and expose Satelit and Medan options', () => {
    assert.equal(DEFAULT_MAP_MODE, 'satellite');
    assert.deepEqual(MAP_MODES, [
        { key: 'satellite', label: 'Satelit' },
        { key: 'terrain', label: 'Medan' },
    ]);
});

test('googleMapsUrl formats valid coordinates and rejects invalid inputs', () => {
    assert.equal(
        googleMapsUrl(-7.0123456, 110.4321098),
        'https://www.google.com/maps?q=-7.0123456%2C110.4321098',
    );
    assert.equal(googleMapsUrl('not-a-number', 110.4), null);
});

test('geofenceCircleStyle uses high-contrast cyan on satellite and primary color on terrain', () => {
    const satellite = geofenceCircleStyle('satellite');
    const terrain = geofenceCircleStyle('terrain');

    assert.equal(satellite.color, '#38bdf8');
    assert.equal(satellite.weight, 2.5);
    assert.equal(terrain.color, '#183153');
    assert.equal(terrain.weight, 2);
});
