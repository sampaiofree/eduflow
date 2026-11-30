export function restorePage(key, total) {
    try {
        const page = Number(localStorage.getItem(key));
        if (Number.isInteger(page) && page >= 1 && page <= total) return page;
    } catch { /* Reading works without storage. */ }
    return 1;
}

export function savePage(key, page) {
    try { localStorage.setItem(key, String(page)); } catch { /* Reading works without storage. */ }
}

export function readerFullscreen(reader, beforeLayout = () => null) {
    const document = window.document;
    const element = reader.$refs.reader;
    let native = false;
    let changing = false;
    let destroyed = false;

    function setFullscreen(expanded) {
        const resize = beforeLayout();
        reader.fullscreen = expanded;
        document.body.classList.toggle('reader-fullscreen', expanded);
        reader.$nextTick(() => {
            if (destroyed) return;
            resize?.();
            reader.$refs.fullscreenButton?.focus({ preventScroll: true });
        });
    }

    function syncNative() {
        if (!changing && native && document.fullscreenElement !== element) {
            native = false;
            setFullscreen(false);
        }
    }

    document.addEventListener('fullscreenchange', syncNative);

    return {
        async toggle() {
            if (changing || destroyed) return;
            changing = true;
            try {
                if (!reader.fullscreen) {
                    setFullscreen(true);
                    try { await element.requestFullscreen?.(); } catch { /* The expanded layout is already active. */ }
                    native = document.fullscreenElement === element;
                } else {
                    try { if (native) await document.exitFullscreen(); } catch { /* Continue in native fullscreen if exit fails. */ }
                    native = document.fullscreenElement === element;
                    if (!native) setFullscreen(false);
                }
            } finally {
                changing = false;
            }
        },
        destroy() {
            destroyed = true;
            document.removeEventListener('fullscreenchange', syncNative);
            document.body.classList.remove('reader-fullscreen');
        },
    };
}
