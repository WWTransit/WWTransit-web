import test from 'node:test';
import assert from 'node:assert/strict';
import { clipTripPolyline, enrichJourneyGeometry } from '../../resources/js/oebb-journey-geometry.js';

function point(longitude, stationId = null) {
    return {
        type: 'Feature', properties: stationId ? { id: stationId } : {},
        geometry: { type: 'Point', coordinates: [longitude, 48] },
    };
}

function trip() {
    return {
        polyline: { type: 'FeatureCollection', features: [
            point(10, 'before'), point(11, 'origin'), point(12), point(13, 'destination'), point(14, 'after'),
        ] },
    };
}

function leg() {
    return {
        tripId: 'train-trip', line: { name: 'ICE 119' },
        origin: { id: 'origin' }, destination: { id: 'destination' },
        departure: '2026-11-29T14:16:00+01:00', arrival: '2026-11-29T15:59:00+01:00',
    };
}

test('clips the full train route to the boarding and alighting stations, including both endpoints', () => {
    const polyline = clipTripPolyline(trip(), leg());

    assert.deepEqual(polyline.features.map((feature) => feature.geometry.coordinates[0]), [11, 12, 13]);
});

test('matches a parent station when the journey uses a sub-stop', () => {
    const selected = { ...leg(), origin: { id: 'platform-origin', station: { id: 'origin' } } };

    assert.equal(clipTripPolyline(trip(), selected).features.length, 3);
});

test('rejects missing, reversed or ambiguous station matches instead of showing unrelated track', () => {
    assert.equal(clipTripPolyline(trip(), { ...leg(), origin: { id: 'missing' } }), null);
    assert.equal(clipTripPolyline(trip(), { ...leg(), origin: { id: 'destination' }, destination: { id: 'origin' } }), null);
    const repeated = trip();
    repeated.polyline.features.push(point(15, 'origin'));
    assert.equal(clipTripPolyline(repeated, leg()), null);
});

test('rejects invalid geometry and routes with too few selected points', () => {
    const invalid = trip();
    invalid.polyline.features[2].geometry.coordinates[0] = 181;

    assert.equal(clipTripPolyline(invalid, leg()), null);
    assert.equal(clipTripPolyline(trip(), { ...leg(), destination: { id: 'before' } }), null);
    const sparse = trip();
    sparse.polyline.features.splice(2, 1);
    assert.equal(clipTripPolyline(sparse, leg()), null);
});

test('adds detailed geometry without replacing journey times or stops', async () => {
    const selected = {
        ...leg(), stopovers: [{ stop: { id: 'origin' } }],
        polyline: { type: 'FeatureCollection', features: [point(11, 'origin')] },
    };
    const calls = [];
    const result = await enrichJourneyGeometry({ trip: async (...args) => {
        calls.push(args);
        return trip();
    } }, { legs: [selected] });

    assert.equal(result.legs[0].polyline.features.length, 3);
    assert.equal(result.legs[0].departure, '2026-11-29T14:16:00+01:00');
    assert.deepEqual(result.legs[0].stopovers, [{ stop: { id: 'origin' } }]);
    assert.equal(selected.polyline.features.length, 1);
    assert.equal(calls.length, 1);
    assert.deepEqual(calls[0].slice(0, 2), ['train-trip', 'ICE 119']);
    assert.equal(calls[0][2].polyline, true);
    assert.equal(calls[0][2].signal.aborted, false);
});

test('skips walking, missing trip ids and geometry that is already detailed', async () => {
    const legs = [{ ...leg(), walking: true }, { ...leg(), tripId: undefined }, { ...leg(), polyline: trip().polyline }];
    let calls = 0;
    const result = await enrichJourneyGeometry({ trip: async () => { calls += 1; } }, { legs });

    assert.equal(calls, 0);
    assert.deepEqual(result.legs, legs);
});

test('reuses one trip request for multiple parts of the same train', async () => {
    let calls = 0;
    const selected = { ...leg(), polyline: { type: 'FeatureCollection', features: [point(11, 'origin'), point(13, 'destination')] } };
    const result = await enrichJourneyGeometry({ trip: async () => { calls += 1; return trip(); } }, { legs: [selected, selected] });

    assert.equal(calls, 1);
    assert.equal(result.legs[0].polyline.features.length, 3);
    assert.equal(result.legs[1].polyline.features.length, 3);
});

test('keeps the schematic fallback after a failed request or unusable station match', async () => {
    const selected = leg();
    const failed = await enrichJourneyGeometry({ trip: async () => { throw new Error('Unavailable'); } }, { legs: [selected] });
    const unmatched = await enrichJourneyGeometry({ trip: async () => trip() }, { legs: [{ ...selected, origin: { id: 'missing' } }] });

    assert.deepEqual(failed.legs[0], selected);
    assert.equal(unmatched.legs[0].polyline, undefined);
});

test('aborts slow geometry requests and returns the existing journey', async (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const selected = leg();
    let signal;
    const pending = enrichJourneyGeometry({ trip: (_id, _name, options) => new Promise((_resolve, reject) => {
        signal = options.signal;
        signal.addEventListener('abort', () => reject(new Error('Aborted')), { once: true });
    }) }, { legs: [selected] });

    context.mock.timers.tick(6000);
    const result = await pending;

    assert.equal(signal.aborted, true);
    assert.deepEqual(result.legs[0], selected);
});
