import { mountStatisticsCharts } from './statistics-chart';
import { createDashboardMotion, reducedMotion } from './statistics-motion';

document.addEventListener('DOMContentLoaded', () => {
    let dashboard = document.querySelector('[data-statistics-dashboard]');
    if (!dashboard) return;

    const navigation = window.performance.getEntriesByType('navigation')[0];
    if (navigation?.type === 'reload' && !window.location.hash) {
        const { scrollRestoration } = window.history;
        window.history.scrollRestoration = 'manual';
        window.scrollTo({ top: 0, behavior: 'instant' });

        window.addEventListener('pageshow', () => {
            // Restore the browser's scroll policy after this reload completes.
            requestAnimationFrame(() => {
                window.history.scrollRestoration = scrollRestoration;
            });
        }, { once: true });
    }

    let pendingRequest;
    let charts;
    let motion;

    function mount(previousMotion, previousCharts, scrollPosition) {
        charts = mountStatisticsCharts(dashboard, previousCharts);
        if (scrollPosition) window.scrollTo(scrollPosition);

        motion = createDashboardMotion(dashboard, previousMotion, (panel, delay) => charts.reveal(panel, delay));
    }

    const setLoading = (loading, message = '', action) => {
        const results = dashboard.querySelector('[data-statistics-results]');
        if (!results) return;

        dashboard.querySelectorAll('[data-statistics-action][aria-busy]').forEach(control => control.removeAttribute('aria-busy'));
        if (loading && action) {
            dashboard.querySelector(`[data-statistics-action="${action}"]:not(:disabled)`)?.setAttribute('aria-busy', 'true');
        }
        results.setAttribute('aria-busy', String(loading));
        dashboard.querySelector('[data-statistics-loading]').hidden = !loading;
        dashboard.querySelector('[data-statistics-live]').textContent = message;
    };

    async function loadDashboard(url, action) {
        pendingRequest?.abort();
        const request = new AbortController();
        pendingRequest = request;
        dashboard.querySelector('[data-statistics-error]').hidden = true;
        setLoading(true, 'Memuat statistik pengawasan.', action);

        try {
            const response = await fetch(url, { signal: request.signal, headers: { Accept: 'text/html' }, cache: 'no-store' });
            if (!response.ok) throw new Error('Statistik gagal dimuat.');
            if (response.redirected && new URL(response.url).pathname !== url.pathname) {
                window.location.assign(response.url);
                return;
            }

            const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextDashboard = responseDocument.querySelector('[data-statistics-dashboard]');
            if (request !== pendingRequest) return;
            if (!nextDashboard) throw new Error('Halaman Statistik tidak tersedia.');

            const previousMotion = motion.snapshot();
            const previousCharts = charts.snapshot();
            const scrollPosition = { left: window.scrollX, top: window.scrollY, behavior: 'auto' };
            const nextFilters = nextDashboard.querySelector('[data-statistics-filter-panel]');
            if (nextFilters) {
                nextFilters.open = dashboard.querySelector('[data-statistics-filter-panel]')?.open ?? true;
            }
            if (action !== 'history' && url.href !== window.location.href) {
                window.history.pushState(null, '', url);
            }

            motion.stop();
            charts.destroy();
            dashboard.replaceWith(nextDashboard);
            dashboard = nextDashboard;
            mount(previousMotion, previousCharts, scrollPosition);
            dashboard.querySelector(`[data-statistics-action="${action}"]`)?.focus({ preventScroll: true });
            setLoading(false, 'Statistik pengawasan diperbarui.');
        } catch {
            if (request === pendingRequest && !request.signal.aborted) {
                setLoading(false);
                dashboard.querySelector('[data-statistics-error]').hidden = false;
            }
        } finally {
            if (request === pendingRequest) pendingRequest = null;
        }
    }

    const filters = dashboard.querySelector('[data-statistics-filter-panel]');
    if (filters && matchMedia('(max-width: 600px)').matches && !dashboard.querySelector('.statistics-dashboard__active-filters')) {
        filters.open = false;
    }
    mount();

    reducedMotion.addEventListener('change', () => {
        if (!reducedMotion.matches) return;
        motion.stop();
        charts.finish();
    });

    if (!dashboard.querySelector('[data-statistics-results]')) return;

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!form.matches('[data-statistics-filters]') || !dashboard.contains(form)) return;

        event.preventDefault();
        const url = new URL(form.action);
        for (const [field, value] of new FormData(form)) {
            if (value && (field !== 'interval_bulan' || value !== 'all')) {
                url.searchParams.set(field, value);
            }
        }
        loadDashboard(url, 'apply');
    });

    document.addEventListener('click', event => {
        const view = event.target.closest('[data-statistics-view]');
        if (view && dashboard.contains(view)) {
            charts.show(view.closest('[data-statistics-distribution]'), view.dataset.statisticsView);
            return;
        }

        const link = event.target.closest('a[data-statistics-action]');
        if (!link || !dashboard.contains(link) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        loadDashboard(new URL(link.href), link.dataset.statisticsAction);
    });

    window.addEventListener('popstate', () => {
        if (dashboard.querySelector('[data-statistics-results]')) loadDashboard(new URL(window.location.href), 'history');
    });
});
