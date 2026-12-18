import { afterEach, describe, expect, it, vi } from 'vitest';

const sentry = vi.hoisted(() => ({ init: vi.fn(), captureException: vi.fn() }));
vi.mock('@sentry/vue', () => sentry);
vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('../composables/useNavigation.ts', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

describe('monitoring', () => {
    afterEach(() => {
        vi.resetModules();
        vi.doMock('@sentry/vue', () => sentry);
        vi.clearAllMocks();
    });

    it('never loads the SDK without a DSN', async () => {
        const { startMonitoring, capture } = await import('./index.ts');

        await startMonitoring({ sentryDsn: '' });
        capture(new Error('boom'));

        expect(sentry.init).not.toHaveBeenCalled();
        expect(sentry.captureException).not.toHaveBeenCalled();
    });

    it('starts the SDK with the release, the environment and the filters, and reports through it', async () => {
        const { startMonitoring, capture } = await import('./index.ts');
        const { beforeSend, beforeBreadcrumb } = await import('./filter.ts');
        const error = new Error('boom');

        await startMonitoring({ sentryDsn: 'https://key@glitchtip.test/1', sentryRelease: 'v1', sentryEnvironment: 'prod' });
        capture(error);

        expect(sentry.init).toHaveBeenCalledWith({
            dsn: 'https://key@glitchtip.test/1',
            release: 'v1',
            environment: 'prod',
            dataCollection: { userInfo: false, cookies: false, httpHeaders: false, httpBodies: [], urlQueryParams: false },
            beforeSend,
            beforeBreadcrumb,
        });
        expect(sentry.captureException).toHaveBeenCalledWith(error);
    });

    it('reports an error captured before the SDK has loaded', async () => {
        const { startMonitoring, capture } = await import('./index.ts');
        const error = new Error('early');

        const started = startMonitoring({ sentryDsn: 'https://key@glitchtip.test/1' });
        capture(error);
        expect(sentry.captureException).not.toHaveBeenCalled();
        await started;

        expect(sentry.captureException).toHaveBeenCalledWith(error);
    });

    it('swallows a failed chunk load and drops what was queued', async () => {
        vi.doMock('@sentry/vue', () => {
            throw new Error('chunk failed');
        });
        const { startMonitoring, capture } = await import('./index.ts');

        capture(new Error('early'));

        await expect(startMonitoring({ sentryDsn: 'https://key@glitchtip.test/1' })).resolves.toBeUndefined();
        expect(sentry.captureException).not.toHaveBeenCalled();
    });
});
