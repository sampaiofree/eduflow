const coverSizes = '(min-width: 768px) 960px, 100vw';

function backgroundImages() {
    const queue = JSON.parse(document.body.dataset.courseImages || '[]');
    let active;
    let idle;
    let paused = false;
    const loaded = new Set();

    function schedule() {
        if (paused || active || idle || !queue.length || document.hidden || document.readyState !== 'complete') return;
        if (window.requestIdleCallback) {
            idle = window.requestIdleCallback(next, { timeout: 1500 });
        } else {
            idle = setTimeout(next, 100);
        }
    }

    function next() {
        idle = null;
        if (paused || document.hidden || active || !queue.length) return;
        const { src, srcset } = queue[0];
        const visible = Array.from(document.images).some(image =>
            image.complete && image.naturalWidth && (image.currentSrc === src || (srcset && image.src === src))
        );
        if (visible || loaded.has(src)) {
            queue.shift();
            schedule();
            return;
        }
        const image = new Image();
        active = image;
        image.fetchPriority = 'low';
        image.decoding = 'async';
        image.onload = image.onerror = () => {
            loaded.add(src);
            queue.shift();
            active = null;
            schedule();
        };
        if (srcset) {
            image.sizes = coverSizes;
            image.srcset = srcset;
        }
        image.src = src;
    }

    function pause() {
        paused = true;
        if (idle) {
            if (window.cancelIdleCallback) window.cancelIdleCallback(idle);
            else clearTimeout(idle);
            idle = null;
        }
        if (active) {
            active.onload = active.onerror = null;
            active.removeAttribute('srcset');
            active.removeAttribute('src');
            active = null;
        }
    }

    function resume() {
        paused = false;
        schedule();
    }

    window.addEventListener('load', schedule, { once: true });
    window.addEventListener('pagehide', pause);
    window.addEventListener('pageshow', resume);
    document.addEventListener('visibilitychange', () => document.hidden ? pause() : resume());
    schedule();
    return { pause, resume };
}

export function initializeCourseNavigation() {
    const scope = document.body.dataset.courseKey;
    if (!scope) return;

    const images = backgroundImages();
    const tabs = [...document.querySelectorAll('a[data-course-tab]')];
    const sections = [...document.querySelectorAll('[data-list-tab]')];
    const status = document.getElementById('course-navigation-status');
    let pendingLink;
    let showTimer;
    let resetTimer;
    let transition;
    let navigation = 0;
    let currentUrl = new URL(location.href);
    let currentView = document.body.dataset.courseView;
    const contexts = new Map();
    const isItem = document.body.hasAttribute('data-course-item');

    function contextKey() {
        return `eduflow:navigation:${scope}:${currentView}`;
    }

    function validContext(context) {
        return context && Number.isFinite(context.top) && context.top >= 0 && Array.isArray(context.modules)
            && context.modules.every(module => Array.isArray(module) && typeof module[0] === 'string' && typeof module[1] === 'boolean');
    }

    function readContext() {
        const key = contextKey();
        if (contexts.has(key)) return contexts.get(key);
        try {
            const context = JSON.parse(sessionStorage.getItem(key));
            if (validContext(context)) return context;
        } catch { /* Navigation also works without storage. */ }
    }

    function visibleSection() {
        return sections.find(section => !section.hidden) ?? document.getElementById('main-content');
    }

    function saveContext(saveHistory = true) {
        if (isItem) return;
        const context = {
            top: window.scrollY,
            modules: [...visibleSection().querySelectorAll('[data-course-module]')].map(module => [module.dataset.courseModule, module.open]),
        };
        const key = contextKey();
        contexts.set(key, context);
        try { sessionStorage.setItem(key, JSON.stringify(context)); } catch { /* Keep context in memory for local tabs. */ }
        if (saveHistory) history.replaceState({ ...history.state, courseNavigation: { key, context } }, '');
    }

    function restoreContext(context, scroll = true) {
        if (context) {
            const modules = new Map(context.modules);
            for (const module of visibleSection().querySelectorAll('[data-course-module]')) {
                if (modules.has(module.dataset.courseModule)) module.open = modules.get(module.dataset.courseModule) === true;
            }
        }
        if (scroll && !currentUrl.hash) window.scrollTo({ top: context?.top ?? 0, behavior: 'instant' });
    }

    function cancelTransition() {
        navigation++;
        transition?.skipTransition();
        transition = null;
    }

    function reset() {
        clearTimeout(showTimer);
        clearTimeout(resetTimer);
        pendingLink?.removeAttribute('aria-busy');
        pendingLink = null;
        if (status) status.hidden = true;
    }

    function showSection(link, focus) {
        for (const section of sections) {
            section.hidden = section.dataset.listTab !== link.dataset.courseTab;
            if (focus && !section.hidden) section.querySelector('h2')?.focus({ preventScroll: true });
        }
        for (const tab of tabs) {
            tab.classList.toggle('is-active', tab === link);
            if (tab === link) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        }
        document.dispatchEvent(new Event('course:section-changed'));
    }

    function localTab(link) {
        return link && sections.length > 1 && sections.some(section => section.dataset.listTab === link.dataset.courseTab);
    }

    function navigate(link, focus) {
        cancelTransition();
        const version = navigation;
        let committed = false;
        const update = () => {
            if (version !== navigation || committed) return;
            committed = true;
            const url = new URL(link.href);
            if (url.href === currentUrl.href) {
                images.resume();
                return;
            }
            saveContext();
            history.pushState(null, '', url.href);
            currentUrl = url;
            currentView = link.dataset.courseTab;
            showSection(link, focus);
            restoreContext(readContext());
            images.resume();
        };

        if (!document.startViewTransition || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            update();
            return;
        }
        try {
            const active = document.startViewTransition(update);
            transition = active;
            active.ready.catch(() => {});
            active.updateCallbackDone.catch(update);
            active.finished.catch(() => {}).finally(() => {
                if (transition === active) transition = null;
            });
        } catch {
            update();
        }
    }

    window.addEventListener('popstate', event => {
        cancelTransition();
        reset();
        saveContext(false);
        currentUrl = new URL(location.href);
        const link = tabs.find(tab => tab.pathname === location.pathname);
        if (localTab(link)) {
            currentView = link.dataset.courseTab;
            if (link.getAttribute('aria-current') !== 'page') showSection(link, false);
            const entry = event.state?.courseNavigation;
            restoreContext(entry?.key === contextKey() && validContext(entry.context) ? entry.context : readContext(), false);
        }
        images.resume();
    });
    window.addEventListener('pageshow', () => {
        cancelTransition();
        reset();
    });
    window.addEventListener('pagehide', () => {
        cancelTransition();
        saveContext();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) saveContext();
    });

    if (!isItem) {
        const context = readContext();
        restoreContext(context, false);
        const returning = window.performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
        if (context && !returning && !document.querySelector('[data-matching-plan]')) {
            const initialUrl = currentUrl.href;
            requestAnimationFrame(() => {
                if (currentUrl.href === initialUrl) restoreContext(context);
            });
        }
    }

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest?.('a[href]');
        if (!link || link.origin !== location.origin || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        const tab = tabs.find(tab => tab.href === link.href);
        if (link.pathname === location.pathname && link.search === location.search && !transition) return;
        reset();
        images.pause();
        if (localTab(tab)) {
            event.preventDefault();
            navigate(tab, event.detail === 0);
            return;
        }
        cancelTransition();
        saveContext();
        pendingLink = link;
        link.setAttribute('aria-busy', 'true');
        showTimer = setTimeout(() => { if (status) status.hidden = false; }, 150);
        resetTimer = setTimeout(() => { reset(); images.resume(); }, 15000);
    });
}
