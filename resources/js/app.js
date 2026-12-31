import { plansCarousel } from './plans-carousel';
import { initializePixCheckout } from './pix-checkout';
import { initializePlanUpsell } from './plan-upsell';
import { initializeCourseNavigation } from './course-navigation';
import Alpine from 'alpinejs';
import { createIcons, BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Target, CircleCheck, CircleX, Maximize, Check, ExternalLink, X, Star, ShieldCheck, Mail, Tag, UserRound, LogOut, Eye, EyeOff, KeyRound, GraduationCap, QrCode, Copy, MessageCircle } from 'lucide';
import { registerMaterialReader } from './material-reader-bootstrap';
import { courseDescription } from './course-description';
import { certificateGallery } from './certificate-gallery';
import { certificateShowcase } from './certificate-showcase';
import { courseImage } from './course-image';
import { initializeCourseRegistration, initializeCourseTracking } from './course-registration';
import { initializeMetaPixel } from './meta-pixel';
import { initializeSchoolTracking } from './school-tracking';
import { initializeFocusVisibility } from './focus-visibility';

initializeFocusVisibility();

Alpine.data('plansCarousel', plansCarousel);
Alpine.data('courseDescription', courseDescription);
Alpine.data('certificateGallery', certificateGallery);
Alpine.data('certificateShowcase', certificateShowcase);
Alpine.data('courseImage', courseImage);

window.Alpine = Alpine;
registerMaterialReader(Alpine, document.querySelector('[data-material-reader]')?.dataset.materialReader)
    .then(() => Alpine.start());
const icons = { BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Target, CircleCheck, CircleX, Maximize, Check, ExternalLink, X, Star, ShieldCheck, Mail, Tag, UserRound, LogOut, Eye, EyeOff, KeyRound, GraduationCap, QrCode, Copy, MessageCircle };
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
    const primaryAction = document.querySelector('[data-intro-actions] .button-primary');
    if (primaryAction && footer.querySelector('.commercial-bar') && 'IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => {
            footer.style.visibility = entry.intersectionRatio >= 0.8 && !footer.contains(document.activeElement) ? 'hidden' : '';
        }, { threshold: 0.8 }).observe(primaryAction);
    }
}
const matchingPlan = window.document.querySelector('[data-matching-plan]');
const requestedPlan = /^#plano-\d+$/.test(location.hash) ? document.getElementById(location.hash.slice(1)) : null;
if (requestedPlan || matchingPlan) requestAnimationFrame(() => (requestedPlan || matchingPlan).scrollIntoView({ block: 'start', inline: 'start' }));

const tracking = initializeCourseTracking();
initializePlanUpsell(tracking);
initializePixCheckout(tracking);
initializeCourseRegistration(tracking);
initializeMetaPixel();
initializeSchoolTracking();
initializeCourseNavigation();

