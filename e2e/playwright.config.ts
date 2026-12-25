import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests',
    globalSetup: './tests/support/global-setup.ts',
    fullyParallel: true,
    workers: Number(process.env['E2E_LANES'] ?? 1),
    reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
    use: {
        testIdAttribute: 'data-test',
        locale: 'fr-FR',
        timezoneId: 'Europe/Paris',
        trace: process.env['CI'] ? 'retain-on-failure' : 'off',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
