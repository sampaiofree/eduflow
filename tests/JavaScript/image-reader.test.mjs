import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createImageReader } from '../../resources/js/image-reader.js';

function readerHarness({ saved, blocked = false, load, decode } = {}) {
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
    const reader = createImageReader({ key: 'reading:2', pages: Array.from({ length: 24 }, (_, i) => '/' + (i + 1)) }, (url, signal, priority) => {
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
