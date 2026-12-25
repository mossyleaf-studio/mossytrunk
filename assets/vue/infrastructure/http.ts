import { begin, end } from '../../progress-bar.js';
import { visit } from '../application/useNavigation.ts';
import { t } from '../i18n/index.js';

export interface Violation {
    propertyPath: string;
    title?: string;
    message?: string;
}

export type WriteMethod = 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface Written<T> {
    data: T;
    refreshed?: Record<string, unknown>;
}

interface ErrorPayload {
    detail?: string;
    title?: string;
    violations?: Violation[];
}

export interface ErrorLink {
    href: string;
    label: string;
}

export class ApiError extends Error {
    readonly status: number | undefined;
    readonly violations: Violation[];
    readonly link: ErrorLink | undefined;

    constructor(message: string, status?: number, violations: Violation[] = [], link?: ErrorLink) {
        super(message);
        this.status = status;
        this.violations = violations;
        this.link = link;
    }

    get fieldErrors(): Record<string, string | undefined> {
        const messages: Record<string, string[]> = {};
        for (const { propertyPath, title, message } of this.violations) {
            (messages[propertyPath] ??= []).push((title ?? message) as string);
        }
        return Object.fromEntries(Object.entries(messages).map(([path, found]) => [path, found.join(' ')]));
    }
}

const REFRESH_HEADER = 'X-Refresh';
const REFRESHED_HEADER = 'X-Refreshed';
const TIMEOUT_MS = 30000;
const SLOW_TIMEOUT_MS = 180000;
const SLOW_URL = /\/(import|catalogue|references|documents)(\/|$|\?)/;

async function fetchOrFail(url: string, options: RequestInit, readOnly: boolean): Promise<Response> {
    try {
        return await fetch(url, { ...options, signal: AbortSignal.timeout(SLOW_URL.test(url) ? SLOW_TIMEOUT_MS : TIMEOUT_MS) });
    } catch (error) {
        const timedOut = error instanceof Error && error.name === 'TimeoutError';
        const timeoutKey = readOnly ? 'common.timeout' : 'common.timeoutWrite';
        throw new ApiError(t(timedOut ? timeoutKey : 'common.offline'));
    }
}

export function send<T>(method: 'GET', url: string): Promise<T>;
export function send<T>(method: WriteMethod, url: string, body?: unknown, refresh?: string[], readOnly?: boolean): Promise<Written<T>>;
export async function send(method: 'GET' | WriteMethod, url: string, body?: unknown, refresh: string[] = [], postedRead = false): Promise<unknown> {
    const readOnly = method === 'GET' || postedRead;
    const json = body !== undefined && !(body instanceof FormData);
    const response = await fetchOrFail(url, {
        method,
        headers: {
            Accept: 'application/json',
            ...(json ? { 'Content-Type': 'application/json' } : {}),
            ...(refresh.length > 0 ? { [REFRESH_HEADER]: JSON.stringify(refresh) } : {}),
        },
        body: json ? JSON.stringify(body) : (body as FormData | undefined),
    }, readOnly);

    if (response.status === 401 && !readOnly) {
        throw new ApiError(t('common.sessionExpired'), 401, [], { href: '/login', label: t('common.signIn') });
    }

    if (response.status === 401) {
        visit('/login');
        return new Promise(() => {});
    }

    let payload: unknown = null;
    if (response.status !== 204) {
        try {
            payload = await response.json();
        } catch {
            if (response.ok) throw new ApiError(t('common.error'), response.status);
        }
    }

    if (!response.ok) {
        const failure = (payload ?? {}) as ErrorPayload;
        throw new ApiError(failure.detail ?? failure.title ?? t('common.error'), response.status, failure.violations ?? []);
    }

    if (method === 'GET') {
        return payload;
    }

    return response.headers.has(REFRESHED_HEADER) ? payload : { data: payload };
}

export function request<T>(method: 'GET', url: string): Promise<T>;
export function request<T>(method: WriteMethod, url: string, body?: unknown, refresh?: string[], readOnly?: boolean): Promise<Written<T>>;
export async function request(method: 'GET' | WriteMethod, url: string, body?: unknown, refresh: string[] = [], readOnly = false): Promise<unknown> {
    begin();
    try {
        return method === 'GET' ? await send('GET', url) : await send(method, url, body, refresh, readOnly);
    } finally {
        end();
    }
}
