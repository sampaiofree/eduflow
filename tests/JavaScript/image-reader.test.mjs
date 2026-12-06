import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createImageReader } from '../../resources/js/image-reader.js';

function readerHarness({ saved, blocked = false, pages = Array.from({ length: 24 }, (_, i) => ({ url: '/' + (i + 1) })), load, decode, reporting } = {}) {
    const requests = [];
    const gestures = new Map();
    const classes = new Set();
    const storage = new Map(saved === undefined ? [] : [['reading:2', String(saved)]]);
    globalThis.localStorage = {
        getItem: key => { if (blocked) throw new Error(); return storage.get(key); },
        setItem: (key, value) => { if (blocked) throw new Error(); storage.set(key, value); },
    };
    globalThis.window = { document: {
        body: { classList: { toggle: (name, on) => on ? classes.add(name) : classes.delete(name), remove: name => classes.delete(name) } },
        addEventListener() {},
        removeEventListener() {},
    } };
    const reader = createImageReader({ key: 'reading:2', pages, ...reporting }, (url, signal, priority) => {
        requests.push({ url, signal, priority });
        return load?.(url, signal, priority) ?? Promise.resolve(new Blob([url], { type: 'image/webp' }));
    }, decode ?? (async () => {}));
    const stage = {
        clientWidth: 360, clientHeight: 500, scrollTop: 0, scrollLeft: 0,
        addEventListener: (name, handler) => gestures.set(name, handler),
        getBoundingClientRect: () => ({ left: 0, top: 0 }),
    };
    const sheet = {
        style: {},
        getBoundingClientRect() {
            const scale = (Number.parseInt(this.style.width) || 100) / 100;
            return { left: -stage.scrollLeft, top: -stage.scrollTop, width: stage.clientWidth * scale, height: 640 * scale };
        },
    };
    const image = { removeAttribute() { delete this.src; } };
    reader.$refs = { reader: {}, image, stage, sheet, fullscreenButton: { focus() {} } };
    reader.$nextTick = callback => callback();

    return { reader, requests, gestures, classes, storage, image, stage };
}

test('restores one current page first and only then prepares its neighbors', async () => {
    const imageIsReady = Promise.withResolvers();
    const h = readerHarness({ saved: 4, decode: () => imageIsReady.promise });

    const loading = h.reader.init();
    assert.deepEqual(h.requests.map(({ url, priority }) => [url, priority]), [['/4', 'high']]);
    imageIsReady.resolve();
    await loading;

    assert.equal(h.reader.page, 4);
    assert.deepEqual(h.requests.map(request => request.url), ['/4', '/3', '/5']);
    await h.reader.go(5);
    assert.deepEqual(h.requests.map(request => request.url), ['/4', '/3', '/5', '/6']);
    assert.equal(h.storage.get('reading:2'), '5');
    h.reader.destroy();
});

test('moving the window cancels obsolete requests without rendering stale results', async () => {
    const deferred = new Map();
    const h = readerHarness({ load: url => {
        if (url === '/1') return Promise.resolve(new Blob(['1']));
        const operation = Promise.withResolvers();
        deferred.set(url, operation);
        return operation.promise;
    } });
    await h.reader.init();

    const secondPage = h.reader.go(2);
    const eighthPage = h.reader.go(8);
    assert.ok(h.requests.filter(request => request.url === '/2').every(request => request.signal.aborted));
    deferred.get('/2').resolve(new Blob(['2']));
    await secondPage;

    assert.equal(h.reader.pageReady, false);
    deferred.get('/8').resolve(new Blob(['8']));
    await eighthPage;
    assert.equal(h.reader.pageReady, true);
    assert.equal(h.storage.get('reading:2'), '8');
    assert.deepEqual(h.requests.slice(-3).map(request => request.url), ['/8', '/7', '/9']);
    h.reader.destroy();
});

test('a failed page preserves the last successful position and can be retried', async () => {
    let fail = true;
    const h = readerHarness({ load: url => url === '/2' && fail ? Promise.reject(new Error('network')) : undefined });
    await h.reader.init();
    await h.reader.go(2);

    assert.equal(h.reader.error, true);
    assert.equal(h.storage.get('reading:2'), '1');
    assert.equal(h.image.src, undefined);
    fail = false;
    await h.reader.retry();
    assert.equal(h.reader.error, false);
    assert.equal(h.storage.get('reading:2'), '2');
    h.reader.destroy();
});

test('turning to a page already downloading reuses the in-flight request', async () => {
    const nextPage = Promise.withResolvers();
    const h = readerHarness({
        pages: [{ url: '/1' }, { url: '/2' }],
        load: url => url === '/2' ? nextPage.promise : undefined,
    });
    await h.reader.init();

    const turn = h.reader.go(2);
    assert.equal(h.requests.filter(request => request.url === '/2').length, 1);
    assert.equal(h.requests.find(request => request.url === '/2').signal.aborted, false);
    nextPage.resolve(new Blob(['page 2']));
    await turn;

    assert.equal(h.reader.pageReady, true);
    assert.equal(h.storage.get('reading:2'), '2');
    h.reader.destroy();
});

test('the reader opens the original after the reading image times out', async context => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const report = context.mock.method(globalThis, 'fetch', async () => {});
    const stalled = Promise.withResolvers();
    const h = readerHarness({
        pages: [{ url: '/reading', detailUrl: '/original' }],
        load: url => url === '/reading' ? stalled.promise : undefined,
        reporting: { failureUrl: '/failure', source: 'r2', version: 3 },
    });

    const loading = h.reader.init();
    context.mock.timers.tick(12_000);
    await loading;

    assert.equal(h.requests[0].signal.aborted, true);
    assert.equal(h.reader.pageReady, true);
    assert.equal(h.reader.error, false);
    h.reader.setZoom(2);
    assert.deepEqual(h.requests.map(request => request.url), ['/reading', '/original']);
    assert.equal(report.mock.callCount(), 0);
    h.reader.destroy();
});

test('stalled variants share a 25-second deadline and report the failed attempts before retry', async context => {
    context.mock.timers.enable({ apis: ['setTimeout', 'Date'] });
    context.mock.method(performance, 'now', () => Date.now());
    const report = context.mock.method(globalThis, 'fetch', async () => {});
    const stalled = Promise.withResolvers();
    let fail = true;
    const h = readerHarness({
        pages: [{ url: '/reading', detailUrl: '/original' }],
        load: () => fail ? stalled.promise : undefined,
        reporting: { failureUrl: '/failure', source: 'r2', version: 3 },
    });

    const loading = h.reader.init();
    context.mock.timers.tick(12_000);
    await new Promise(setImmediate);
    const original = h.requests[1];
    assert.equal(original.url, '/original');
    assert.equal(original.signal.aborted, false);
    assert.equal(h.reader.error, false);
    assert.equal(report.mock.callCount(), 0);

    context.mock.timers.tick(13_000);
    await loading;

    assert.equal(original.signal.aborted, true);
    assert.equal(h.reader.loading, false);
    assert.equal(h.reader.error, true);
    assert.equal(report.mock.callCount(), 1);
    const [url, options] = report.mock.calls[0].arguments;
    assert.equal(url, '/failure');
    assert.deepEqual(JSON.parse(options.body), {
        reason: 'timeout', page: 1, version: 3, source: 'r2', variant: 'original', elapsed_ms: 25_000,
        reading_reason: 'timeout', reading_elapsed_ms: 12_000,
    });
    fail = false;
    await h.reader.retry();
    stalled.resolve(new Blob(['too late']));
    assert.equal(h.reader.error, false);
    assert.equal(h.reader.pageReady, true);
    h.reader.destroy();
});

test('leaving a page cancels its reading attempt without starting the original or reporting a failure', async context => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const report = context.mock.method(globalThis, 'fetch', async () => {});
    const stalled = Promise.withResolvers();
    const h = readerHarness({
        pages: [{ url: '/reading', detailUrl: '/original' }, { url: '/next' }, { url: '/last' }],
        load: url => url === '/reading' ? stalled.promise : undefined,
        reporting: { failureUrl: '/failure', source: 'laravel', version: 2 },
    });

    const loading = h.reader.init();
    await h.reader.go(3);
    await loading;

    assert.equal(h.requests[0].signal.aborted, true);
    assert.deepEqual(h.requests.map(request => request.url), ['/reading', '/last', '/next']);
    assert.equal(report.mock.callCount(), 0);
    assert.equal(h.reader.pageReady, true);
    h.reader.destroy();
});

test('zoom requests the original once and keeps the light image visible until the original is decoded', async () => {
    const decoding = Promise.withResolvers();
    const decodeStarted = Promise.withResolvers();
    let detailUrl;
    let decodeCount = 0;
    const h = readerHarness({
        pages: [{ url: '/reading', detailUrl: '/original' }],
        decode: imageUrl => {
            if (++decodeCount === 2) {
                detailUrl = imageUrl;
                decodeStarted.resolve();
                return decoding.promise;
            }
        },
    });
    await h.reader.init();
    const readingUrl = h.image.src;

    h.reader.setZoom(1.4);
    assert.deepEqual(h.requests.map(request => request.url), ['/reading']);
    h.reader.setZoom(1.5);
    h.reader.setZoom(2.5);
    await decodeStarted.promise;

    assert.deepEqual(h.requests.map(request => request.url), ['/reading', '/original']);
    assert.equal(h.image.src, readingUrl);
    assert.equal(h.reader.loading, false);
    decoding.resolve();
    await new Promise(setImmediate);
    assert.equal(h.image.src, detailUrl);
    h.reader.destroy();
});

test('a stalled original leaves the light image readable and a late original cannot replace another page', async context => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const originals = [Promise.withResolvers(), Promise.withResolvers()];
    let attempts = 0;
    const h = readerHarness({
        pages: [{ url: '/reading', detailUrl: '/original' }, { url: '/next' }],
        load: url => url === '/original' ? originals[attempts++].promise : undefined,
    });
    await h.reader.init();
    const readingUrl = h.image.src;

    h.reader.setZoom(2);
    context.mock.timers.tick(25_000);
    await new Promise(setImmediate);

    assert.equal(h.image.src, readingUrl);
    assert.equal(h.reader.error, false);
    assert.equal(h.requests.find(request => request.url === '/original').signal.aborted, true);
    h.reader.setZoom(1);
    h.reader.setZoom(2);
    await h.reader.go(2);
    const nextUrl = h.image.src;
    originals[0].resolve(new Blob(['timed out']));
    originals[1].resolve(new Blob(['old page']));
    await new Promise(setImmediate);

    assert.equal(attempts, 2);
    assert.equal(h.image.src, nextUrl);
    assert.equal(h.reader.pageReady, true);
    h.reader.destroy();
});

test('horizontal swipe pages at base scale and pinch leaves swipes disabled until zoom resets', async () => {
    const h = readerHarness({ blocked: true });
    await h.reader.init();
    const start = h.gestures.get('touchstart');
    const end = h.gestures.get('touchend');
    const move = h.gestures.get('touchmove');
    const point = (x, y) => ({ clientX: x, clientY: y });
    const touch = touches => ({ touches, cancelable: true, preventDefault() {} });

    start(touch([point(250, 200)]));
    end({ touches: [], changedTouches: [point(150, 205)] });
    assert.equal(h.reader.page, 2);
    await h.reader.showPage();

    start(touch([point(120, 200), point(220, 200)]));
    move(touch([point(70, 200), point(270, 200)]));
    end({ touches: [], changedTouches: [point(70, 200)] });
    assert.equal(h.reader.zoom, 2);
    assert.ok(h.stage.scrollLeft > 0);

    start(touch([point(250, 200)]));
    end({ touches: [], changedTouches: [point(120, 200)] });
    assert.equal(h.reader.page, 2);
    h.reader.setZoom(1);
    assert.equal(h.reader.zoom, 1);

    await h.reader.toggleFullscreen();
    assert.ok(h.classes.has('reader-fullscreen'));
    await h.reader.toggleFullscreen();
    assert.ok(!h.classes.has('reader-fullscreen'));
    h.reader.destroy();
});
