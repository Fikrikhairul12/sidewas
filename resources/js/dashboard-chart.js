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
    const color = name => style.getPropertyValue(`--snp-${name}`).trim();
    const barStyle = { maxBarThickness: 48, borderRadius: 7 };
    const statusDatasets = Object.entries(states).map(([key, label]) => ({
        ...barStyle,
        label,
        data: rows.map(({ counts }) => counts[key]),
        backgroundColor: color(key),
        ...(isYear ? { stack: 'status', order: 1 } : {}),
    }));
    const trend = color('trend');
    const total = {
        ...barStyle,
        label: 'Jumlah butir SNP',
        data: rows.map(({ counts }) => counts.jumlah),
        backgroundColor: color('volume'),
    };
    const series = isYear ? [...statusDatasets, {
        ...total,
        type: 'line',
        stack: 'jumlah',
        borderColor: trend,
        borderWidth: 2.5,
        backgroundColor: color('chart-area'),
        pointBackgroundColor: '#fff',
        pointBorderColor: trend,
        pointBorderWidth: 2,
        pointRadius: 3.5,
        pointHoverRadius: 5,
        fill: 'origin',
        cubicInterpolationMode: 'monotone',
    }] : [total, ...statusDatasets];
    const axisFont = { family: style.fontFamily, size: 11 };
    const axis = { color: color('chart-label'), font: axisFont, padding: 8 };
    const grid = color('chart-grid');
    const tooltipInk = color('chart-tooltip-ink');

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
                filler: { drawTime: 'beforeDatasetsDraw' },
                tooltip: {
                    backgroundColor: color('chart-tooltip'),
                    titleColor: tooltipInk,
                    bodyColor: tooltipInk,
                    titleFont: { ...axisFont, weight: 700 },
                    bodyFont: axisFont,
                    borderWidth: 1,
                    borderColor: 'rgba(255, 255, 255, 0.2)',
                    cornerRadius: 10,
                    padding: 10,
                    boxPadding: 4,
                    usePointStyle: true,
                    callbacks: { label: ({ dataset, parsed }) => `${dataset.label}: ${parsed.y} butir` },
                },
            },
            scales: {
                x: {
                    stacked: isYear,
                    border: { color: grid },
                    grid: { display: false },
                    ticks: { ...axis, font: { ...axisFont, weight: 650 } },
                },
                y: {
                    stacked: isYear,
                    beginAtZero: true,
                    border: { color: grid },
                    ticks: { ...axis, precision: 0 },
                    grid: { color: grid, drawTicks: false },
                },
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

document.addEventListener('DOMContentLoaded', async () => {
    await document.fonts?.ready;
    renderSnpRecapChart('committee');
    renderSnpRecapChart('year');
});
