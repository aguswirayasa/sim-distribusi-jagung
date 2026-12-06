/*
 * Dashboard charts (T5.4), loaded by app.js only on pages that have a
 * [data-chart] element. Colours come from the Cornlight tokens
 * (resources/css/app.css) through their CSS variables; no hex here.
 *
 * <canvas data-chart="bar" data-labels='["Jul 2026", …]' data-values='[2000.5, …]'
 *         data-unit="kg" aria-label="…"></canvas>
 * The canvas sits in a box with a fixed height; the chart fills its width.
 */
import { BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(`--color-${name}`).trim();
const number = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });

function barChart(canvas) {
    const labels = JSON.parse(canvas.dataset.labels || '[]');
    const values = JSON.parse(canvas.dataset.values || '[]');
    const unit = canvas.dataset.unit || '';
    const last = values.length - 1;

    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = token('ink-muted');

    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                data: values,
                // This month in lime (the focal bar), earlier months in forest green.
                backgroundColor: values.map((_, i) => (i === last ? token('accent') : token('primary'))),
                hoverBackgroundColor: values.map((_, i) => (i === last ? token('accent-hover') : token('primary-hover'))),
                borderRadius: 6,
                maxBarThickness: 56,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: token('ink'),
                    displayColors: false,
                    callbacks: { label: (ctx) => `${number.format(ctx.parsed.y)} ${unit}` },
                },
            },
            scales: {
                x: { grid: { display: false }, border: { color: token('line') } },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: token('line') },
                    ticks: { maxTicksLimit: 5, callback: (v) => `${number.format(v)}${unit ? ` ${unit}` : ''}` },
                },
            },
        },
    });
}

document.querySelectorAll('canvas[data-chart="bar"]').forEach(barChart);
