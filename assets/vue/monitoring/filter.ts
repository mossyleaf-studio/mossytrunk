import type { Breadcrumb, ErrorEvent, EventHint } from '@sentry/vue';
import { ApiError } from '../infrastructure/http.ts';

const EXTENSION_FRAME = /^(chrome|moz|safari-web)-extension:\/\//;
const KEPT_CATEGORIES = ['navigation', 'ui.click'];

const withoutQuery = (url: string): string => url.split(/[?#]/)[0] ?? url;

function isIgnored(error: unknown): boolean {
    return error instanceof ApiError || (error instanceof Error && error.name === 'AbortError');
}

function hasExtensionFrame(event: ErrorEvent): boolean {
    return (event.exception?.values ?? []).some((value) =>
        (value.stacktrace?.frames ?? []).some((frame) => EXTENSION_FRAME.test(frame.filename ?? '')),
    );
}

export function beforeBreadcrumb(breadcrumb: Breadcrumb): Breadcrumb | null {
    if (!KEPT_CATEGORIES.includes(breadcrumb.category ?? '')) {
        return null;
    }
    const { from, to } = breadcrumb.data ?? {};
    if (typeof from !== 'string' && typeof to !== 'string') {
        return breadcrumb;
    }
    return {
        ...breadcrumb,
        data: {
            ...(typeof from === 'string' ? { from: withoutQuery(from) } : {}),
            ...(typeof to === 'string' ? { to: withoutQuery(to) } : {}),
        },
    };
}

export function beforeSend(event: ErrorEvent, hint: EventHint): ErrorEvent | null {
    if (isIgnored(hint.originalException) || hasExtensionFrame(event)) {
        return null;
    }
    delete event.user;
    event.request = event.request?.url === undefined ? {} : { url: withoutQuery(event.request.url) };
    event.breadcrumbs = (event.breadcrumbs ?? []).flatMap((crumb) => beforeBreadcrumb(crumb) ?? []);
    return event;
}
