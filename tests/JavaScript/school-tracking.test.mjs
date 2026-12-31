import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeSchoolTracking } from '../../resources/js/school-tracking.js';

function catalog(t, status) {
    const requests = [];
    const scripts = [];
    const error = { hidden: true };
    let visible = false;
    let choose;
    const notice = {
        addEventListener(type, handler) { choose = handler; },
        querySelector: () => error,
        querySelectorAll: () => [],
        remove() { visible = false; },
    };
    const template = {
        dataset: { schoolTracking: '/status', preference: '/choice', challenge: '/challenge' },
        content: { firstElementChild: notice },
        replaceWith() { visible = true; },
    };
    const link = { href: 'https://school.test/course?utm_medium=mail&page=2' };
    const outside = { href: 'https://other.test/course?utm_medium=other' };
    const fields = new Set(['utm_medium', 'q']);
    globalThis.location = new URL('https://school.test/catalog?utm_medium=mail&q=art#list');
    globalThis.history = { replaceState(state, title, url) { location.href = url; } };
    globalThis.window = {};
    globalThis.document = {
        createElement: tagName => ({ tagName }),
        head: { append: script => scripts.push(script) },
        querySelector: () => template,
        querySelectorAll: selector => selector.startsWith('a[')
            ? [link, outside] : [...fields].map(name => ({ name, remove: () => fields.delete(name) })),
    };
    const originalFetch = globalThis.fetch;
    globalThis.fetch = async (url, options) => {
        requests.push({ url, ...options });
        if (url === '/challenge') return Response.json({ csrf: 'token' });
        if (url === '/choice') return new Response(null, { status: status.saveError ? 422 : 204 });
        if (status.unavailable) throw new Error();
        return Response.json(status);
    };
    t.after(() => {
        globalThis.fetch = originalFetch;
        for (const key of ['document', 'window', 'location', 'history']) delete globalThis[key];
    });

    return {
        requests, scripts, link, outside, fields, error,
        visible: () => visible,
        choose: trackingPreference => choose({ target: { closest: () => ({ dataset: { trackingPreference } }) } }),
    };
}

test('a required choice delays the school PageView until consent is saved and confirmed', async t => {
    const status = { notice: true, pixelId: null };
    const page = catalog(t, status);
    await initializeSchoolTracking();
    assert.equal(page.visible(), true);
    assert.equal(page.scripts.length, 0);
    assert.deepEqual(page.requests.map(request => request.url), ['/status']);

    status.notice = false;
    status.pixelId = '00123456';
    await page.choose('yes');
    await initializeSchoolTracking();
    assert.equal(page.visible(), false);
    assert.equal(page.scripts.length, 1);
    assert.equal(page.requests[2].headers['X-CSRF-TOKEN'], 'token');
    assert.deepEqual(JSON.parse(page.requests[2].body), { preference: 'yes' });
    assert.deepEqual(window.fbq.queue.slice(2), [['trackSingle', '00123456', 'PageView']]);
});

test('an optional notice can be acknowledged without a second PageView', async t => {
    const page = catalog(t, { notice: true, pixelId: '123456' });
    await initializeSchoolTracking();
    assert.equal(page.visible(), true);
    assert.equal(page.scripts.length, 1);
    await page.choose('ack');
    assert.equal(page.visible(), false);
    assert.deepEqual(window.fbq.queue.slice(2), [['trackSingle', '123456', 'PageView']]);
});

for (const previous of [true, false]) {
    test('a ' + (previous ? 'previous' : 'new') + ' refusal clears internal campaign links and preserves search', async t => {
        const page = catalog(t, { notice: !previous, declined: previous, pixelId: null });
        await initializeSchoolTracking();
        if (!previous) await page.choose('no');
        assert.equal(page.visible(), false);
        assert.equal(page.scripts.length, 0);
        assert.equal(page.link.href, 'https://school.test/course?page=2');
        assert.equal(page.outside.href, 'https://other.test/course?utm_medium=other');
        assert.equal(location.href, 'https://school.test/catalog?q=art#list');
        assert.deepEqual([...page.fields], ['q']);
    });
}

test('a failed consent save leaves the notice available and the SDK unloaded', async t => {
    const page = catalog(t, { notice: true, saveError: true });
    await initializeSchoolTracking();
    await page.choose('yes');
    assert.equal(page.error.hidden, false);
    assert.equal(page.visible(), true);
    assert.deepEqual(page.scripts, []);
});

test('a failed preference check never starts tracking', async t => {
    const page = catalog(t, { unavailable: true });
    await initializeSchoolTracking();
    assert.deepEqual(page.scripts, []);
});
