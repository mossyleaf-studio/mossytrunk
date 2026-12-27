import { ref } from 'vue';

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

export type ErrorCode = 'timeout' | 'timeoutWrite' | 'offline' | 'sessionExpired' | 'unknown';

export const pendingRequests = ref(0);
export const sessionExpired = ref(0);

export class ApiError extends Error {
    readonly status: number | undefined;
    readonly violations: Violation[];
    readonly code: ErrorCode | undefined;

    constructor(message: string, status?: number, violations: Violation[] = [], code?: ErrorCode) {
        super(message);
        this.status = status;
        this.violations = violations;
        this.code = code;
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
        const timeoutCode = readOnly ? 'timeout' : 'timeoutWrite';
        throw new ApiError('', undefined, [], timedOut ? timeoutCode : 'offline');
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
        body: json ? JSON.stringify(body) : body instanceof FormData ? body : null,
    }, readOnly);

    if (response.status === 401 && !readOnly) {
        throw new ApiError('', 401, [], 'sessionExpired');
    }

    if (response.status === 401) {
        sessionExpired.value++;
        return new Promise(() => {});
    }

    if (response.status >= 500) {
        throw new ApiError('', response.status, [], 'unknown');
    }

    let payload: unknown = null;
    if (response.status !== 204) {
        try {
            payload = await response.json();
        } catch {
            if (response.ok) throw new ApiError('', response.status, [], 'unknown');
        }
    }

    if (!response.ok) {
        const failure = (payload ?? {}) as ErrorPayload;
        const text = failure.detail ?? failure.title;
        throw new ApiError(text ?? '', response.status, failure.violations ?? [], text === undefined ? 'unknown' : undefined);
    }

    if (method === 'GET') {
        return payload;
    }

    return response.headers.has(REFRESHED_HEADER) ? payload : { data: payload };
}

export function request<T>(method: 'GET', url: string): Promise<T>;
export function request<T>(method: WriteMethod, url: string, body?: unknown, refresh?: string[], readOnly?: boolean): Promise<Written<T>>;
export async function request(method: 'GET' | WriteMethod, url: string, body?: unknown, refresh: string[] = [], readOnly = false): Promise<unknown> {
    pendingRequests.value++;
    try {
        return method === 'GET' ? await send('GET', url) : await send(method, url, body, refresh, readOnly);
    } finally {
        pendingRequests.value--;
    }
}
