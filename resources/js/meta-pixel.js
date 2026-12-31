function loadPixel() {
    if (typeof window.fbq === 'function') {
        return window.fbq;
    }

    const pixel = (...args) => {
        if (pixel.callMethod) {
            pixel.callMethod(...args);
        } else {
            pixel.queue.push(args);
        }
    };

    pixel.push = pixel;
    pixel.loaded = true;
    pixel.version = '2.0';
    pixel.queue = [];
    window.fbq = pixel;
    window._fbq ??= pixel;

    const script = document.createElement('script');
    script.async = true;
    script.src = 'https://connect.facebook.net/en_US/fbevents.js';
    document.head.append(script);

    return pixel;
}

function configurePixel(pixelId) {
    const pixel = loadPixel();
    pixel('set', 'autoConfig', false, pixelId);
    pixel('init', pixelId);
    return pixel;
}

export function trackSchoolPageView(pixelId) {
    const pixel = configurePixel(pixelId);
    pixel('trackSingle', pixelId, 'PageView');
}

export function initializeMetaPixel() {
    const configuration = document.querySelector('meta[name="meta-pixel-id"]');
    if (!configuration || configuration.dataset.initialized) {
        return;
    }

    configuration.dataset.initialized = 'true';
    const pixelId = configuration.content;
    const pixel = configurePixel(pixelId);
    const trackPage = () => {
        pixel('trackSingle', pixelId, 'PageView');
        const courseId = configuration.dataset.courseId;
        if (courseId) {
            pixel('trackSingle', pixelId, 'ViewContent', { content_ids: [courseId] });
        }
    };
    trackPage();
    document.addEventListener('course:section-changed', trackPage);

    const trackCheckout = event => {
        if (!event.isTrusted || event.defaultPrevented || (event.type === 'auxclick' && event.button !== 1)) {
            return;
        }

        const link = event.target?.closest?.('a[data-meta-pixel-plan-id]');
        if (link) {
            pixel('trackSingle', pixelId, 'InitiateCheckout', { content_ids: [link.dataset.metaPixelPlanId] });
        }
    };

    document.addEventListener('course:checkout-confirmed', event => pixel('trackSingle', pixelId, 'InitiateCheckout', { content_ids: [String(event.detail.planId)] }));
    document.addEventListener('click', trackCheckout);
    document.addEventListener('auxclick', trackCheckout);
}
