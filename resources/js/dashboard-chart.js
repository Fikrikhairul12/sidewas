import Chart from 'chart.js/auto';

const readDashboardData = (id) => {
    const payload = document.getElementById(id);

    if (!payload) {
        return null;
    }

    try {
        return JSON.parse(payload.textContent || '{}');
    } catch (error) {
        console.warn('Dashboard chart data tidak valid.', error);

        return null;
    }
};

const makeBarChart = (canvas, dataset) => {
    if (!canvas || !dataset) {
        return;
    }

    const chartDatasets = dataset.datasets || [
        {
            data: dataset.data,
            backgroundColor: dataset.colors,
            borderRadius: 8,
            maxBarThickness: 48,
        },
    ];

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: dataset.labels,
            datasets: chartDatasets.map((chartDataset) => ({
                ...chartDataset,
                borderRadius: 8,
                maxBarThickness: 48,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: Boolean(dataset.datasets),
                    labels: {
                        boxWidth: 10,
                        boxHeight: 10,
                        color: '#475569',
                        font: {
                            weight: 600,
                        },
                    },
                },
                tooltip: {
                    callbacks: {
                        label: (context) => {
                            const label = context.dataset.label ? `${context.dataset.label}: ` : '';

                            return `${label}${context.parsed.y} surat`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    stacked: Boolean(dataset.datasets),
                    grid: {
                        display: false,
                    },
                    ticks: {
                        color: '#475569',
                        font: {
                            weight: 600,
                        },
                    },
                },
                y: {
                    stacked: Boolean(dataset.datasets),
                    beginAtZero: true,
                    ticks: {
                        precision: 0,
                        color: '#64748b',
                    },
                    grid: {
                        color: '#e2e8f0',
                    },
                },
            },
        },
    });
};

const makeSnpRecapChart = (canvas, { rows, states }, isYear) => {
    const style = getComputedStyle(canvas);
    const statusDatasets = Object.entries(states).map(([key, label]) => ({
        label,
        data: rows.map(({ counts }) => counts[key]),
        backgroundColor: style.getPropertyValue(`--snp-${key}`).trim(),
        maxBarThickness: 48,
        borderRadius: 5,
        ...(isYear ? { stack: 'status', order: 1 } : {}),
    }));
    const trend = style.getPropertyValue('--snp-trend').trim();
    const total = {
        label: 'Jumlah butir SNP',
        data: rows.map(({ counts }) => counts.jumlah),
        maxBarThickness: 48,
        borderRadius: 5,
        backgroundColor: style.getPropertyValue('--snp-volume').trim(),
    };
    const series = isYear ? [...statusDatasets, {
        ...total,
        type: 'line',
        stack: 'jumlah',
        borderColor: trend,
        borderWidth: 2,
        backgroundColor: 'rgba(31, 108, 176, 0.10)',
        pointBackgroundColor: '#fff',
        pointBorderWidth: 2,
        pointRadius: 4,
        fill: 'origin',
        cubicInterpolationMode: 'monotone',
    }] : [total, ...statusDatasets];

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: rows.map(({ label }) => label),
            datasets: series,
        },
        options: {
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 640, easing: 'easeOutQuart' },
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ({ dataset, parsed }) => `${dataset.label}: ${parsed.y} butir` } },
            },
            scales: {
                x: { stacked: isYear, grid: { display: false } },
                y: { stacked: isYear, beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e6eef6' } },
            },
        },
    });
};

const startSnpRecapChart = (type) => {
    const canvas = document.getElementById(`snp-${type}-chart`);
    const data = readDashboardData(`snp-${type}-chart-data`);
    if (!canvas || !data) return;

    const render = () => makeSnpRecapChart(canvas, data, type === 'year');
    if (!('IntersectionObserver' in window)) {
        render();
        return;
    }

    const observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        observer.disconnect();
        render();
    }, { threshold: .15 });
    observer.observe(canvas);
};

document.addEventListener('DOMContentLoaded', () => {
    const dashboardData = readDashboardData('dashboard-chart-data');

    if (dashboardData) {
        makeBarChart(document.getElementById('suratPerJenisChart'), dashboardData.suratPerJenis);
    }

    startSnpRecapChart('committee');
    startSnpRecapChart('year');
});
