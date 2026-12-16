import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('./useNavigation.js', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key) => key }));

let listeners;
let preloadElement;
let fetchMock;
let api;
let ApiError;
let begin;
let visit;

function reply(payload, { status = 200, headers = {} } = {}) {
    const body = status === 204 ? null : JSON.stringify(payload);
    return new Response(body, { status, headers });
}

function deferred() {
    let resolve;
    const promise = new Promise((done) => {
        resolve = done;
    });
    return { promise, resolve };
}

function preloadWith(payload) {
    const element = {
        textContent: JSON.stringify(payload),
        remove: vi.fn(() => {
            preloadElement = null;
        }),
    };
    preloadElement = element;
    return element;
}

function sentHeaders(call) {
    return fetchMock.mock.calls[call][1].headers;
}

beforeEach(async () => {
    vi.resetModules();
    listeners = {};
    preloadElement = null;
    fetchMock = vi.fn(async () => reply({ ok: true }));
    vi.stubGlobal('document', {
        addEventListener: (name, listener) => {
            listeners[name] = listener;
        },
        getElementById: () => preloadElement,
    });
    vi.stubGlobal('fetch', fetchMock);
    ({ begin } = await import('../../progress-bar.js'));
    ({ visit } = await import('./useNavigation.js'));
    const module = await import('./useApi.js');
    api = module.useApi();
    ApiError = module.ApiError;
});

describe('load', () => {
    it('fills the ref from the preload once and removes it', async () => {
        const element = preloadWith({ '/a': { from: 'preload' } });
        const target = { value: null };

        await api.load('/a', target);

        expect(target.value).toEqual({ from: 'preload' });
        expect(fetchMock).not.toHaveBeenCalled();
        expect(element.remove).toHaveBeenCalledOnce();
    });

    it('shows the cached response at once and refreshes it quietly', async () => {
        await api.load('/a', { value: null });
        expect(begin).toHaveBeenCalledTimes(1);

        const refresh = deferred();
        fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loading = api.load('/a', target);

        expect(target.value).toEqual({ ok: true });
        refresh.resolve(reply({ ok: 'newer' }));
        await loading;
        expect(target.value).toEqual({ ok: 'newer' });
        expect(begin).toHaveBeenCalledTimes(1);
    });

    it('shares one fetch between concurrent loads of the same url', async () => {
        await Promise.all([api.load('/a', { value: null }), api.load('/a', { value: null })]);

        expect(fetchMock).toHaveBeenCalledOnce();
    });

    it('keeps at most 50 responses, dropping the least recently used', async () => {
        for (let index = 0; index <= 50; index += 1) await api.load(`/u${index}`, { value: null });

        const evicted = { value: null };
        const refresh = deferred();
        fetchMock.mockImplementationOnce(() => refresh.promise);
        const loadingEvicted = api.load('/u0', evicted);
        expect(evicted.value).toBeNull();
        refresh.resolve(reply({ ok: true }));
        await loadingEvicted;

        const kept = { value: null };
        const loadingKept = api.load('/u50', kept);
        expect(kept.value).toEqual({ ok: true });
        await loadingKept;
    });

    it('forgets the preload and the loaded urls on a Turbo visit', async () => {
        preloadWith({ '/a': { n: 1 }, '/b': { n: 2 } });
        await api.load('/a', { value: null });
        listeners['turbo:visit']();

        await api.post('/w', {});
        expect(sentHeaders(0)['X-Refresh']).toBeUndefined();

        await api.load('/b', { value: null });
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });
});

describe('writes', () => {
    it('clears memory and asks for a refresh of the loaded urls', async () => {
        await api.load('/a', { value: null });
        await api.load('/b', { value: null });
        await api.load('/b', { value: null });
        fetchMock.mockClear();

        await api.post('/w', { x: 1 });

        expect(JSON.parse(sentHeaders(0)['X-Refresh'])).toEqual(['/a', '/b']);
        const refresh = deferred();
        fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loading = api.load('/a', target);
        expect(target.value).toBeNull();
        refresh.resolve(reply({ ok: true }));
        await loading;
    });

    it('returns the data and hands the refreshed responses to the next loads', async () => {
        await api.load('/a', { value: null });
        fetchMock.mockImplementationOnce(async () =>
            reply({ data: { id: 7 }, refreshed: { '/a': { fresh: true } } }, { headers: { 'X-Refreshed': '1' } }),
        );

        const result = await api.post('/w', {});
        fetchMock.mockClear();
        const target = { value: null };
        await api.load('/a', target);

        expect(result).toEqual({ id: 7 });
        expect(target.value).toEqual({ fresh: true });
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('returns the payload when the server sent no refreshed responses', async () => {
        fetchMock.mockImplementationOnce(async () => reply({ id: 3 }));

        expect(await api.post('/w', {})).toEqual({ id: 3 });
    });

    it('does not cache a GET that started before a write', async () => {
        const stale = deferred();
        fetchMock.mockImplementationOnce(() => stale.promise);
        const loading = api.load('/a', { value: null });

        await api.post('/w', {});
        stale.resolve(reply({ stale: true }));
        await loading;

        const refresh = deferred();
        fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loadingAgain = api.load('/a', target);
        expect(target.value).toBeNull();
        refresh.resolve(reply({ ok: true }));
        await loadingAgain;
    });

    it('keeps the cache when a write fails', async () => {
        await api.load('/a', { value: null });
        fetchMock.mockImplementationOnce(async () => reply({ detail: 'no' }, { status: 422 }));
        await expect(api.post('/w', {})).rejects.toBeInstanceOf(ApiError);

        const refresh = deferred();
        fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loading = api.load('/a', target);
        expect(target.value).toEqual({ ok: true });
        refresh.resolve(reply({ ok: true }));
        await loading;
    });
});

describe('transport', () => {
    it('goes to the login page on a 401 and still throws', async () => {
        fetchMock.mockImplementationOnce(async () => reply({ detail: 'Unauthorized' }, { status: 401 }));

        await expect(api.get('/a')).rejects.toMatchObject({ status: 401, message: 'Unauthorized' });
        expect(visit).toHaveBeenCalledWith('/login');
    });

    it('maps violations to field errors', async () => {
        const violations = [{ propertyPath: 'name', title: 'Required' }, { propertyPath: 'price', message: 'Too low' }];
        fetchMock.mockImplementationOnce(async () => reply({ violations }, { status: 422 }));

        const error = await api.post('/w', {}).catch((caught) => caught);

        expect(error.fieldErrors).toEqual({ name: 'Required', price: 'Too low' });
        expect(error.message).toBe('common.error');
    });

    it('gives null for a 204', async () => {
        fetchMock.mockImplementationOnce(async () => reply(null, { status: 204 }));

        expect(await api.get('/a')).toBeNull();
    });

    it('peek sends a GET without the progress bar or the cache', async () => {
        await api.peek('/a');
        await api.peek('/a');

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(begin).not.toHaveBeenCalled();
    });

    it('query posts and returns the payload', async () => {
        fetchMock.mockImplementationOnce(async () => reply({ total: 5 }));

        expect(await api.query('/preview', { a: 1 })).toEqual({ total: 5 });
        expect(fetchMock.mock.calls[0][1].method).toBe('POST');
    });
});
