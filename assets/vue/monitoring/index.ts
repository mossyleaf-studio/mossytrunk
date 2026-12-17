import { beforeBreadcrumb, beforeSend } from './filter.ts';

let captureException: ((error: unknown) => void) | null = null;

export async function startMonitoring(page: DOMStringMap): Promise<void> {
    const { sentryDsn, sentryRelease, sentryEnvironment } = page;
    if (!sentryDsn) {
        return;
    }
    const sentry = await import('@sentry/vue');
    sentry.init({
        dsn: sentryDsn,
        release: sentryRelease,
        environment: sentryEnvironment,
        dataCollection: { userInfo: false, cookies: false, httpHeaders: false, httpBodies: [], urlQueryParams: false },
        beforeSend,
        beforeBreadcrumb,
    });
    captureException = sentry.captureException;
}

export function capture(error: unknown): void {
    captureException?.(error);
}
