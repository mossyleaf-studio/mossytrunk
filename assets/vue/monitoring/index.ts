import { beforeBreadcrumb, beforeSend } from './filter.ts';

let captureException: ((error: unknown) => void) | null = null;
const pending: unknown[] = [];

export async function startMonitoring(page: DOMStringMap): Promise<void> {
    const { sentryDsn, sentryRelease, sentryEnvironment } = page;
    if (!sentryDsn) {
        return;
    }
    try {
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
        pending.splice(0).forEach((error) => captureException?.(error));
    } catch {
        pending.length = 0;
    }
}

export function capture(error: unknown): void {
    if (captureException) {
        captureException(error);
        return;
    }
    pending.push(error);
}
