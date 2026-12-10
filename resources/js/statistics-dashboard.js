import Chart from 'chart.js/auto';

const number = new Intl.NumberFormat('id-ID');
const percent = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });

function showDistribution(panel, mode) {
    const chartPanel = panel.querySelector('[data-statistics-chart]');
    chartPanel.hidden = mode !== 'chart';
    panel.querySelector('[data-statistics-table]').hidden = mode !== 'table';

    for (const button of panel.querySelectorAll('[data-statistics-view]')) {
        button.setAttribute('aria-pressed', String(button.dataset.statisticsView === mode));
    }

    if (mode === 'chart') Chart.getChart(chartPanel.querySelector('canvas'))?.resize();
}

function mountDistribution(panel, view) {
    const chartPanel = panel.querySelector('[data-statistics-chart]');
    if (!chartPanel) return;

    const canvas = chartPanel.querySelector('canvas');
    chartPanel.hidden = false;

    try {
        const { rows, statuses, unit } = JSON.parse(chartPanel.querySelector('[data-statistics-chart-data]').textContent);
        const fontFamily = getComputedStyle(canvas).fontFamily;
        const totalLabels = rows.map(row => number.format(row.total));
        const totalFont = `700 12px ${fontFamily}`;
        const context = canvas.getContext('2d');
        context.save();
        context.font = totalFont;
        const totalWidth = Math.ceil(Math.max(...totalLabels.map(label => context.measureText(label).width)));
        context.restore();

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.label),
                datasets: Object.entries(statuses).map(([status, config]) => ({
                    label: config.label,
                    data: rows.map(row => row.counts[status] ?? 0),
                    backgroundColor: config.color,
                    maxBarThickness: 17,
                    borderRadius: 5,
                })),
            },
            options: {
                indexAxis: 'y',
                maintainAspectRatio: false,
                animation: false,
                layout: { padding: { right: totalWidth + 12 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        filter: item => item.parsed.x > 0,
                        callbacks: {
                            label: ({ dataset, parsed, dataIndex }) => {
                                const share = parsed.x / rows[dataIndex].total * 100;
                                return `${dataset.label} · ${number.format(parsed.x)} ${unit} (${percent.format(share)}%)`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        stacked: true,
                        beginAtZero: true,
                        grid: { color: '#e5edf5' },
                        ticks: { precision: 0, maxTicksLimit: 7, color: '#56687c', font: { family: fontFamily, size: 11 } },
                    },
                    y: {
                        stacked: true,
                        grid: { display: false },
                        border: { display: false },
                        ticks: { autoSkip: false, color: '#0f2a45', font: { family: fontFamily, size: 12, weight: 650 } },
                    },
                },
            },
            plugins: [{
                id: 'statisticsModuleTotals',
                afterDatasetsDraw({ ctx, scales: { x, y } }) {
                    ctx.save();
                    ctx.font = totalFont;
                    ctx.fillStyle = '#0f2a45';
                    ctx.textBaseline = 'middle';
                    ctx.textAlign = 'left';
                    rows.forEach(({ total }, index) => {
                        ctx.fillText(totalLabels[index], x.getPixelForValue(total) + 7, y.getPixelForValue(index));
                    });
                    ctx.restore();
                },
            }],
        });

        panel.querySelector('[data-statistics-toggle]').hidden = false;
        showDistribution(panel, view);
    } catch {
        Chart.getChart(canvas)?.destroy();
        showDistribution(panel, 'table');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    let dashboard = document.querySelector('[data-statistics-dashboard]');
    if (!dashboard?.querySelector('[data-statistics-results]')) return;

    let pendingRequest;
    const mount = (views = new Map()) => {
        for (const panel of dashboard.querySelectorAll('[data-statistics-distribution]')) {
            const id = panel.querySelector('[data-statistics-chart]')?.id;
            mountDistribution(panel, views.get(id) ?? 'chart');
        }
    };

    const setLoading = (loading, message = '') => {
        const results = dashboard.querySelector('[data-statistics-results]');
        if (!results) return;

        results.setAttribute('aria-busy', String(loading));
        dashboard.querySelector('[data-statistics-loading]').hidden = !loading;
        dashboard.querySelector('[data-statistics-live]').textContent = message;
    };

    async function loadDashboard(url, action) {
        pendingRequest?.abort();
        const request = new AbortController();
        pendingRequest = request;
        dashboard.querySelector('[data-statistics-error]').hidden = true;
        setLoading(true, 'Memuat statistik pengawasan.');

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

            const views = new Map();
            for (const panel of dashboard.querySelectorAll('[data-statistics-distribution]')) {
                const chartPanel = panel.querySelector('[data-statistics-chart]');
                if (!chartPanel) continue;

                views.set(chartPanel.id, chartPanel.hidden ? 'table' : 'chart');
                Chart.getChart(chartPanel.querySelector('canvas'))?.destroy();
            }
            const nextFilters = nextDashboard.querySelector('[data-statistics-filter-panel]');
            if (nextFilters) {
                nextFilters.open = dashboard.querySelector('[data-statistics-filter-panel]')?.open ?? true;
            }
            if (action !== 'history' && url.href !== window.location.href) {
                window.history.pushState(null, '', url);
            }

            dashboard.replaceWith(nextDashboard);
            dashboard = nextDashboard;
            mount(views);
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

    if (matchMedia('(max-width: 600px)').matches && !dashboard.querySelector('.statistics-dashboard__active-filters')) {
        dashboard.querySelector('[data-statistics-filter-panel]').open = false;
    }
    mount();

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
            showDistribution(view.closest('[data-statistics-distribution]'), view.dataset.statisticsView);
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
