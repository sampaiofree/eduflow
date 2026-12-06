import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createPdfReader } from '../../resources/js/pdf-reader.js';

function readerHarness(saved = null, blocked = false, failFirst = false) {
    const calls = { pages: [], urls: [], renders: 0, destroyed: 0, disconnected: 0, drawn: [], focused: 0 };
    const storage = new Map(saved === null ? [] : [['document:v1', saved]]);
    const classes = new Set();
    const listeners = new Map();
    globalThis.localStorage = {
        getItem: key => { if (blocked) throw new Error('blocked'); return storage.get(key) ?? null; },
        setItem: (key, value) => { if (blocked) throw new Error('blocked'); storage.set(key, value); },
    };
    globalThis.window = { devicePixelRatio: 1, document: {
        body: { classList: { toggle: (name, on) => on ? classes.add(name) : classes.delete(name), remove: name => classes.delete(name) } },
        addEventListener: (event, listener) => listeners.set(event, listener),
        removeEventListener: event => listeners.delete(event),
        fullscreenElement: null,
    } };
    let observer;
    globalThis.ResizeObserver = class {
        constructor(callback) { this.callback = callback; observer = this; }
        observe() {}
        disconnect() { calls.disconnected++; }
    };
    let nextRender;
    const task = { destroy: async () => { calls.destroyed++; }, promise: Promise.resolve({
        numPages: 6,
        getPage: async number => {
            calls.pages.push(number);
            return {
                getViewport: ({scale}) => ({ width: 595 * scale, height: 842 * scale }),
                render: ({ canvas }) => {
                    calls.renders++;
                    canvas.page = number;
                    const result = nextRender ?? { promise: Promise.resolve(), cancel() {} };
                    nextRender = null;
                    return result;
                },
                cleanup() {},
            };
        },
    }) };
    let touch;
    const api = {
        GlobalWorkerOptions: {},
        getDocument: options => {
            calls.urls.push(options.url);
            assert.equal(options.withCredentials, false);
            assert.equal(options.disableAutoFetch, true);
            assert.equal(options.disableStream, true);
            if (failFirst && calls.urls.length === 1) throw new Error('CDN unavailable');
            return task;
        },
        TouchManager: class {
            constructor(options) { touch = options; }
            destroy() {}
        },
    };
    const reader = createPdfReader({ url: 'https://assets.example.test/file.pdf', key: 'document:v1' }, '/worker.mjs', async () => api);
    let scrollLeft = 0;
    let scrollTop = 0;
    const stage = {
        clientWidth: 360,
        clientHeight: 300,
        clientLeft: 0,
        clientTop: 0,
        getBoundingClientRect: () => ({ left: 0, top: 0 }),
        get scrollLeft() { return scrollLeft; },
        set scrollLeft(value) { scrollLeft = Math.max(0, Math.min(parseFloat(sheet.style.width) - this.clientWidth, value)); },
        get scrollTop() { return scrollTop; },
        set scrollTop(value) { scrollTop = Math.max(0, Math.min(parseFloat(sheet.style.height) - this.clientHeight, value)); },
    };
    const sheet = { style: {}, getBoundingClientRect: () => ({
        left: Math.max(0, (stage.clientWidth - parseFloat(sheet.style.width)) / 2) - stage.scrollLeft,
        top: -stage.scrollTop,
    }) };
    const canvas = {
        style: {},
        ownerDocument: { createElement: () => ({ getContext: () => ({}) }) },
        getContext: () => ({ drawImage: source => calls.drawn.push(source.page) }),
    };
    reader.$refs = { stage, sheet, canvas, fullscreenButton: { focus: () => calls.focused++ }, reader: {} };
    reader.$nextTick = callback => callback();
    return {
        reader, calls, storage, classes, listeners, stage, sheet, canvas,
        observer: () => observer,
        touch: () => touch,
        deferRender: () => {
            const { promise, resolve } = Promise.withResolvers();
            const cancel = () => {};
            nextRender = { promise, cancel };
            return resolve;
        },
    };
}

test('restores a valid local page and renders it', async () => {
    const h = readerHarness('4'); await h.reader.init();
    assert.equal(h.reader.page, 4); assert.deepEqual(h.calls.pages, [4]); assert.equal(h.reader.loading, false);
    h.reader.destroy();
});

test('starts at page one when the saved page is invalid or belongs to an older file', async () => {
    for (const value of ['99', '-1', 'NaN', '2.5']) {
        const h = readerHarness(value); await h.reader.init(); assert.equal(h.reader.page, 1); h.reader.destroy();
    }
});

test('storage denial does not interrupt reading or page changes', async () => {
    const h = readerHarness(null, true); await h.reader.init(); h.reader.go(3); await h.reader.render();
    assert.equal(h.reader.page, 3); assert.equal(h.reader.error, false); h.reader.destroy();
});

test('page navigation clamps its range and remembers the rendered page', async () => {
    const h = readerHarness(); await h.reader.init(); await h.reader.go(100);
    assert.equal(h.reader.page, 6); assert.equal(h.storage.get('document:v1'), '6');
    await h.reader.go(-3); assert.equal(h.reader.page, 1);
    h.reader.destroy();
});

test('destroy closes the loading task and keeps the last rendered page', async () => {
    const h = readerHarness(); await h.reader.init(); h.reader.go(2); h.reader.destroy();
    assert.equal(h.storage.get('document:v1'), '1'); assert.equal(h.calls.destroyed, 1); assert.equal(h.calls.disconnected, 1);
});

test('height-only observer notifications do not cause a rendering loop', async t => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const h = readerHarness(); await h.reader.init(); const initial = h.calls.renders;
    h.observer().callback(); t.mock.timers.tick(200); await Promise.resolve();
    assert.equal(h.calls.renders, initial);
    h.reader.$refs.stage.clientWidth = 420; h.observer().callback(); t.mock.timers.tick(200); await h.reader.render();
    assert.ok(h.calls.renders > initial); h.reader.destroy();
});

test('fullscreen has a reversible fallback when the browser has no fullscreen API', async () => {
    const h = readerHarness(); await h.reader.init(); await h.reader.toggleFullscreen();
    assert.equal(h.reader.fullscreen, true); assert.equal(h.classes.has('reader-fullscreen'), true);
    await h.reader.toggleFullscreen();
    assert.equal(h.reader.fullscreen, false); assert.equal(h.classes.has('reader-fullscreen'), false);
    assert.equal(h.calls.focused, 2); h.reader.destroy();
});

test('leaving native fullscreen through the browser restores the reader and focus', async () => {
    const h = readerHarness();
    const element = h.reader.$refs.reader;
    element.requestFullscreen = async () => {
        window.document.fullscreenElement = element;
        h.listeners.get('fullscreenchange')();
    };
    await h.reader.init();
    await h.reader.toggleFullscreen();

    window.document.fullscreenElement = null;
    h.listeners.get('fullscreenchange')();

    assert.equal(h.reader.fullscreen, false);
    assert.equal(h.classes.has('reader-fullscreen'), false);
    assert.equal(h.calls.focused, 2);
    h.reader.destroy();
});

test('load errors expose the reader fallback without trapping navigation', async () => {
    const h = readerHarness();
    const reader = createPdfReader({ url: '/missing.pdf', key: 'document:v1' }, '/worker.mjs', async () => { throw new Error('load failed'); });
    reader.$refs = h.reader.$refs; reader.$nextTick = callback => callback(); await reader.init();
    assert.equal(reader.error, true); assert.equal(reader.loading, false); reader.destroy();
});

test('uses the same public URL on later renders and retains the page and zoom', async t => {
    t.mock.timers.enable({ apis: ['Date'], now: 100_000 });
    const h = readerHarness('4');
    await h.reader.init();
    h.reader.zoom = 1.5;

    t.mock.timers.tick(600_000);
    await h.reader.render();

    assert.deepEqual(h.calls.urls, ['https://assets.example.test/file.pdf']);
    assert.deepEqual(h.calls.pages, [4, 4]);
    assert.equal(h.reader.zoom, 1.5);
    assert.equal(h.reader.error, false);
    h.reader.destroy();
});

test('retry reopens the same CDN URL and restores the reading position after an outage', async () => {
    const h = readerHarness('3', false, true);
    await h.reader.init();
    assert.equal(h.reader.error, true);

    await h.reader.retry();

    assert.deepEqual(h.calls.urls, ['https://assets.example.test/file.pdf', 'https://assets.example.test/file.pdf']);
    assert.deepEqual(h.calls.pages, [3]);
    assert.equal(h.reader.error, false);
    h.reader.destroy();
});

test('a pinch keeps the point under the moving fingers and draws once when released', async () => {
    const h = readerHarness();
    await h.reader.init();

    const touch = h.touch();
    touch.onPinchStart();
    touch.onPinching([120, 150], 80, 120, 10, -5);
    assert.equal(h.reader.zoom, 1.5);
    assert.equal(h.sheet.style.width, '540px');
    assert.equal(h.canvas.style.transform, 'scale(1.5)');
    assert.equal(h.stage.scrollLeft, 50);
    assert.equal(Math.round(h.stage.scrollTop), 80);
    touch.onPinching([130, 145], 120, 160, 10, 5);
    assert.equal(h.calls.renders, 1);
    touch.onPinchEnd();
    await new Promise(setImmediate);

    assert.equal(h.reader.zoom, 2);
    assert.equal(h.calls.renders, 2);
    assert.equal(h.canvas.style.transform, '');
    assert.equal(h.stage.scrollLeft, 100);
    assert.equal(Math.round(h.stage.scrollTop), 150);
    h.reader.destroy();
});

test('pinch and buttons share the zoom limits and the width control resets to 100%', async () => {
    const h = readerHarness();
    await h.reader.init();

    const touch = h.touch();
    touch.onPinchStart();
    touch.onPinching([180, 150], 100, 10, 0, 0);
    assert.equal(h.reader.zoom, 0.5);
    touch.onPinching([180, 150], 10, 100, 0, 0);
    assert.equal(h.reader.zoom, 3);
    touch.onPinchEnd();
    await new Promise(setImmediate);
    await h.reader.changeZoom(0.25);
    assert.equal(h.reader.zoom, 3);

    await h.reader.setZoom(1);
    assert.equal(h.reader.zoom, 1);
    assert.equal(h.sheet.style.width, '360px');
    assert.equal(h.stage.scrollLeft, 0);
    h.reader.destroy();
});

test('switching pages discards an unfinished zoom render and starts the new page at the top', async () => {
    const h = readerHarness();
    await h.reader.init();
    const finishZoom = h.deferRender();
    const zoomRender = h.reader.changeZoom(0.25);
    await Promise.resolve();
    assert.equal(h.calls.renders, 2);
    h.stage.scrollTop = 100;
    h.stage.scrollLeft = 50;

    const navigation = h.reader.go(2);
    assert.equal(h.reader.pageReady, false);
    finishZoom();
    await Promise.all([navigation, zoomRender]);

    assert.deepEqual(h.calls.drawn, [1, 2]);
    assert.equal(h.reader.page, 2);
    assert.equal(h.reader.zoom, 1.25);
    assert.equal(h.stage.scrollLeft, 0);
    assert.equal(h.stage.scrollTop, 0);
    h.reader.destroy();
});

test('resize refits the page at the current zoom and keeps the reading position', async t => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const h = readerHarness();
    await h.reader.init();
    await h.reader.setZoom(2);
    h.stage.scrollLeft = 180;
    h.stage.scrollTop = 250;

    h.stage.clientWidth = 540;
    h.stage.clientHeight = 200;
    h.observer().callback();
    t.mock.timers.tick(180);
    await new Promise(setImmediate);

    assert.equal(h.reader.zoom, 2);
    assert.equal(h.sheet.style.width, '1080px');
    assert.equal(h.stage.scrollLeft, 270);
    assert.ok(Math.abs(h.stage.scrollTop - 500) < 1);
    h.reader.destroy();
});

test('large zoom keeps the raster within both canvas limits', async () => {
    const h = readerHarness();
    h.stage.clientWidth = 3000;
    window.devicePixelRatio = 3;
    await h.reader.init();
    await h.reader.setZoom(3);

    assert.equal(h.sheet.style.width, '9000px');
    assert.ok(h.canvas.width * h.canvas.height <= 8_000_000);
    assert.ok(Math.max(h.canvas.width, h.canvas.height) <= 4096);
    h.reader.destroy();
});

test('the page number field restores invalid text and accepts a direct jump', async () => {
    const h = readerHarness('3');
    await h.reader.init();
    const field = { value: '2.5' };

    h.reader.commitPage(field);
    assert.equal(field.value, 3);
    field.value = ' 5 ';
    h.reader.commitPage(field);
    await new Promise(setImmediate);

    assert.equal(field.value, 5);
    assert.deepEqual(h.calls.drawn, [3, 5]);
    h.reader.destroy();
});
