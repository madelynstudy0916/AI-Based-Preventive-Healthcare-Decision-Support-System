import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/article-editor.js', 'resources/js/article-calendar.js', 'resources/js/article-review.js', 'resources/js/article-detail.js', 'resources/js/admin-article-feedback.js', 'resources/css/article-detail.css', 'resources/css/article-feedback.css', 'resources/css/education.css', 'resources/css/error-pages.css'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
