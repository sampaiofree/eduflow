import { initializeCourseNavigation } from './course-navigation';
import Alpine from 'alpinejs';
import { createIcons, BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Target, CircleCheck, Maximize, Check, ExternalLink, X, Star } from 'lucide';
import { registerMaterialReader } from './material-reader-bootstrap';
import { courseDescription } from './course-description';
import { certificateGallery } from './certificate-gallery';
import { courseImage } from './course-image';
import { initializeCourseRegistration, initializeCourseTracking } from './course-registration';
import { initializeMetaPixel } from './meta-pixel';
import { initializeFocusVisibility } from './focus-visibility';

initializeFocusVisibility();

Alpine.data('courseDescription', courseDescription);
Alpine.data('certificateGallery', certificateGallery);
Alpine.data('courseImage', courseImage);

window.Alpine = Alpine;
registerMaterialReader(Alpine, document.querySelector('[data-material-reader]')?.dataset.materialReader)
    .then(() => Alpine.start());
const icons = { BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Target, CircleCheck, Maximize, Check, ExternalLink, X, Star };
createIcons({ icons });
document.addEventListener('course:bar-updated', () => createIcons({ icons }));
const youtubeLessonPlayer = document.querySelector('[data-youtube-lesson-player]');
if (youtubeLessonPlayer) {
    import('./lesson-player').then(({ enhanceYouTubeLessonPlayer }) => enhanceYouTubeLessonPlayer(youtubeLessonPlayer))
        .catch(() => {});
}

const footer = window.document.querySelector('.site-footer');
if (footer) {
    const syncFooter = () => window.document.documentElement.style.setProperty('--footer-height', `${footer.getBoundingClientRect().height + 20}px`);
    new ResizeObserver(syncFooter).observe(footer); syncFooter();
}
const matchingPlan = window.document.querySelector('[data-matching-plan]');
if (matchingPlan) requestAnimationFrame(() => matchingPlan.scrollIntoView({ block: 'start' }));

const tracking = initializeCourseTracking();
initializeCourseRegistration(tracking);
initializeMetaPixel();
initializeCourseNavigation();

const presentationNav = document.querySelector('[data-presentation-nav]');
if (presentationNav) {
    const links = [...presentationNav.querySelectorAll('a')];
    const updatePresentationNav = () => {
        const section = location.hash || '#sobre';
        for (const link of links) {
            if (link.hash === section) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        }
    };
    updatePresentationNav();
    window.addEventListener('hashchange', updatePresentationNav);
}
