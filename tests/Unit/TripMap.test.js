import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import { clipRoute, decodePolyline, isCoordinate, locateStops } from '../../resources/js/trip-geometry.js';

const source = (await readFile(new URL('../../resources/js/trip-map.js', import.meta.url), 'utf8'))
    .replace(/^import .*;\n/gm, '');

function trip() {
    return {
        geometry: { points: '_p~iF~ps|U_ulLnnqC_mqNvxq`@', precision: 5 },
        stops: [
            { name: 'Begin', coordinates: [38.5, -120.2] },
            { name: 'Tussen', coordinates: [40.7, -120.95] },
            { name: 'Eind', coordinates: [43.252, -126.453] },
        ],
    };
}

function page(data = trip()) {
    const canvas = { hidden: false };
    const status = { textContent: '' };
    const controls = { disabled: true };
    const origin = { value: '0' };
    const destination = { value: '2' };
    const lines = [];
    const markers = [];
    const fits = [];
    let submit;
    let tileError;
    const selectors = {
        '[data-map-canvas]': canvas,
        '[data-map-status]': status,
        '[data-route-controls]': controls,
        '[data-route-origin]': origin,
        '[data-route-destination]': destination,
        '[data-route-form]': { addEventListener(name, callback) { submit = callback; } },
    };
    const element = {
        dataset: { tripMap: JSON.stringify(data), tileUrl: 'https://tiles.example/{z}/{x}/{y}.png' },
        querySelector(selector) { return selectors[selector]; },
    };
    const L = {
        map() { return { fitBounds(bounds) { fits.push(bounds); } }; },
        tileLayer() {
            return { on(name, callback) { tileError = callback; return this; }, addTo() {} };
        },
        polyline(points, style) {
            const line = {
                points, style,
                addTo() { return this; },
                setLatLngs(value) { this.points = value; },
                getBounds() { return this.points; },
            };
            lines.push(line);
            return line;
        },
        circleMarker(coordinates, style) {
            const marker = {
                coordinates, style,
                bindPopup(label) { this.label = label; return this; },
                addTo() { return this; },
                setStyle(value) { this.style = { ...this.style, ...value }; },
            };
            markers.push(marker);
            return marker;
        },
    };

    vm.runInNewContext(source, {
        L, clipRoute, decodePolyline, isCoordinate, locateStops,
        document: { querySelectorAll() { return [element]; }, createElement() { return { textContent: '' }; } },
    });

    return {
        canvas, status, controls, lines, markers, fits,
        select(from, to) {
            origin.value = String(from);
            destination.value = String(to);
            let prevented = false;
            submit({ preventDefault() { prevented = true; } });
            return prevented;
        },
        failTiles() { tileError(); },
    };
}

test('shows the full route and enables the selection controls', () => {
    const browser = page();

    assert.equal(browser.controls.disabled, false);
    assert.equal(browser.lines.length, 2);
    assert.equal(browser.lines[0].style.color, '#b3bfbc');
    assert.deepEqual(browser.lines[1].points, [[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]]);
    assert.match(browser.status.textContent, /Begin → Eind/);
    assert.equal(browser.markers.length, 3);
});

test('selecting two stops updates the highlighted route and zooms to that segment', () => {
    const browser = page();

    assert.equal(browser.select(1, 2), true);

    assert.deepEqual(browser.lines[1].points, [[40.7, -120.95], [43.252, -126.453]]);
    assert.equal(browser.lines[0].points.length, 3);
    assert.deepEqual(browser.fits.at(-1), browser.lines[1].points);
    assert.match(browser.status.textContent, /Tussen → Eind/);
    assert.equal(browser.markers[0].style.color, '#64787b');
    assert.equal(browser.markers[1].style.color, '#1c6266');
});

test('reversed and equal stop choices clear the highlight and explain the invalid choice', () => {
    const browser = page();

    browser.select(2, 0);

    assert.equal(browser.lines[1].points.length, 0);
    assert.match(browser.status.textContent, /uitstaphalte/);
    browser.select(1, 1);
    assert.match(browser.status.textContent, /uitstaphalte/);
});

test('missing geometry hides the canvas and keeps controls disabled', () => {
    const browser = page({ ...trip(), geometry: null });

    assert.equal(browser.controls.disabled, true);
    assert.equal(browser.canvas.hidden, true);
    assert.equal(browser.lines.length, 0);
    assert.match(browser.status.textContent, /geen bruikbare routegeometrie/);
});

test('unmatched stops retain the full route without enabling an unreliable selection', () => {
    const data = trip();
    data.stops[1].coordinates = null;

    const browser = page(data);

    assert.equal(browser.controls.disabled, true);
    assert.equal(browser.lines[0].points.length, 3);
    assert.match(browser.status.textContent, /volledige route blijft zichtbaar/);
});

test('tile failures do not remove the route or stop markers', () => {
    const browser = page();

    browser.failTiles();

    assert.match(browser.status.textContent, /kaartachtergrond is niet beschikbaar/);
    assert.equal(browser.lines[1].points.length, 3);
    assert.equal(browser.markers.length, 3);
});

test('stop names are inserted as text rather than HTML', () => {
    const data = trip();
    data.stops[0].name = '<img src=x onerror=alert(1)>';

    const browser = page(data);

    assert.equal(browser.markers[0].label.textContent, '<img src=x onerror=alert(1)>');
    assert.equal(browser.markers[0].label.innerHTML, undefined);
});
