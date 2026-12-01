const loaders = {
    pdf: async () => (await import('./pdf-reader-component.js')).pdfReader,
    images: async () => (await import('./image-reader.js')).createImageReader,
};

export async function registerMaterialReader(Alpine, format, load = loaders) {
    if (!Object.hasOwn(loaders, format)) return;

    const name = format === 'images' ? 'imageReader' : 'pdfReader';
    try {
        Alpine.data(name, await load[format]());
    } catch {
        Alpine.data(name, () => ({
            page: 1, total: 0, loading: false, pageReady: false, error: true,
            go() {},
            commitPage(input) { input.value = this.page; },
            retry() { window.location.reload(); },
        }));
    }
}
