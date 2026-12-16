import { vi } from 'vitest';

export const env = {};

export function reply(payload, { status = 200, headers = {} } = {}) {
    const body = status === 204 ? null : JSON.stringify(payload);
    return new Response(body, { status, headers });
}

export function deferred() {
    let resolve;
    const promise = new Promise((done) => {
        resolve = done;
    });
    return { promise, resolve };
}

export function preloadWith(payload) {
    const element = {
        textContent: JSON.stringify(payload),
        remove: vi.fn(() => {
            env.preloadElement = null;
        }),
    };
    env.preloadElement = element;
    return element;
}

export function sentHeaders(call) {
    return env.fetchMock.mock.calls[call][1].headers;
}

export async function setup() {
    vi.resetModules();
    env.listeners = {};
    env.preloadElement = null;
    env.fetchMock = vi.fn(async () => reply({ ok: true }));
    vi.stubGlobal('document', {
        addEventListener: (name, listener) => {
            env.listeners[name] = listener;
        },
        getElementById: () => env.preloadElement,
    });
    vi.stubGlobal('fetch', env.fetchMock);
    ({ begin: env.begin } = await import('../../progress-bar.js'));
    ({ visit: env.visit } = await import('./useNavigation.js'));
    const module = await import('./useApi.js');
    env.api = module.useApi();
    env.ApiError = module.ApiError;
}
