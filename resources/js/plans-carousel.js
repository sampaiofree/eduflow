function cardOffsets(cards) {
    const origin = cards[0]?.getBoundingClientRect().left ?? 0;
    return cards.map(card => card.getBoundingClientRect().left - origin);
}

export function plansCarousel() {
    return {
        overflow: false,
        atStart: true,
        atEnd: true,
        position: 0,
        count: 0,
        observer: null,

        init() {
            this.$nextTick(() => {
                this.observer = new ResizeObserver(() => this.sync());
                this.observer.observe(this.$refs.track);
                for (const card of this.$refs.track.children) this.observer.observe(card);
                this.showInitialPlan(window.location.hash);
                this.sync();
            });
        },

        destroy() {
            this.observer?.disconnect();
        },

        showInitialPlan(hash) {
            const track = this.$refs.track;
            const cards = [...track.children];
            const id = hash ? hash.slice(1) : track.dataset.initialPlan;
            const index = cards.findIndex(card => card.id === id);
            if (index < 0 || track.scrollWidth <= track.clientWidth) return;
            track.scrollTo({ left: cardOffsets(cards)[index], behavior: 'instant' });
        },

        sync() {
            const track = this.$refs.track;
            const cards = [...track.children];
            const maximum = Math.max(0, track.scrollWidth - track.clientWidth);
            this.count = cards.length;
            this.overflow = maximum > 2;
            this.atStart = track.scrollLeft <= 2;
            this.atEnd = track.scrollLeft >= maximum - 2;
            const distances = cardOffsets(cards).map(offset => Math.abs(offset - track.scrollLeft));
            this.position = this.atEnd && this.overflow ? cards.length - 1 : Math.max(0, distances.indexOf(Math.min(...distances)));
        },

        step(direction) {
            const track = this.$refs.track;
            const cards = [...track.children];
            const maximum = Math.max(0, track.scrollWidth - track.clientWidth);
            const targets = cardOffsets(cards).map(offset => Math.min(maximum, offset));
            const target = direction > 0 ? targets.find(value => value > track.scrollLeft + 2) : [...targets].reverse().find(value => value < track.scrollLeft - 2);
            if (target === undefined) return;
            track.scrollTo({ left: target, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        },
    };
}
