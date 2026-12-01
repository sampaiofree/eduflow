import { initializeCourseNavigation } from './course-navigation';
import Alpine from 'alpinejs';
import { createIcons, BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Maximize, Check, ExternalLink, X, Star } from 'lucide';
import pdfWorkerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';
import { createPdfReader } from './pdf-reader';
import { createImageReader } from './image-reader';
import { enhanceYouTubeLessonPlayer } from './lesson-player';
import { courseDescription } from './course-description';
import { certificateGallery } from './certificate-gallery';
import { courseImage } from './course-image';
import { initializeCourseRegistration, initializeCourseTracking } from './course-registration';
import { initializeMetaPixel } from './meta-pixel';
import { initializeFocusVisibility } from './focus-visibility';

initializeFocusVisibility();

Alpine.data('pdfReader', (config) => createPdfReader(config, pdfWorkerUrl));
Alpine.data('imageReader', createImageReader);
Alpine.data('courseDescription', courseDescription);
Alpine.data('certificateGallery', certificateGallery);
Alpine.data('courseImage', courseImage);

window.Alpine = Alpine;
Alpine.start();
const icons = { BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Maximize, Check, ExternalLink, X, Star };
createIcons({ icons });
document.addEventListener('course:bar-updated', () => createIcons({ icons }));
const youtubeLessonPlayer = document.querySelector('[data-youtube-lesson-player]');
if (youtubeLessonPlayer) {
    enhanceYouTubeLessonPlayer(youtubeLessonPlayer);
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
