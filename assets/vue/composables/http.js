import { begin, end } from '../../progress-bar.js';
import { visit } from './useNavigation.js';
import { t } from '../i18n/index.js';

export class ApiError extends Error {
    constructor(message, status, violations = []) {
        super(message);
        this.status = status;
        this.violations = violations;
    }

    get fieldErrors() {
        return Object.fromEntries(this.violations.map((v) => [v.propertyPath, v.title ?? v.message]));
    }
}

const REFRESH_HEADER = 'X-Refresh';
const REFRESHED_HEADER = 'X-Refreshed';

export async function send(method, url, body, refresh = []) {
    const json = body !== undefined && !(body instanceof FormData);
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            ...(json ? { 'Content-Type': 'application/json' } : {}),
            ...(refresh.length > 0 ? { [REFRESH_HEADER]: JSON.stringify(refresh) } : {}),
        },
        body: json ? JSON.stringify(body) : body,
    });

    if (response.status === 401) {
        visit('/login');
    }

    const payload = response.status === 204 ? null : await response.json().catch(() => null);

    if (!response.ok) {
        throw new ApiError(
            payload?.detail ?? payload?.title ?? t('common.error'),
            response.status,
            payload?.violations ?? [],
        );
    }

    if (method === 'GET') {
        return payload;
    }

    return response.headers.has(REFRESHED_HEADER) ? payload : { data: payload };
}

export async function request(method, url, body, refresh = []) {
    begin();
    try {
        return await send(method, url, body, refresh);
    } finally {
        end();
    }
}
