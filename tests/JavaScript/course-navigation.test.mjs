import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initializeCourseNavigation } from '../../resources/js/course-navigation.js';

function navigationHarness(t, options = {}) {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const stored = options.stored ?? new Map();
    const frames = [];
    const scrolls = [];
    const transitions = [];
    const events = [];
    const entries = [];
    const documentListeners = new Map();
    const windowListeners = new Map();
    const initialView = options.view ?? 'apostilas';
    const scope = options.scope ?? 'public:1:2';
    const key = view => `eduflow:navigation:${scope}:${view}`;
    const location = new URL(`https://school.test/school/course/${initialView}${options.item ? '/10' : ''}${options.query ?? ''}`);

    function link(href, tab) {
        const url = new URL(href, location);
        const attributes = new Map();
        if (tab === initialView) attributes.set('aria-current', 'page');
        return Object.assign(url, {
            dataset: tab ? { courseTab: tab } : {},
            target: '',
            classList: { toggle() {} },
            hasAttribute: name => attributes.has(name),
            getAttribute: name => attributes.get(name),
            setAttribute: (name, value) => attributes.set(name, value),
            removeAttribute: name => attributes.delete(name),
        });
    }

    const tabs = ['apostilas', 'aulas', 'certificados', 'planos'].map(view => link(`/school/course/${view}${options.query ?? ''}`, view));
    const sections = options.item || ['certificados', 'planos'].includes(initialView) ? [] : ['apostilas', 'aulas'].map(view => ({
        dataset: { listTab: view },
        hidden: view !== initialView,
        modules: [{ dataset: { courseModule: view === 'apostilas' ? '1' : '2' }, open: true }],
        querySelector: () => ({ focus: () => events.push(`focus:${view}`) }),
        querySelectorAll() { return this.modules; },
    }));
    const status = { hidden: true };
    const main = { querySelectorAll: () => [] };
    const listen = map => (type, callback) => map.set(type, [...(map.get(type) ?? []), callback]);
    const emit = (map, type, event) => (map.get(type) ?? []).forEach(callback => callback(event));
    const history = {
        state: { unrelated: 'preserved' },
        replaceState(state) { this.state = state; },
        pushState(state, _, href) {
            entries.push({ href: location.href, state: this.state });
            this.state = state;
            location.href = href;
        },
    };
    const document = {
        body: { dataset: { courseKey: scope, courseView: initialView }, hasAttribute: () => options.item ?? false },
        readyState: 'complete',
        hidden: false,
        images: [],
        querySelectorAll: selector => selector === 'a[data-course-tab]' ? (options.item ? [] : tabs) : sections,
        querySelector: () => options.matchingPlan ? {} : null,
        getElementById: id => id === 'course-navigation-status' ? status : main,
        addEventListener: listen(documentListeners),
        dispatchEvent(event) {
            events.push(event.type);
            emit(documentListeners, event.type, event);
        },
    };
    const window = {
        scrollY: 0,
        performance: { getEntriesByType: () => [{ type: options.navigationType ?? 'navigate' }] },
        matchMedia: () => ({ matches: options.reducedMotion ?? false }),
        scrollTo: position => { scrolls.push(position.top); window.scrollY = position.top; },
        addEventListener: listen(windowListeners),
    };

    if (options.transitions) {
        document.startViewTransition = update => {
            let resolve;
            const finished = new Promise(done => { resolve = done; });
            const transition = {
                ready: Promise.resolve(),
                updateCallbackDone: Promise.resolve(),
                finished,
                skipTransition() { this.skipped = true; resolve(); },
                commit() { update(); },
                finish: resolve,
            };
            transitions.push(transition);
            return transition;
        };
    }

    const globals = {
        window, document, location, history,
        requestAnimationFrame: callback => { frames.push(callback); },
        sessionStorage: {
            getItem(name) {
                if (options.storageBlocked) throw new Error('Storage unavailable');
                return stored.get(name) ?? null;
            },
            setItem(name, value) {
                if (options.storageBlocked) throw new Error('Storage unavailable');
                stored.set(name, value);
            },
        },
    };
    for (const [name, value] of Object.entries(globals)) {
        const original = Object.getOwnPropertyDescriptor(globalThis, name);
        Object.defineProperty(globalThis, name, { value, configurable: true, writable: true });
        t.after(() => {
            if (original) Object.defineProperty(globalThis, name, original);
            else delete globalThis[name];
        });
    }

    return {
        tabs, sections, status, stored, scrolls, transitions, events, entries, history, window, location, document, key, link,
        frame() { while (frames.length) frames.shift()(); },
        click(target, overrides = {}) {
            const event = {
                button: 0, detail: 1, defaultPrevented: false,
                target: { closest: () => target },
                preventDefault() { this.defaultPrevented = true; },
                ...overrides,
            };
            emit(documentListeners, 'click', event);
            return event;
        },
        emitWindow(type, event = {}) { emit(windowListeners, type, event); },
        back() {
            const entry = entries.pop();
            location.href = entry.href;
            history.state = entry.state;
            emit(windowListeners, 'popstate', { state: entry.state });
        },
    };
}

test('switching local tabs restores scroll and modules without duplicating section events', t => {
    const page = navigationHarness(t);
    initializeCourseNavigation();
    page.window.scrollY = 420;
    page.sections[0].modules[0].open = false;

    const click = page.click(page.tabs[1]);
    page.window.scrollY = 180;
    page.click(page.tabs[0]);
    page.click(page.tabs[0]);

    assert.equal(click.defaultPrevented, true);
    assert.deepEqual(page.scrolls, [0, 420]);
    assert.equal(page.sections[0].hidden, false);
    assert.equal(page.sections[0].modules[0].open, false);
    assert.equal(page.tabs[0].getAttribute('aria-current'), 'page');
    assert.equal(page.events.filter(event => event === 'course:section-changed').length, 2);
    assert.equal(page.entries[0].state.unrelated, 'preserved');
});

test('pointer tab selections do not move focus to the section headings', t => {
    const page = navigationHarness(t, { transitions: true });
    initializeCourseNavigation();

    page.click(page.tabs[1]);
    page.transitions[0].commit();
    page.click(page.tabs[0]);
    page.transitions[1].commit();

    assert.equal(page.sections[0].hidden, false);
    assert.equal(page.location.pathname, '/school/course/apostilas');
    assert.deepEqual(page.events.filter(event => event.startsWith('focus:')), []);
});

test('keyboard tab selections focus the selected section headings', t => {
    const page = navigationHarness(t, { transitions: true });
    initializeCourseNavigation();

    page.click(page.tabs[1], { detail: 0 });
    page.transitions[0].commit();
    page.click(page.tabs[0], { detail: 0 });
    page.transitions[1].commit();

    assert.deepEqual(page.events.filter(event => event.startsWith('focus:')), ['focus:aulas', 'focus:apostilas']);
});

test('back and forward restore their own modules and leave scrolling to the browser', t => {
    const page = navigationHarness(t);
    initializeCourseNavigation();
    page.sections[0].modules[0].open = false;
    page.click(page.tabs[1]);
    const forwardUrl = page.location.href;
    page.click(page.tabs[0]);
    page.sections[0].modules[0].open = true;
    page.back();

    page.back();

    assert.equal(page.sections[0].hidden, false);
    assert.equal(page.sections[0].modules[0].open, false);
    assert.deepEqual(page.scrolls, [0, 0]);
    page.location.href = forwardUrl;
    page.emitWindow('popstate', { state: null });
    assert.equal(page.sections[1].hidden, false);
    assert.deepEqual(page.scrolls, [0, 0]);
});

test('only the last rapid tab selection commits even when skipped callbacks still run', t => {
    const page = navigationHarness(t, { transitions: true });
    initializeCourseNavigation();
    page.window.scrollY = 320;

    page.click(page.tabs[1]);
    page.click(page.tabs[0]);
    page.transitions[0].commit();
    page.transitions[1].commit();

    assert.equal(page.transitions[0].skipped, true);
    assert.equal(page.sections[0].hidden, false);
    assert.equal(page.location.pathname, '/school/course/apostilas');
    assert.equal(page.entries.length, 0);
    assert.equal(page.events.includes('course:section-changed'), false);
    page.click(page.tabs[1]);
    page.transitions[2].commit();
    page.transitions[2].commit();
    page.transitions[2].finish();
    assert.equal(page.sections[1].hidden, false);
    assert.equal(page.entries.length, 1);
    assert.equal(page.events.filter(event => event === 'course:section-changed').length, 1);
});

test('reduced motion changes the tab immediately without starting a transition', t => {
    const page = navigationHarness(t, { transitions: true, reducedMotion: true });
    initializeCourseNavigation();

    page.click(page.tabs[1]);

    assert.equal(page.transitions.length, 0);
    assert.equal(page.sections[1].hidden, false);
});

test('a transition API failure still navigates to the selected tab', t => {
    const page = navigationHarness(t, { transitions: true });
    page.document.startViewTransition = () => { throw new Error('Snapshot unavailable'); };
    initializeCourseNavigation();

    page.click(page.tabs[1]);

    assert.equal(page.location.pathname, '/school/course/aulas');
    assert.equal(page.sections[1].hidden, false);
});

test('blocked storage still preserves context between local tabs', t => {
    const page = navigationHarness(t, { storageBlocked: true });
    initializeCourseNavigation();
    page.window.scrollY = 520;

    page.click(page.tabs[1]);
    page.click(page.tabs[0]);

    assert.deepEqual(page.scrolls, [0, 520]);
    assert.equal(page.stored.size, 0);
});

test('returning from content restores the list before scrolling to its saved position', t => {
    const page = navigationHarness(t);
    page.stored.set(page.key('apostilas'), JSON.stringify({ top: 640, modules: [['1', false]] }));

    initializeCourseNavigation();
    page.frame();

    assert.equal(page.sections[0].modules[0].open, false);
    assert.deepEqual(page.scrolls, [640]);
});

for (const options of [{ navigationType: 'back_forward' }, { matchingPlan: true }, { query: '#main-content' }]) {
    test(`initial scrolling respects browser restoration, highlighted plans and anchors: ${JSON.stringify(options)}`, t => {
        const page = navigationHarness(t, options);
        page.stored.set(page.key('apostilas'), JSON.stringify({ top: 640, modules: [['1', false]] }));

        initializeCourseNavigation();
        page.frame();

        assert.deepEqual(page.scrolls, []);
        assert.equal(page.sections[0].modules[0].open, false);
    });
}

test('an initial restoration cannot scroll a newly selected tab', t => {
    const page = navigationHarness(t);
    page.stored.set(page.key('apostilas'), JSON.stringify({ top: 640, modules: [] }));
    initializeCourseNavigation();

    page.click(page.tabs[1]);
    page.frame();

    assert.deepEqual(page.scrolls, [0]);
});

test('damaged context and context from other schools or previews are ignored', t => {
    const page = navigationHarness(t);
    page.stored.set(page.key('apostilas'), JSON.stringify({ top: 640, modules: [null] }));
    page.stored.set('eduflow:navigation:public:9:2:apostilas', JSON.stringify({ top: 800, modules: [] }));
    page.stored.set('eduflow:navigation:preview:1:2:apostilas', JSON.stringify({ top: 900, modules: [] }));

    initializeCourseNavigation();
    page.frame();

    assert.deepEqual(page.scrolls, []);
});

test('full page navigation saves context and restores the loading state after pageshow', t => {
    const page = navigationHarness(t);
    initializeCourseNavigation();
    page.window.scrollY = 450;

    const click = page.click(page.tabs[3]);
    t.mock.timers.tick(149);
    assert.equal(page.status.hidden, true);
    t.mock.timers.tick(1);

    assert.equal(click.defaultPrevented, false);
    assert.equal(page.tabs[3].getAttribute('aria-busy'), 'true');
    assert.equal(page.status.hidden, false);
    assert.equal(JSON.parse(page.stored.get(page.key('apostilas'))).top, 450);
    page.emitWindow('pageshow', { persisted: true });
    assert.equal(page.status.hidden, true);
    assert.equal(page.tabs[3].hasAttribute('aria-busy'), false);
});

test('a stalled navigation releases its loading state after the timeout', t => {
    const page = navigationHarness(t);
    initializeCourseNavigation();

    page.click(page.tabs[3]);
    t.mock.timers.tick(15000);

    assert.equal(page.status.hidden, true);
    assert.equal(page.tabs[3].hasAttribute('aria-busy'), false);
    assert.equal(page.location.pathname, '/school/course/apostilas');
});

test('leaving a document cancels a pending local transition and preserves its actual URL', t => {
    const page = navigationHarness(t, { transitions: true });
    initializeCourseNavigation();
    page.window.scrollY = 380;
    page.click(page.tabs[1]);
    page.location.hash = '#main-content';

    page.emitWindow('pagehide');
    page.transitions[0].commit();

    assert.equal(page.transitions[0].skipped, true);
    assert.equal(page.location.pathname, '/school/course/apostilas');
    assert.equal(page.location.hash, '#main-content');
    assert.equal(JSON.parse(page.stored.get(page.key('apostilas'))).top, 380);
    assert.equal(page.events.includes('course:section-changed'), false);
});

test('readers never overwrite the saved list context', t => {
    const page = navigationHarness(t, { item: true });
    const original = JSON.stringify({ top: 640, modules: [['1', false]] });
    page.stored.set(page.key('apostilas'), original);
    initializeCourseNavigation();

    page.click(page.link('/school/course/apostilas'));
    page.emitWindow('pagehide');

    assert.equal(page.stored.get(page.key('apostilas')), original);
    assert.deepEqual(page.scrolls, []);
});

test('external links, downloads and modified clicks retain their native behavior', t => {
    const page = navigationHarness(t);
    initializeCourseNavigation();
    const download = page.link('/school/course/arquivo/pdf/1');
    download.setAttribute('download', '');
    const newTab = page.link('/school/course/aulas');
    newTab.target = '_blank';

    for (const [target, overrides] of [[page.link('https://other.test'), {}], [download, {}], [newTab, {}], [page.tabs[1], { ctrlKey: true }]]) {
        assert.equal(page.click(target, overrides).defaultPrevented, false);
    }

    assert.equal(page.entries.length, 0);
    assert.equal(page.stored.size, 0);
    assert.deepEqual(page.scrolls, []);
});
