import { request, send } from './http.js';
import { load, loadedUrls, writeSucceeded } from './responseCache.js';

export { ApiError } from './http.js';

async function change(method, url, body) {
    const { data, refreshed = {} } = await request(method, url, body, loadedUrls());
    writeSucceeded(refreshed);
    return data;
}

export function useApi() {
    return {
        get: (url) => request('GET', url),
        load,
        peek: (url) => send('GET', url),
        query: async (url, body = {}) => (await request('POST', url, body)).data,
        post: (url, body = {}) => change('POST', url, body),
        put: (url, body = {}) => change('PUT', url, body),
        patch: (url, body = {}) => change('PATCH', url, body),
        del: (url) => change('DELETE', url),
    };
}
