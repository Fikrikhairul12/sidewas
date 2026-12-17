import { createDashboardMotion, reducedMotion } from './statistics-motion';

document.addEventListener('DOMContentLoaded', () => {
    const summary = document.querySelector('[data-produk-hukum-summary]');
    if (!summary) return;

    const motion = createDashboardMotion(summary);
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) motion.stop();
    });
});
