import Alpine from 'alpinejs';
import { createIcons, BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Maximize, Minimize, Check, ExternalLink, X, Plus, Minus, Star } from 'lucide';
import pdfWorkerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';

import { createPdfReader } from './pdf-reader';
import { enhanceYouTubeLessonPlayer } from './lesson-player';
import { courseDescription } from './course-description';
import { certificateGallery } from './certificate-gallery';
import { initializeMetaPixel } from './meta-pixel';

Alpine.data('pdfReader', (config) => createPdfReader(config, pdfWorkerUrl));
Alpine.data('courseDescription', courseDescription);
Alpine.data('certificateGallery', certificateGallery);

window.Alpine = Alpine;
Alpine.start();
createIcons({ icons: { BookOpen, FileText, CirclePlay, LockKeyhole, FolderOpen, Award, Layers, Headset, ArrowLeft, ArrowRight, ChevronRight, ChevronLeft, ChevronDown, Maximize, Minimize, Check, ExternalLink, X, Plus, Minus, Star } });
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

initializeMetaPixel();
