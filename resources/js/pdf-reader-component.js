import pdfWorkerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';
import { createPdfReader } from './pdf-reader.js';

export function pdfReader(config) {
    return createPdfReader(config, pdfWorkerUrl);
}
