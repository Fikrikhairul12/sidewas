import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/login.css',
                'resources/js/login.js',
                'resources/css/kunjungan.css',
                'resources/js/kunjungan.js',
                'resources/css/workspace-navbar.css',
                'resources/css/snp.css',
                'resources/css/snp-dashboard.css',
                'resources/css/produk-hukum.css',
            ],
            refresh: true,
        }),
    ],
});
