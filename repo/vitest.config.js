import { defineConfig } from 'vitest/config';

export default defineConfig({
    test: {
        environment: 'jsdom',
        globals: false,
        include: ['resources/js/**/*.{test,spec}.{js,mjs}'],
        reporters: 'default',
        coverage: {
            provider: 'v8',
            reporter: ['text', 'html'],
            include: ['resources/js/**/*.js'],
            exclude: ['resources/js/**/*.{test,spec}.js', 'resources/js/app.js'],
        },
    },
});
