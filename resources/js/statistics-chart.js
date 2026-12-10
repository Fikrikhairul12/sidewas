import Chart from 'chart.js/auto';
import { mergeStatusOrder, reducedMotion } from './statistics-motion';

const number = new Intl.NumberFormat('id-ID');
const percent = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });
const barDuration = 900;
const barStagger = 75;

function mountDistribution(panel, previous) {
    const chartPanel = panel.querySelector('[data-statistics-chart]');
    if (!chartPanel) return null;

    const table = panel.querySelector('[data-statistics-table]');
    const toggle = panel.querySelector('[data-statistics-toggle]');
    const canvas = chartPanel.querySelector('canvas');
    const data = JSON.parse(chartPanel.querySelector('[data-statistics-chart-data]').textContent);
    const { rows, statuses, unit } = data;
    const signature = JSON.stringify(data);
    const totals = rows.map(row => number.format(row.total));
    let view = previous?.view ?? 'chart';
    let chart;
    let played = false;
    let startedAt;
    let startDelay = 0;
    let viewAnimation;

    function datasets(order = Object.keys(statuses)) {
        return order.map(status => {
            const config = statuses[status] ?? previous.viewportStatuses[status];
            return {
                status,
                label: config.label,
                data: rows.map(row => statuses[status] ? (row.counts[status] ?? 0) : 0),
                backgroundColor: config.color,
                maxBarThickness: 17,
                borderRadius: 5,
            };
        });
    }

    function createChart() {
        const font = getComputedStyle(canvas).fontFamily;
        const totalFont = `700 12px ${font}`;
        const context = canvas.getContext('2d');
        context.save();
        context.font = totalFont;
        const totalWidth = Math.ceil(Math.max(...totals.map(label => context.measureText(label).width)));
        context.restore();

        return new Chart(canvas, {
            type: 'bar',
            data: { labels: rows.map(row => row.label), datasets: datasets() },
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
                        ticks: { precision: 0, maxTicksLimit: 7, color: '#56687c', font: { family: font, size: 11 } },
                    },
                    y: {
                        stacked: true,
                        grid: { display: false },
                        border: { display: false },
                        ticks: { autoSkip: false, color: '#0f2a45', font: { family: font, size: 12, weight: 650 } },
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
                        if (startedAt !== undefined) {
                            const elapsed = performance.now() - startedAt - startDelay - index * barStagger;
                            ctx.globalAlpha = Math.min(1, Math.max(0, (elapsed - 680) / 220));
                        }
                        ctx.fillText(totals[index], x.getPixelForValue(total) + 7, y.getPixelForValue(index));
                    });
                    ctx.restore();
                },
            }],
        });
    }

    function settle() {
        if (startedAt === undefined) return;
        startedAt = undefined;
        chart.options.animation = false;
        chart.stop();
        chart.data.datasets = datasets();
        chart.update('none');
    }

    function reveal(delay = 0) {
        if (played || !chart || view !== 'chart' || reducedMotion.matches) return;
        played = true;
        if (previous?.signature === signature) return;

        const order = mergeStatusOrder(previous?.viewportStatuses ?? {}, statuses);
        if (order.length !== Object.keys(statuses).length) {
            chart.data.datasets = datasets(order);
            chart.update('none');
        }
        const scale = chart.scales.x;
        rows.forEach((row, index) => {
            const before = previous?.widths.get(row.label);
            let base = scale.getBasePixel();
            order.forEach((status, dataset) => {
                const bar = chart.getDatasetMeta(dataset).data[index];
                const width = (before?.get(status) ?? 0) * scale.width;
                bar.base = base;
                bar.x = base + width;
                bar.width = width;
                base = bar.x;
            });
        });

        startedAt = performance.now();
        startDelay = delay;
        chart.options.animation = {
            duration: barDuration,
            easing: 'easeOutQuart',
            delay: context => context.type === 'data' ? delay + context.dataIndex * barStagger : 0,
            onComplete: settle,
        };
        chart.update();
    }

    function show(mode, interact = false) {
        const changed = view !== mode;
        view = mode;
        chartPanel.hidden = view !== 'chart';
        table.hidden = view !== 'table';

        if (view === 'chart') {
            try {
                if (!chart) chart = createChart();
                chart.resize();
            } catch {
                Chart.getChart(canvas)?.destroy();
                chart = undefined;
                toggle.hidden = true;
                chartPanel.hidden = true;
                table.hidden = false;
                view = 'table';
                return;
            }
        } else if (chart) {
            settle();
        }

        toggle.hidden = false;
        for (const button of panel.querySelectorAll('[data-statistics-view]')) {
            button.setAttribute('aria-pressed', String(button.dataset.statisticsView === view));
        }

        if (interact && changed && !reducedMotion.matches) {
            const visible = view === 'chart' ? chartPanel : table;
            viewAnimation?.cancel();
            viewAnimation = visible.animate?.([{ opacity: .72 }, { opacity: 1 }], { duration: 180, easing: 'ease-out' });
            reveal();
        }
    }

    show(view);

    return {
        reveal,
        show,
        snapshot() {
            const widths = new Map();
            const viewportStatuses = {};
            if (chart && view === 'chart' && chart.scales.x.width > 0) {
                chart.data.datasets.forEach(({ status, label, backgroundColor }, dataset) => {
                    viewportStatuses[status] = { label, color: backgroundColor };
                    chart.getDatasetMeta(dataset).data.forEach((bar, index) => {
                        const row = rows[index].label;
                        const width = Math.max(0, bar.x - bar.base) / chart.scales.x.width;
                        if (!widths.has(row)) widths.set(row, new Map());
                        widths.get(row).set(status, width);
                    });
                });
            }
            return { view, signature, widths, viewportStatuses };
        },
        finish() {
            played = true;
            viewAnimation?.cancel();
            settle();
        },
        destroy() {
            viewAnimation?.cancel();
            if (!chart) return;
            chart.options.animation = false;
            chart.destroy();
        },
    };
}

export function mountStatisticsCharts(dashboard, previous = new Map()) {
    const charts = new Map();
    for (const panel of dashboard.querySelectorAll('[data-statistics-distribution]')) {
        try {
            const id = panel.querySelector('[data-statistics-chart]')?.id;
            const chart = mountDistribution(panel, previous.get(id));
            if (chart) charts.set(panel, { id, chart });
        } catch {
            panel.querySelector('[data-statistics-chart]')?.setAttribute('hidden', '');
            panel.querySelector('[data-statistics-table]')?.removeAttribute('hidden');
        }
    }
    return {
        reveal(panel, delay) { charts.get(panel)?.chart.reveal(delay); },
        show(panel, view) { charts.get(panel)?.chart.show(view, true); },
        snapshot() {
            return new Map([...charts.values()].map(({ id, chart }) => [id, chart.snapshot()]));
        },
        finish() { for (const { chart } of charts.values()) chart.finish(); },
        destroy() { for (const { chart } of charts.values()) chart.destroy(); },
    };
}
