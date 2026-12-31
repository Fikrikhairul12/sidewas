export function snpSuratList(userId) {
    const stateKey = `sidewas:snp-surat:${userId}:${window.location.pathname}`;
    const cardSelector = 'details[data-snp-surat]';
    let page;
    let prefetchTimer;
    let prefetching = false;

    const cards = () => [...page.querySelectorAll(cardSelector)];

    function takeView() {
        try {
            const saved = sessionStorage.getItem(stateKey);
            sessionStorage.removeItem(stateKey);
            return JSON.parse(saved);
        } catch {
            return null;
        }
    }

    function saveView(view) {
        try {
            sessionStorage.setItem(stateKey, JSON.stringify(view));
            return true;
        } catch {
            return false;
        }
    }

    return {
        cardCount: 0,
        openCount: 0,
        loading: false,
        restoredSuccess: '',
        suratDetails: {},

        init() {
            page = this.$el.closest('.snp-workflow--letters');
            this.$nextTick(() => {
                this.syncCards();
                this.loadSuratDetails(cards().filter(card => card.open));
            });
            const view = takeView();
            if (!view) return;

            const success = page.querySelector('[data-snp-workflow-success]')?.textContent.trim();
            const errors = page.querySelector('[data-snp-workflow-errors]');
            const sameQuery = view.query === window.location.search;

            // Restore the filtered view after the server's post-save redirect.
            if (success && !sameQuery && saveView({ ...view, success })) {
                const url = new URL(window.location.href);
                url.search = view.query;
                this.loading = true;
                window.location.replace(url.href);
                return;
            }

            if (!sameQuery || !(success || errors || view.success)) return;

            this.restoredSuccess = success ? '' : view.success ?? '';
            this.$nextTick(() => this.restoreCards(view.cards));
        },

        syncCards() {
            const letters = cards();
            this.cardCount = letters.length;
            this.openCount = letters.filter(card => card.open).length;
        },

        setAll(open) {
            const letters = cards();
            if (open) this.loadSuratDetails(letters);
            for (const card of letters) card.open = open;
            this.syncCards();
        },

        onCardToggle(event) {
            if (!event.target.matches(cardSelector)) return;
            this.syncCards();
            if (event.target.open) this.loadSuratDetails([event.target]);
        },

        prefetchSuratDetails(card) {
            this.cancelSuratDetailsPrefetch();
            if (prefetching || this.suratDetails[card.dataset.snpSuratDetail]) return;

            prefetchTimer = setTimeout(() => {
                prefetching = true;
                this.loadSuratDetails([card]).finally(() => { prefetching = false; });
            }, 150);
        },

        cancelSuratDetailsPrefetch() {
            clearTimeout(prefetchTimer);
        },

        async loadSuratDetails(letters) {
            const ids = letters.map(card => card.dataset.snpSuratDetail)
                .filter(id => id && !['loading', 'ready'].includes(this.suratDetails[id]?.state));
            if (!ids.length) return;

            const url = new URL(window.location.href);
            for (const id of ids) {
                this.suratDetails[id] = { state: 'loading' };
                url.searchParams.append('rincian_surat[]', id);
            }

            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Surat details request failed');
                const { surat } = await response.json();
                for (const id of ids) {
                    const html = surat?.[id];
                    this.suratDetails[id] = typeof html === 'string' ? { state: 'ready', html } : { state: 'error' };
                }
            } catch {
                for (const id of ids) this.suratDetails[id] = { state: 'error' };
            }
        },

        rememberView() {
            saveView({
                query: window.location.search,
                cards: cards().map(card => ({
                    id: card.dataset.snpSurat,
                    open: card.open,
                    keyword: card.querySelector('[data-snp-butir-filter]')?.value ?? '',
                })),
            });
        },

        restoreCards(savedCards) {
            const byId = new Map(savedCards.map(card => [card.id, card]));
            for (const card of cards()) {
                const previous = byId.get(card.dataset.snpSurat);
                if (!previous) continue;

                card.open = previous.open;
                const search = card.querySelector('[data-snp-butir-filter]');
                if (search) {
                    search.value = previous.keyword;
                    search.dispatchEvent(new Event('input', { bubbles: true }));
                }
            }
            this.syncCards();
            this.loadSuratDetails(cards().filter(card => card.open));
        },

        startLinkNavigation(event) {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            if (event.target.closest('[data-snp-surat-reset], [data-snp-surat-filter-remove], .snp-surat-pagination a')) this.loading = true;
        },
    };
}
