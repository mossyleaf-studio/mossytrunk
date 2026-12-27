import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [vue()],
    test: {
        setupFiles: ['./assets/vitest.setup.ts'],
        projects: [
            {
                extends: true,
                test: {
                    name: 'node',
                    environment: 'node',
                    include: ['assets/**/*.test.{js,ts}', 'eslint.rules.test.js'],
                    exclude: ['node_modules/**', 'e2e/**', 'vendor/**', 'assets/**/*.dom.test.{js,ts}'],
                },
            },
            {
                extends: true,
                test: {
                    name: 'dom',
                    environment: 'happy-dom',
                    include: ['assets/**/*.dom.test.{js,ts}'],
                    isolate: false,
                    sequence: { hooks: 'list' },
                },
            },
        ],
    },
});
