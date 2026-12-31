import { bindTrackingNotice, utmKeys } from './course-registration.js';
import { trackSchoolPageView } from './meta-pixel.js';

function removeAttribution() {
    const clean = url => {
        for (const key of utmKeys) url.searchParams.delete(key);
        return url.href;
    };
    for (const link of document.querySelectorAll('a[href*="utm_"]')) {
        const url = new URL(link.href);
        if (url.origin === location.origin) link.href = clean(url);
    }
    for (const input of document.querySelectorAll('input[type="hidden"]')) {
        if (utmKeys.includes(input.name)) input.remove();
    }
    const current = new URL(location.href);
    if (utmKeys.some(key => current.searchParams.has(key))) {
        history.replaceState(history.state, '', clean(current));
    }
}

async function trackingStatus(url) {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (!response.ok) throw new Error();
    return response.json();
}

export async function initializeSchoolTracking() {
    const template = document.querySelector('template[data-school-tracking]');
    if (!template || template.dataset.initialized) return;
    const config = template.dataset;
    config.initialized = 'true';

    // The preference cookie is scoped to /{school}/, while the catalog is at /{school}.
    const status = await trackingStatus(config.schoolTracking).catch(() => null);
    if (!status) return;
    if (status.declined) {
        removeAttribution();
        return;
    }
    const notice = template.content.firstElementChild;
    if (status.notice && notice) {
        bindTrackingNotice(notice, config, async preference => {
            if (preference === 'no') removeAttribution();
            if (preference === 'yes') {
                const updated = await trackingStatus(config.schoolTracking);
                if (updated.notice) throw new Error();
                if (updated.pixelId) trackSchoolPageView(updated.pixelId);
            }
            notice.remove();
        });
        template.replaceWith(notice);
    }
    if (status.pixelId) trackSchoolPageView(status.pixelId);
}
