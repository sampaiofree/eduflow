import { readerFullscreen, restorePage, savePage } from './material-reader.js';

const minZoom = 1;
const maxZoom = 3;
const detailZoom = 1.5;
const readingTimeout = 12_000;
const originalTimeout = 25_000;

async function fetchPage(url, signal, priority) {
    const response = await fetch(url, { signal, priority, credentials: 'omit' });
    if (!response.ok || response.headers.get('Content-Type') !== 'image/webp') {
        throw Object.assign(new Error('Imagem indisponível.'), { status: response.status });
    }
    return response.blob();
}

async function decodeImage(url, signal) {
    signal.throwIfAborted();
    const image = new Image();
    const abort = () => image.removeAttribute('src');
    signal.addEventListener('abort', abort, { once: true });
    try {
        image.src = url;
        await image.decode();
    } finally {
        signal.removeEventListener('abort', abort);
    }
}

async function withDeadline(controller, timeout, operation) {
    const { signal } = controller;
    signal.throwIfAborted();
    let abort;
    const cancelled = new Promise((_, reject) => {
        abort = () => reject(signal.reason);
        signal.addEventListener('abort', abort, { once: true });
    });
    const timer = setTimeout(() => controller.abort(), timeout);
    try {
        return await Promise.race([cancelled, operation(signal)]);
    } finally {
        clearTimeout(timer);
        signal.removeEventListener('abort', abort);
    }
}

function centerOf(first, second) {
    return { x: (first.clientX + second.clientX) / 2, y: (first.clientY + second.clientY) / 2 };
}

function touchSpan(first, second) {
    return Math.hypot(first.clientX - second.clientX, first.clientY - second.clientY);
}

export function createImageReader(config, load = fetchPage, decode = decodeImage) {
    const entries = new Map();
    let fullscreen;
    let events;
    let generation = 0;
    let gesture;
    let pinch;
    let detail;

    function evict(page) {
        const entry = entries.get(page);
        if (!entry) return;
        entry.controller.abort();
        if (entry.url) URL.revokeObjectURL(entry.url);
        entries.delete(page);
    }

    function retainWindow(page, total) {
        for (const cached of entries.keys()) {
            if (cached < 1 || cached > total || Math.abs(cached - page) > 1) evict(cached);
        }
    }

    function discardDetail() {
        if (!detail) return;
        detail.controller.abort();
        if (detail.url) URL.revokeObjectURL(detail.url);
        detail = undefined;
    }

    function prepare(page, priority) {
        const cached = entries.get(page);
        if (cached) return cached;

        const { url, detailUrl } = config.pages[page - 1];
        const controller = new AbortController();
        const entry = { controller, timeout: detailUrl ? readingTimeout : originalTimeout, url: null };
        const reading = withDeadline(controller, entry.timeout, signal => load(url, signal, priority));
        entry.loaded = reading.catch(error => {
            if (!detailUrl || error.status !== 404 || controller.signal.aborted) throw error;
            return withDeadline(controller, originalTimeout, signal => load(detailUrl, signal, priority));
        }).then(blob => {
            controller.signal.throwIfAborted();
            entry.url = URL.createObjectURL(blob);
            return entry.url;
        }).catch(error => {
            if (entries.get(page) === entry) evict(page);
            throw error;
        });
        entries.set(page, entry);
        return entry;
    }

    async function loadDetail(page, image) {
        const { detailUrl } = config.pages[page - 1];
        if (!detailUrl || detail) return;

        const entry = detail = { controller: new AbortController(), url: null };
        try {
            await withDeadline(entry.controller, originalTimeout, async signal => {
                const blob = await load(detailUrl, signal, 'high');
                signal.throwIfAborted();
                entry.url = URL.createObjectURL(blob);
                await decode(entry.url, signal);
            });
            if (detail === entry) image.src = entry.url;
        } catch {
            if (detail === entry) discardDetail();
        }
    }

    return {
        page: 1, total: config.pages.length, zoom: 1, minZoom, maxZoom,
        loading: true, pageReady: false, fullscreen: false, error: false,
        init() {
            fullscreen = readerFullscreen(this);
            events = new AbortController();
            this.listenForGestures(events.signal);
            this.page = restorePage(config.key, this.total);
            return this.showPage();
        },
        async showPage() {
            const current = ++generation;
            const page = this.page;
            const image = this.$refs.image;
            this.pageReady = false;
            this.error = false;
            this.loading = true;
            image.removeAttribute('src');
            discardDetail();
            retainWindow(page, this.total);

            try {
                if (!this.total) throw new Error('Apostila sem páginas.');
                const entry = prepare(page, 'high');
                const url = await withDeadline(entry.controller, entry.timeout, async signal => {
                    const url = await entry.loaded;
                    if (current === generation) await decode(url, signal);
                    return url;
                });
                if (current !== generation) return;
                image.src = url;
                this.pageReady = true;
                savePage(config.key, page);
                for (const adjacent of [page - 1, page + 1]) {
                    if (adjacent >= 1 && adjacent <= this.total) prepare(adjacent, 'low').loaded.catch(() => {});
                }
            } catch {
                if (current !== generation) return;
                evict(page);
                this.error = true;
            } finally {
                if (current === generation) this.loading = false;
            }
        },
        go(page) {
            if (!Number.isInteger(page) || page < 1 || page > this.total || page === this.page) return;
            this.page = page;
            this.zoom = 1;
            this.$refs.sheet.style.width = '100%';
            this.$refs.stage.scrollTop = 0;
            this.$refs.stage.scrollLeft = 0;
            return this.showPage();
        },
        retry() {
            if (!this.loading) return this.showPage();
        },
        changeZoom(delta) {
            return this.setZoom(this.zoom + delta);
        },
        setZoom(value, source, target) {
            if (!this.pageReady) return;
            const { stage, sheet } = this.$refs;
            const viewport = stage.getBoundingClientRect();
            const bounds = sheet.getBoundingClientRect();
            const anchor = source ?? { x: viewport.left + stage.clientWidth / 2, y: viewport.top + stage.clientHeight / 2 };
            const destination = target ?? anchor;
            const x = (anchor.x - bounds.left) / bounds.width;
            const y = (anchor.y - bounds.top) / bounds.height;
            const previousZoom = this.zoom;
            this.zoom = Math.min(maxZoom, Math.max(minZoom, value));
            sheet.style.width = (this.zoom * 100) + '%';
            const resized = sheet.getBoundingClientRect();
            stage.scrollLeft += resized.left + x * resized.width - destination.x;
            stage.scrollTop += resized.top + y * resized.height - destination.y;
            if (previousZoom < detailZoom && this.zoom >= detailZoom) {
                void loadDetail(this.page, this.$refs.image);
            }
        },
        listenForGestures(signal) {
            const stage = this.$refs.stage;
            stage.addEventListener('touchstart', event => {
                if (event.touches.length === 2 && this.pageReady) {
                    const first = event.touches[0];
                    const second = event.touches[1];
                    pinch = { span: touchSpan(first, second), center: centerOf(first, second) };
                    gesture = null;
                    if (event.cancelable) event.preventDefault();
                } else if (event.touches.length === 1 && !pinch && this.zoom === 1) {
                    const touch = event.touches[0];
                    gesture = { x: touch.clientX, y: touch.clientY, page: this.page };
                } else {
                    gesture = null;
                }
            }, { signal, passive: false });
            stage.addEventListener('touchmove', event => {
                if (pinch && event.touches.length === 2) {
                    if (event.cancelable) event.preventDefault();
                    const first = event.touches[0];
                    const second = event.touches[1];
                    const span = touchSpan(first, second);
                    const center = centerOf(first, second);
                    if (pinch.span > 0) this.setZoom(this.zoom * span / pinch.span, pinch.center, center);
                    pinch = { span, center };
                } else if (gesture && event.touches.length === 1) {
                    const touch = event.touches[0];
                    const dx = Math.abs(touch.clientX - gesture.x);
                    const dy = Math.abs(touch.clientY - gesture.y);
                    if (dy > 12 && dy > dx) gesture = null;
                    else if (dx > 12 && dx > dy * 1.3 && event.cancelable) event.preventDefault();
                }
            }, { signal, passive: false });
            stage.addEventListener('touchend', event => {
                if (event.touches.length) return;
                const swipe = gesture;
                gesture = pinch = null;
                if (!swipe || this.zoom !== 1 || swipe.page !== this.page) return;
                const touch = event.changedTouches[0];
                const dx = touch.clientX - swipe.x;
                const dy = touch.clientY - swipe.y;
                if (Math.abs(dx) >= 44 && Math.abs(dx) > Math.abs(dy) * 1.3) this.go(this.page + (dx < 0 ? 1 : -1));
            }, { signal });
            stage.addEventListener('touchcancel', () => { gesture = pinch = null; }, { signal });
        },
        toggleFullscreen() {
            return fullscreen?.toggle();
        },
        destroy() {
            generation++;
            events?.abort();
            fullscreen?.destroy();
            discardDetail();
            for (const page of entries.keys()) evict(page);
        },
    };
}
