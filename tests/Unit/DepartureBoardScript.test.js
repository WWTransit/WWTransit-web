import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const source = await readFile(new URL('../../resources/js/departure-board.js', import.meta.url), 'utf8');
const settle = () => new Promise((resolve) => setImmediate(resolve));

function page({ updateFails = false, boardFails = false, dateTime = null, mode = null } = {}) {
    const calls = [];
    const frames = [];
    const listeners = {};
    const warnings = [];
    const status = { textContent: '', replaceChildren() {} };
    const nextBoard = {
        dataset: { boardUrl: 'http://localhost/vertrektijden?stopId=clicked', stopName: 'Gekozen halte', boardError: 'false' },
        classList: { add() {}, remove() {} },
        setAttribute() {}, removeAttribute() {},
    };
    let board = {
        ...nextBoard,
        dataset: {
            ...nextBoard.dataset,
            boardUrl: `http://localhost/vertrektijden?stopId=initial${dateTime ? `&dateTime=${encodeURIComponent(dateTime)}` : ''}${mode ? `&mode=${mode}` : ''}`,
            selectionUrl: '/haltes/selecteren', identifierUpdateUrl: '/haltes/identifier',
        },
        replaceWith(value) { board = value; },
    };
    const document = {
        getElementById(id) { return id === 'departure-board' ? board : status; },
        querySelector() { return { content: 'csrf-token' }; },
        dispatchEvent() {},
        addEventListener(name, callback) { listeners[name] = callback; },
        createElement() { return { dataset: {} }; },
        createTextNode(value) { return value; },
    };
    const context = {
        document, URL, URLSearchParams, AbortController,
        FormData: class { constructor(form) { return form.fields; } },
        window: { location: new URL('http://localhost/vertrektijden'), history: { pushState() {}, replaceState() {} }, addEventListener() {} },
        CustomEvent: class {},
        DOMParser: class { parseFromString() { return { getElementById() { return nextBoard; } }; } },
        requestAnimationFrame(callback) { frames.push(callback); },
        console: { warn(value) { warnings.push(value); } },
        async fetch(url, options) {
            calls.push({ url: String(url), options, visibleStop: board.dataset.stopName });
            if (options.method === 'PATCH' && updateFails) {
                throw new Error('Connection lost');
            }
            return { ok: !boardFails || options.method === 'POST', status: boardFails ? 500 : 200, async text() { return 'board'; } };
        },
    };
    vm.runInNewContext(source, context);

    return {
        calls, frames, warnings, status,
        async click(selection = 'selection-token') {
            const link = { href: 'http://localhost/vertrektijden?stopId=clicked', dataset: selection === null ? {} : { stopSelection: selection } };
            listeners.click({ target: { closest() { return link; } }, button: 0, preventDefault() {} });
            await settle();
        },
        paint() { frames.shift()(); },
        async filter(mode, selectedDateTime = '') {
            let prevented = false;
            const form = {
                action: 'http://localhost/vertrektijden',
                fields: [['stopId', 'initial'], ['tz', 'Europe/London'], ['mode', mode], ['dateTime', selectedDateTime]],
            };
            listeners.submit({
                target: { closest() { return form; } },
                preventDefault() { prevented = true; },
            });
            await settle();
            return prevented;
        },
    };
}

test('identifier update starts after the board has been replaced and painted', async () => {
    const browser = page();

    await browser.click();

    assert.equal(browser.calls.length, 2);
    assert.equal(browser.calls[0].options.method, 'POST');
    assert.equal(browser.status.textContent, 'Vertrektijden voor Gekozen halte bijgewerkt.');
    browser.paint();
    assert.equal(browser.calls.length, 2);
    browser.paint();
    await settle();
    const update = browser.calls[2];
    assert.equal(update.url, '/haltes/identifier');
    assert.equal(update.options.method, 'PATCH');
    assert.deepEqual(JSON.parse(update.options.body), { selection: 'selection-token' });
    assert.equal(update.options.headers['X-CSRF-TOKEN'], 'csrf-token');
    assert.equal(update.visibleStop, 'Gekozen halte');
});

test('failed metadata updates leave the loaded board and status intact', async () => {
    const browser = page({ updateFails: true });
    await browser.click();

    browser.paint();
    browser.paint();
    await settle();

    assert.equal(browser.warnings.length, 1);
    assert.equal(browser.status.textContent, 'Vertrektijden voor Gekozen halte bijgewerkt.');
    assert.equal(browser.calls.length, 3);
});

test('refreshing a board without a clicked suggestion does not update identifiers', async () => {
    const browser = page();

    await browser.click(null);

    assert.equal(browser.calls.length, 1);
    assert.equal(browser.frames.length, 0);
});

test('a failed board request does not start a metadata update', async () => {
    const browser = page({ boardFails: true });

    await browser.click();

    assert.equal(browser.calls.length, 2);
    assert.equal(browser.frames.length, 0);
});

test('filter submission loads the board with the selected mode, stop and timezone', async () => {
    const browser = page();

    assert.equal(await browser.filter('REGIONAL_RAIL'), true);

    assert.equal(browser.calls.length, 1);
    const url = new URL(browser.calls[0].url);
    assert.equal(url.searchParams.get('mode'), 'REGIONAL_RAIL');
    assert.equal(url.searchParams.get('stopId'), 'initial');
    assert.equal(url.searchParams.get('tz'), 'Europe/London');
    assert.equal(browser.calls[0].options.headers['X-Departure-Board'], '1');
});

test('selecting all modes submits an empty mode to clear the filter', async () => {
    const browser = page();

    await browser.filter('');

    assert.equal(new URL(browser.calls[0].url).searchParams.get('mode'), '');
});

test('filter submission sends the picker date and time unchanged to Laravel', async () => {
    const browser = page();

    await browser.filter('REGIONAL_RAIL', '2026-11-28T14:00');

    assert.equal(new URL(browser.calls[0].url).searchParams.get('dateTime'), '2026-11-28T14:00');
});

test('choosing another stop preserves the selected date, time and transport mode', async () => {
    const browser = page({ dateTime: '28-11-2026 14:00', mode: 'SUBWAY' });

    await browser.click();

    const url = new URL(browser.calls[1].url);
    assert.equal(url.searchParams.get('dateTime'), '28-11-2026 14:00');
    assert.equal(url.searchParams.get('mode'), 'SUBWAY');
    assert.equal(url.searchParams.get('stopId'), 'clicked');
});

test('choosing another stop preserves the transport mode without a date filter', async () => {
    const browser = page({ mode: 'FERRY' });

    await browser.click();

    const url = new URL(browser.calls[1].url);
    assert.equal(url.searchParams.get('mode'), 'FERRY');
    assert.equal(url.searchParams.has('dateTime'), false);
});

test('the now link can clear the selected date and time', async () => {
    const browser = page({ dateTime: '28-11-2026 14:00' });

    await browser.click(null);

    assert.equal(new URL(browser.calls[0].url).searchParams.has('dateTime'), false);
});
