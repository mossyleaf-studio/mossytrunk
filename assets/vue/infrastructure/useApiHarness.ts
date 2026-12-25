import { watch, type Ref } from 'vue';
import { vi, type Mock } from 'vitest';
import type { ApiError } from './http.ts';
import type { useApi } from './useApi.ts';
import { present } from '../domain/present.ts';

interface PreloadElement {
    textContent: string;
    remove: Mock;
}

interface Env {
    listeners: Record<string, () => void>;
    preloadElement: PreloadElement | null;
    fetchMock: Mock<typeof fetch>;
    begin: Mock;
    sessionExpired: Ref<number>;
    api: ReturnType<typeof useApi>;
    ApiError: typeof ApiError;
}

export const env = {} as Env;

export function reply(payload: unknown, { status = 200, headers = {} }: { status?: number; headers?: Record<string, string> } = {}): Response {
    const body = status === 204 ? null : JSON.stringify(payload);
    return new Response(body, { status, headers });
}

export function deferred<T = Response>(): { promise: Promise<T>; resolve: (value: T) => void } {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((done) => {
        resolve = done;
    });
    return { promise, resolve };
}

export function preloadWith(payload: Record<string, unknown>): PreloadElement {
    const element: PreloadElement = {
        textContent: JSON.stringify(payload),
        remove: vi.fn(() => {
            env.preloadElement = null;
        }),
    };
    env.preloadElement = element;
    return element;
}

export function sentInit(call: number): RequestInit {
    return present(env.fetchMock.mock.calls[call])[1] as RequestInit;
}

export function sentHeaders(call: number): Record<string, string> {
    return sentInit(call).headers as Record<string, string>;
}

export async function failure(promise: Promise<unknown>): Promise<ApiError> {
    return promise.then(
        () => {
            throw new Error('the call succeeded');
        },
        (caught: unknown) => caught as ApiError,
    );
}

export async function setup(): Promise<void> {
    vi.resetModules();
    env.listeners = {};
    env.preloadElement = null;
    env.fetchMock = vi.fn<typeof fetch>(async () => reply({ ok: true }));
    vi.stubGlobal('document', {
        addEventListener: (name: string, listener: () => void) => {
            env.listeners[name] = listener;
        },
        getElementById: () => env.preloadElement,
    });
    vi.stubGlobal('fetch', env.fetchMock);
    const http = await import('./http.ts');
    env.begin = vi.fn();
    watch(http.pendingRequests, (count, before) => {
        if (count > before) env.begin();
    }, { flush: 'sync' });
    env.sessionExpired = http.sessionExpired;
    const module = await import('./useApi.ts');
    env.api = module.useApi();
    env.ApiError = module.ApiError;
}
