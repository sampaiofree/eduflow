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
    let saveTimer = null;
    let resizeTimer = null;
    let resizeObserver = null;
    let fullscreenListener = null;
    let nativeFullscreen = false;
    let destroyed = false;
    const savePosition = (page) => {
        try { localStorage.setItem(config.key, String(page)); } catch { /* Reading works without storage. */ }
    };

    return {
        page: 1, total: 0, zoom: 1, loading: true, error: false, fullscreen: false,
        async init() {
            try {
                await this.openDocument();
                if (destroyed) return;
                await this.render();
            } catch {
                if (!destroyed) { this.error = true; this.loading = false; }
            }

            if (destroyed) return;
            let width = this.$refs.stage.clientWidth;
            resizeObserver = new ResizeObserver(() => {
                const nextWidth = this.$refs.stage.clientWidth;
                if (Math.abs(nextWidth - width) < 1) return;
                width = nextWidth;
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => this.render(), 180);
            });
            resizeObserver.observe(this.$refs.stage);
            fullscreenListener = () => {
                if (nativeFullscreen && ! window.document.fullscreenElement) {
                    nativeFullscreen = false;
                    this.fullscreen = false;
                    window.document.body.classList.remove('reader-fullscreen');
                    this.$nextTick(() => this.render());
                }
            };
            window.document.addEventListener('fullscreenchange', fullscreenListener);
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
                loadingTask = pdfjs.getDocument({ url: asset.url, isEvalSupported: false });
                pdf = await loadingTask.promise;
                if (destroyed) return;

                this.total = pdf.numPages;
                this.page = Math.min(this.page, this.total);
                if (!restoredPosition) {
                    restoredPosition = true;
                    try {
                        const saved = Number(localStorage.getItem(config.key));
                        if (Number.isInteger(saved) && saved >= 1 && saved <= this.total) this.page = saved;
                    } catch { /* Reading works without storage. */ }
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
                await this.render();
            } catch {
                if (!destroyed) { this.error = true; this.loading = false; }
            }
        },
        async render(renewed = false) {
            if (!pdf || destroyed) return;
            const current = ++generation;
            if (renderTask) {
                renderTask.cancel();
                try { await renderTask.promise; } catch { /* A newer render replaces the previous one. */ }
            }
            if (destroyed || current !== generation) return;
            this.loading = true;
            try {
                if (Date.now() >= expiresAt - 5_000) await this.openDocument();
                if (destroyed || current !== generation) return;
                const page = await pdf.getPage(this.page);
                if (destroyed || current !== generation) return;
                const base = page.getViewport({ scale: 1 });
                const fit = Math.max(0.2, (this.$refs.stage.clientWidth - 32) / base.width);
                const viewport = page.getViewport({ scale: fit * this.zoom });
                const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
                const canvas = this.$refs.canvas;
                canvas.width = Math.floor(viewport.width * pixelRatio);
                canvas.height = Math.floor(viewport.height * pixelRatio);
                canvas.style.width = `${viewport.width}px`;
                canvas.style.height = `${viewport.height}px`;
                renderTask = page.render({ canvas, canvasContext: canvas.getContext('2d'), viewport, transform: pixelRatio === 1 ? null : [pixelRatio, 0, 0, pixelRatio, 0, 0] });
                await renderTask.promise;
                if (current === generation) { this.error = false; this.loading = false; }
                page.cleanup();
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
                this.error = true;
                this.loading = false;
            }
        },
        go(value) {
            if (!pdf || !Number.isFinite(value)) return;
            this.page = Math.min(this.total, Math.max(1, Math.trunc(value)));
            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => savePosition(this.page), 200);
            this.render();
        },
        changeZoom(delta) {
            this.zoom = Math.min(3, Math.max(0.5, this.zoom + delta));
            this.render();
        },
        async toggleFullscreen() {
            this.fullscreen = !this.fullscreen;
            window.document.body.classList.toggle('reader-fullscreen', this.fullscreen);
            if (this.fullscreen && this.$refs.reader.requestFullscreen) {
                try { await this.$refs.reader.requestFullscreen(); nativeFullscreen = true; } catch { nativeFullscreen = false; }
            } else if (window.document.fullscreenElement) {
                await window.document.exitFullscreen().catch(() => {});
            }
            this.$nextTick(() => this.render());
        },
        destroy() {
            destroyed = true;
            generation++;
            clearTimeout(saveTimer);
            clearTimeout(resizeTimer);
            if (pdf) savePosition(this.page);
            resizeObserver?.disconnect();
            if (fullscreenListener) window.document.removeEventListener('fullscreenchange', fullscreenListener);
            renderTask?.cancel();
            loadingTask?.destroy().catch(() => {});
            window.document.body.classList.remove('reader-fullscreen');
        },
    };
}
