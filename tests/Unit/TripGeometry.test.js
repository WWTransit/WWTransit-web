import assert from 'node:assert/strict';
import test from 'node:test';
import { clipRoute, decodePolyline, locateStops } from '../../resources/js/trip-geometry.js';

const encoded = '_p~iF~ps|U_ulLnnqC_mqNvxq`@';
const route = [[52, 4], [52, 4.01], [52, 4.02], [52, 4.03]];
const stop = (name, coordinates) => ({ name, coordinates });

test('decodes the published Google example into latitude and longitude', () => {
    assert.deepEqual(decodePolyline({ points: encoded, precision: 5 }), [
        [38.5, -120.2], [40.7, -120.95], [43.252, -126.453],
    ]);
});

test('uses the precision supplied by Transitous', () => {
    assert.deepEqual(decodePolyline({ points: encoded, precision: 6 }), [
        [3.85, -12.02], [4.07, -12.095], [4.3252, -12.6453],
    ]);
});

test('rejects missing, truncated, invalid and out of range geometry', () => {
    for (const geometry of [null, {}, { points: encoded, precision: 8 },
        { points: '', precision: 6 }, { points: '?', precision: 6 },
        { points: '??', precision: 6 }, { points: '!!', precision: 6 },
        { points: '~~~~~~~~~~~~', precision: 6 }, { points: encoded, precision: 4 }]) {
        assert.throws(() => decodePolyline(geometry));
    }
});

test('places stops between route vertices and clips exactly at those positions', () => {
    const stops = [stop('A', route[0]), stop('B', [52.0001, 4.005]), stop('C', [52, 4.025]), stop('D', route[3])];

    const positions = locateStops(route, stops);
    const selected = clipRoute(route, positions, 1, 2);

    assert.equal(selected.length, 4);
    assert.ok(Math.abs(selected[0][1] - 4.005) < 0.000001);
    assert.deepEqual(selected.slice(1, -1), [[52, 4.01], [52, 4.02]]);
    assert.ok(Math.abs(selected.at(-1)[1] - 4.025) < 0.000001);
    assert.equal(selected[0][0], 52);
    assert.deepEqual(route, [[52, 4], [52, 4.01], [52, 4.02], [52, 4.03]]);
});

test('anchors the first and final stops to route ends despite small platform offsets', () => {
    const positions = locateStops(route, [stop('A', [52.0001, 4.0001]), stop('D', [52.0001, 4.0299])]);

    assert.deepEqual(positions, [0, 3]);
    assert.deepEqual(clipRoute(route, positions, 0, 1), route);
});

test('retains the correct occurrence of a final stop when a route returns to its origin', () => {
    const loop = [[52, 4], [52, 4.01], [52.01, 4.01], [52.01, 4], [52, 4]];
    const positions = locateStops(loop, [stop('A', loop[0]), stop('B', loop[2]), stop('A', loop[4])]);

    assert.deepEqual(positions, [0, 2, 4]);
    assert.deepEqual(clipRoute(loop, positions, 1, 2), loop.slice(2));
});

test('can select two stops within the same route segment', () => {
    const positions = locateStops(route, [stop('A', route[0]), stop('B', [52, 4.012]), stop('C', [52, 4.018]), stop('D', route[3])]);

    const selected = clipRoute(route, positions, 1, 2);

    assert.equal(selected.length, 2);
    assert.ok(Math.abs(selected[0][1] - 4.012) < 0.000001);
    assert.ok(Math.abs(selected[1][1] - 4.018) < 0.000001);
});

test('rejects reversed, equal and invalid stop choices', () => {
    for (const [origin, destination] of [[1, 0], [1, 1], [-1, 2], [0, 4], [0.5, 2], [0, NaN]]) {
        assert.throws(() => clipRoute(route, [0, 1, 2, 3], origin, destination), /uitstaphalte/);
    }
});

test('rejects stops without coordinates, far from the route or ambiguous at one position', () => {
    for (const stops of [[], [stop('A', route[0])], [stop('A', null), stop('D', route[3])],
        [stop('A', route[0]), stop('B', [55, 6]), stop('D', route[3])],
        [stop('A', route[0]), stop('A again', route[0]), stop('D', route[3])],
        [stop('A', [100, 4]), stop('D', route[3])]]) {
        assert.throws(() => locateStops(route, stops));
    }
});
