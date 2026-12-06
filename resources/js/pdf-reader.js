import { readerFullscreen, restorePage, savePage } from './material-reader.js';

const minZoom = 0.5;
const maxZoom = 3;
const maxCanvasPixels = 8_000_000;
const maxCanvasDimension = 4096;

function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

async function requestPdfAsset(url) {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (!response.ok) throw new Error('Arquivo indisponível.');

    return response.json();
}

export function createPdfReader(config, workerUrl, loadPdf = () => import('pdfjs-dist/legacy/build/pdf.mjs'), resolveAsset = requestPdfAsset) {
    let pdf = null;
    let pdfjs = null;
    let opening = null;
    let expiresAt = 0;
    let restoredPosition = false;
    let loadingTask = null;
    let renderTask = null;
    let generation = 0;
    let resizeTimer = null;
    let resizeObserver = null;
    let fullscreen = null;
    let touchManager = null;
    let touchEvents = null;
    let pinching = false;
    let bitmap = null;
    let layout = null;
    let viewportSize = null;
    let destroyed = false;
    function measureStage(stage) {
        return { width: stage.clientWidth, height: stage.clientHeight };
    }

    function stageCenter(stage) {
        const bounds = stage.getBoundingClientRect();
        return { x: bounds.left + stage.clientLeft + stage.clientWidth / 2, y: bounds.top + stage.clientTop + stage.clientHeight / 2 };
    }

    function pagePoint(sheet, x, y) {
        const bounds = sheet.getBoundingClientRect();
        return {
            horizontal: clamp((x - bounds.left) / layout.width, 0, 1),
            vertical: clamp((y - bounds.top) / layout.height, 0, 1),
        };
    }

    function readingPosition(stage, size = viewportSize) {
        if (!layout || !size) return null;

        const margin = Math.max(0, (size.width - layout.width) / 2);
        return {
            horizontal: clamp((stage.scrollLeft + size.width / 2 - margin) / layout.width, 0, 1),
            vertical: clamp((stage.scrollTop + size.height / 2) / layout.height, 0, 1),
        };
    }

    function placePage({ stage, sheet, canvas }, width, height, position, target) {
        sheet.style.width = `${width}px`;
        sheet.style.height = `${height}px`;
        const scale = width / bitmap.width;
        canvas.style.transform = scale === 1 ? '' : `scale(${scale})`;
        layout = { width, height };
        if (position) {
            const bounds = sheet.getBoundingClientRect();
            stage.scrollLeft += bounds.left + position.horizontal * width - target.x;
            stage.scrollTop += bounds.top + position.vertical * height - target.y;
        }
        viewportSize = measureStage(stage);
    }

    return {
        page: 1, total: 0, zoom: 1, loading: true, pageReady: false, error: false, fullscreen: false,
        minZoom, maxZoom,
        async init() {
            const { stage } = this.$refs;
            viewportSize = measureStage(stage);
            resizeObserver = new ResizeObserver(() => {
                const nextSize = measureStage(stage);
                if (nextSize.width === viewportSize.width) {
                    viewportSize = nextSize;
                    return;
                }
                this.resize(readingPosition(stage));
            });
            resizeObserver.observe(stage);
            fullscreen = readerFullscreen(this, () => {
                const position = readingPosition(stage);
                return () => this.resize(position);
            });

            try {
                await this.openDocument();
                if (destroyed) return;
                this.enablePinch();
                await this.render();
            } catch {
                if (!destroyed) { this.error = true; this.loading = false; }
            }
        },
        enablePinch() {
            if (destroyed || touchManager || !pdfjs?.TouchManager || !AbortSignal.any) return;

            const { stage, sheet } = this.$refs;
            touchEvents = new AbortController();
            touchManager = new pdfjs.TouchManager({
                container: stage,
                signal: touchEvents.signal,
                isPinchingDisabled: () => !this.pageReady,
                isPinchingStopped: () => !this.pageReady,
                onPinchStart: () => {
                    if (!this.pageReady) return;
                    pinching = true;
                    clearTimeout(resizeTimer);
                    generation++;
                    renderTask?.cancel();
                },
                onPinching: ([x, y], previousSpan, span, dx, dy) => {
                    if (!pinching || !this.pageReady) return;
                    this.zoom = clamp(this.zoom * span / previousSpan, minZoom, maxZoom);
                    this.previewZoom(pagePoint(sheet, x, y), { x: x + dx, y: y + dy });
                },
                onPanning: (dx, dy) => {
                    if (!pinching || !this.pageReady) return;
                    stage.scrollLeft -= dx;
                    stage.scrollTop -= dy;
                },
                onPinchEnd: () => {
                    if (!pinching) return;
                    pinching = false;
                    if (this.pageReady && (bitmap.zoom !== this.zoom || bitmap.stageWidth !== stage.clientWidth)) this.render();
                },
            });
        },
        previewZoom(position, target = stageCenter(this.$refs.stage)) {
            const width = this.$refs.stage.clientWidth;
            if (!width) return;

            const scale = (width / bitmap.stageWidth) * (this.zoom / bitmap.zoom);
            placePage(this.$refs, bitmap.width * scale, bitmap.height * scale, position, target);
        },
        resize(position) {
            const { stage } = this.$refs;
            viewportSize = measureStage(stage);
            if (!this.pageReady || !viewportSize.width) return;

            this.previewZoom(position);
            if (pinching || (bitmap.stageWidth === stage.clientWidth && bitmap.zoom === this.zoom)) return;

            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => this.render(), 180);
        },
        async openDocument() {
            if (opening) return opening;
            opening = (async () => {
                if (!pdfjs) pdfjs = await loadPdf();
                if (destroyed) return;

                pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;
                pdf = null;
                if (loadingTask) await loadingTask.destroy();
                if (destroyed) return;

                const asset = await resolveAsset(config.url);
                if (destroyed) return;

                expiresAt = Date.now() + asset.expiresIn * 1000;
                loadingTask = pdfjs.getDocument({ url: asset.url, isEvalSupported: false, disableStream: true, disableAutoFetch: true });
                pdf = await loadingTask.promise;
                if (destroyed) return;

                this.total = pdf.numPages;
                this.page = Math.min(this.page, this.total);
                if (!restoredPosition) {
                    restoredPosition = true;
                    this.page = restorePage(config.key, this.total);
                }
            })();
            try {
                await opening;
            } finally {
                opening = null;
            }
        },
        async retry() {
            if (this.loading || destroyed) return;
            this.loading = true;
            this.error = false;
            try {
                await this.openDocument();
                this.enablePinch();
                await this.render();
            } catch {
                if (!destroyed) { this.error = true; this.loading = false; }
            }
        },
        async render(renewed = false) {
            if ((!pdf && !opening) || destroyed || pinching) return;
            const current = ++generation;
            clearTimeout(resizeTimer);
            if (renderTask) {
                const previous = renderTask;
                previous.cancel();
                try { await previous.promise; } catch { /* A newer render replaces the previous one. */ }
            }
            if (destroyed || current !== generation) return;
            try {
                if (opening) await opening;
                else if (!renewed && Date.now() >= expiresAt - 5_000) await this.openDocument();
                if (destroyed || current !== generation) return;
                const page = await pdf.getPage(this.page);
                if (destroyed || current !== generation) return;
                const { stage, canvas } = this.$refs;
                const stageWidth = Math.max(1, stage.clientWidth);
                const zoom = this.zoom;
                const base = page.getViewport({ scale: 1 });
                const width = stageWidth * zoom;
                const viewport = page.getViewport({ scale: width / base.width });
                const { height } = viewport;
                const pixelRatio = Math.min(window.devicePixelRatio || 1, 2,
                    Math.sqrt(maxCanvasPixels / (width * height)), maxCanvasDimension / Math.max(width, height));
                const nextCanvas = canvas.ownerDocument.createElement('canvas');
                nextCanvas.width = Math.max(1, Math.floor(width * pixelRatio));
                nextCanvas.height = Math.max(1, Math.floor(height * pixelRatio));
                let task;
                try {
                    task = page.render({
                        canvas: nextCanvas,
                        canvasContext: nextCanvas.getContext('2d'),
                        viewport,
                        transform: [nextCanvas.width / viewport.width, 0, 0, nextCanvas.height / height, 0, 0],
                    });
                    renderTask = task;
                    await task.promise;
                    if (destroyed || current !== generation) return;

                    const position = this.pageReady ? readingPosition(stage) : null;
                    canvas.width = nextCanvas.width;
                    canvas.height = nextCanvas.height;
                    canvas.style.width = `${width}px`;
                    canvas.style.height = `${height}px`;
                    canvas.getContext('2d').drawImage(nextCanvas, 0, 0);
                    bitmap = { width, height, stageWidth, zoom };
                    this.previewZoom(position);
                    this.error = false;
                    this.loading = false;
                    this.pageReady = true;
                    savePage(config.key, this.page);
                    if (stage.clientWidth !== stageWidth) this.resize(readingPosition(stage));
                } finally {
                    if (renderTask === task) renderTask = null;
                    nextCanvas.width = 0;
                    nextCanvas.height = 0;
                    page.cleanup();
                }
            } catch (error) {
                if (error.name === 'RenderingCancelledException' || current !== generation || destroyed) return;
                if (!renewed && (Date.now() >= expiresAt || [401, 403].includes(error.status) || error.name === 'ResponseException')) {
                    try {
                        await this.openDocument();
                        if (current === generation) await this.render(true);
                        return;
                    } catch {
                        if (current !== generation || destroyed) return;
                    }
                }
                this.pageReady = false;
                this.error = true;
                this.loading = false;
            }
        },
        go(value) {
            if ((!pdf && !opening) || !this.total || !Number.isFinite(value)) return;
            const nextPage = clamp(Math.trunc(value), 1, this.total);
            if (nextPage === this.page) return;

            this.page = nextPage;
            this.pageReady = false;
            this.loading = true;
            pinching = false;
            this.$refs.stage.scrollLeft = 0;
            this.$refs.stage.scrollTop = 0;
            return this.render();
        },
        commitPage(input) {
            const value = input.value.trim();
            if (/^\d+$/.test(value)) this.go(Number(value));
            input.value = this.page;
        },
        changeZoom(delta) {
            return this.setZoom(this.zoom + delta);
        },
        setZoom(value) {
            if (!this.pageReady || pinching) return;
            const zoom = clamp(value, minZoom, maxZoom);
            if (zoom === this.zoom) return;

            this.zoom = zoom;
            const { stage } = this.$refs;
            this.previewZoom(readingPosition(stage));
            return this.render();
        },
        toggleFullscreen() {
            return fullscreen?.toggle();
        },
        destroy() {
            destroyed = true;
            generation++;
            clearTimeout(resizeTimer);
            resizeObserver?.disconnect();
            pinching = false;
            touchEvents?.abort();
            touchManager?.destroy();
            fullscreen?.destroy();
            renderTask?.cancel();
            loadingTask?.destroy().catch(() => {});
        },
    };
}
