import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// Chart.js is loaded only on pages that draw a chart (admin dashboard, T5.4).
if (document.querySelector('[data-chart]')) {
    import('./charts.js');
}
