export function initializeFocusVisibility() {
    document.addEventListener('pointerdown', () => {
        document.documentElement.dataset.focusInput = 'pointer';
    }, true);

    document.addEventListener('keydown', event => {
        if (event.metaKey || event.altKey || event.ctrlKey) return;
        document.documentElement.dataset.focusInput = 'keyboard';
    }, true);
}
