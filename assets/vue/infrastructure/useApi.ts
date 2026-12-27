import { request, send } from './http.ts';
import { load, loadedUrls, startWrite, writeSucceeded } from './responseCache.ts';

export { ApiError } from './http.ts';

async function change<T>(method: 'POST' | 'PUT' | 'PATCH' | 'DELETE', url: string, body?: unknown, refresh = loadedUrls()): Promise<T> {
    const order = startWrite();
    const { data, refreshed = {} } = await request<T>(method, url, body, refresh);
    writeSucceeded(order, refreshed);
    return data;
}

export function useApi() {
    return {
        get: <T>(url: string) => request<T>('GET', url),
        load,
        peek: <T>(url: string) => send<T>('GET', url),
        query: async <T>(url: string, body: unknown = {}) => (await request<T>('POST', url, body, [], true)).data,
        post: <T>(url: string, body: unknown = {}) => change<T>('POST', url, body),
        put: <T>(url: string, body: unknown = {}, refresh?: string[]) => change<T>('PUT', url, body, refresh),
        patch: <T>(url: string, body: unknown = {}) => change<T>('PATCH', url, body),
        del: <T>(url: string) => change<T>('DELETE', url),
    };
}
