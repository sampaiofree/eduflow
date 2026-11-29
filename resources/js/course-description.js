function fitDescriptionPreview(text, fits) {
    const segmenter = new Intl.Segmenter('pt-BR', { granularity: 'grapheme' });
    const offsets = Array.from(segmenter.segment(text), ({ index }) => index);
    let first = 0;
    let last = offsets.length - 1;

    while (first < last) {
        const middle = Math.ceil((first + last) / 2);
        if (fits(text.slice(0, offsets[middle]).trimEnd())) {
            first = middle;
        } else {
            last = middle - 1;
        }
    }

    return offsets.length ? text.slice(0, offsets[first]).trimEnd() : '';
}

export function courseDescription(inlineToggle = false) {
    return {
        expanded: false,
        hasOverflow: false,
        breakBeforeToggle: false,
        fullText: null,
        previewText: '',
        observer: null,

        init() {
            this.$nextTick(() => {
                const { description } = this.$refs;

                if (inlineToggle) {
                    this.previewText = description.textContent;
                    this.fullText = this.previewText;
                    document.fonts.ready.then(() => {
                        if (this.$el.isConnected) {
                            this.measure();
                        }
                    });
                }

                this.observer = new ResizeObserver(() => this.measure());
                this.observer.observe(inlineToggle ? this.$el : description);
                this.measure();
            });
        },

        destroy() {
            this.observer?.disconnect();
        },

        measure() {
            if (this.expanded) {
                return;
            }

            if (inlineToggle) {
                this.measureInlinePreview();
            } else {
                const { description } = this.$refs;
                this.hasOverflow = description.scrollHeight > description.clientHeight;
            }
        },

        measureInlinePreview() {
            const { measurement, measurementText, measurementSuffix } = this.$refs;
            const lineHeight = parseFloat(getComputedStyle(measurement).lineHeight);
            const maxPreviewHeight = lineHeight * 2 + 1;
            const height = () => measurement.getBoundingClientRect().height;

            measurementSuffix.hidden = true;
            measurementText.textContent = this.fullText;
            this.hasOverflow = height() > maxPreviewHeight;

            if (!this.hasOverflow) {
                this.previewText = this.fullText;
                this.breakBeforeToggle = false;
                return;
            }

            measurementSuffix.hidden = false;
            const preview = fitDescriptionPreview(this.fullText, (candidate) => {
                measurementText.textContent = candidate;
                return height() <= maxPreviewHeight;
            });

            const nextCharacter = this.fullText[preview.length];
            if (nextCharacter && /\S/u.test(nextCharacter)) {
                const completeWords = preview.replace(/\S+$/u, '').trimEnd();
                measurementText.textContent = completeWords;
                if (height() > lineHeight + 1) {
                    this.previewText = completeWords;
                    this.breakBeforeToggle = false;
                    return;
                }
            }

            measurementText.textContent = preview;
            this.previewText = preview;
            this.breakBeforeToggle = height() <= lineHeight + 1;
        },

        toggle() {
            this.expanded = !this.expanded;
            if (!this.expanded) {
                this.$nextTick(() => this.measure());
            }
        },
    };
}
