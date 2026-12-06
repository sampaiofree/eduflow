const plyrCdn = 'https://cdn.plyr.io/3.7.8';

function loadAsset(element) {
    return new Promise((resolve, reject) => {
        element.addEventListener('load', resolve, { once: true });
        element.addEventListener('error', reject, { once: true });
        document.head.append(element);
    });
}

export async function enhanceYouTubeLessonPlayer(shell) {
    const target = shell.firstElementChild;
    const iframe = target.querySelector('iframe');
    let fallbackIframe;
    let player;
    let usingFallback = false;

    const restoreNativePlayer = () => {
        if (usingFallback) {
            return;
        }

        usingFallback = true;
        window.clearTimeout(timeout);
        delete shell.dataset.playerReady;
        delete shell.dataset.playerEnded;

        if (fallbackIframe) {
            try {
                if (player?.ready) {
                    player.destroy();
                } else {
                    player?.embed?.destroy();
                }
            } catch {
                // Plyr may have failed before finishing setup.
            }

            shell.replaceChildren(fallbackIframe);
        }

        shell.dataset.playerFallback = '';
    };

    const timeout = window.setTimeout(restoreNativePlayer, 8000);
    const stylesheet = document.createElement('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = `${plyrCdn}/plyr.css`;
    const script = document.createElement('script');
    script.src = `${plyrCdn}/plyr.polyfilled.js`;

    try {
        await Promise.all([loadAsset(stylesheet), loadAsset(script)]);
        if (usingFallback || typeof window.Plyr !== 'function') {
            restoreNativePlayer();

            return;
        }

        fallbackIframe = iframe.cloneNode();
        player = new window.Plyr(target, {
            ratio: '16:9',
            title: iframe.title,
            fullscreen: { enabled: false },
            youtube: { noCookie: true, origin: window.location.origin, rel: 0 },
        });

        player.on('error', restoreNativePlayer);
        player.on('ended', () => {
            if (!usingFallback) {
                shell.dataset.playerEnded = '';
            }
        });
        player.on('play seeking', () => { delete shell.dataset.playerEnded; });
        player.on('ready', () => {
            if (usingFallback) {
                return;
            }

            const enhancedIframe = target.querySelector('.plyr--full-ui .plyr__video-wrapper iframe');
            if (!enhancedIframe || !target.querySelector('.plyr__controls')) {
                restoreNativePlayer();

                return;
            }

            enhancedIframe.tabIndex = -1;
            enhancedIframe.setAttribute('aria-hidden', 'true');
            shell.dataset.playerReady = '';
            window.clearTimeout(timeout);
        });
    } catch {
        restoreNativePlayer();
    }
}
