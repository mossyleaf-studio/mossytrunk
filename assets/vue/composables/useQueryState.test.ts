import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { listUrl, queryFlag, queryList, queryNumber, queryText, takeQuery } from './useQueryState.ts';

let location: URL;
let storage: Map<string, string>;

beforeEach(() => {
    location = new URL('https://app.test/orders');
    storage = new Map();
    vi.stubGlobal('window', {
        get location() {
            return location;
        },
        history: { state: null, replaceState: (_state: unknown, _title: string, url: URL) => { location = new URL(url); } },
    });
    vi.stubGlobal('document', { getElementById: () => null });
    vi.stubGlobal('sessionStorage', { getItem: (key: string) => storage.get(key) ?? null, setItem: (key: string, value: string) => storage.set(key, value) });
});

afterEach(() => vi.unstubAllGlobals());

const at = (search: string) => {
    location = new URL(`https://app.test/orders${search}`);
};

describe('query state parsers', () => {
    it('reads text, flag, list and number from the URL, or falls back', () => {
        at('?q=mousse&paid=yes&tag=a&tag=b&page=3');
        expect(queryText('q').value).toBe('mousse');
        expect(queryFlag('paid', 'yes').value).toBe(true);
        expect(queryList('tag').value).toEqual(['a', 'b']);
        expect(queryNumber('page', 1).value).toBe(3);

        at('');
        expect(queryText('q', 'all').value).toBe('all');
        expect(queryFlag('paid', 'yes').value).toBe(false);
        expect(queryList('tag').value).toEqual([]);
        expect(queryNumber('page', 1).value).toBe(1);
    });

    it('falls back on a number that does not parse', () => {
        at('?page=abc');
        expect(queryNumber('page', 1).value).toBe(1);
    });

    it('writes changes back to the URL and drops default values', async () => {
        const text = queryText('q');
        const list = queryList('tag');
        const number = queryNumber('page', 1);
        text.value = 'mousse';
        list.value = ['a', 'b'];
        number.value = 2;
        await nextTick();
        expect(location.search).toBe('?q=mousse&tag=a&tag=b&page=2');
        text.value = '';
        number.value = 1;
        await nextTick();
        expect(location.search).toBe('?tag=a&tag=b');
    });
});

describe('list urls', () => {
    it('remembers the query a list was left with', () => {
        at('?q=mousse');
        queryText('q');
        expect(listUrl('/orders')).toBe('/orders?q=mousse');
        expect(listUrl('/events')).toBe('/events');
    });
});

describe('takeQuery', () => {
    it('reads a parameter once and removes it from the URL', () => {
        at('?created=1&q=x');
        expect(takeQuery('created')).toBe('1');
        expect(location.search).toBe('?q=x');
        expect(takeQuery('created')).toBeNull();
    });
});
