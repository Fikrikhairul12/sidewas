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
            animation: false,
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

const renderSnpRecapChart = (type) => {
    const canvas = document.getElementById(`snp-${type}-chart`);
    const data = readDashboardData(`snp-${type}-chart-data`);
    if (!canvas || !data) return;

    makeSnpRecapChart(canvas, data, type === 'year');
};

document.addEventListener('DOMContentLoaded', () => {
    renderSnpRecapChart('committee');
    renderSnpRecapChart('year');
});
