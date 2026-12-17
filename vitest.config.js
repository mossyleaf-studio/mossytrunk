import { defineConfig } from 'vitest/config';

export default defineConfig({
    test: {
        environment: 'node',
        include: ['assets/**/*.test.{js,ts}', 'eslint.rules.test.js'],
        exclude: ['node_modules/**', 'e2e/**', 'vendor/**'],
    },
});
