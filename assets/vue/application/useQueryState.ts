import { ref, watch, type Ref } from 'vue';
import { readStored, writeStored } from '../infrastructure/storage.ts';

const LIST_URLS_KEY = 'mossytrunk.list-urls';

const rememberedListUrls = (): Record<string, string> => readStored('sessionStorage', LIST_URLS_KEY, {});

const rememberListUrl = (url: URL): void => writeStored('sessionStorage', LIST_URLS_KEY, { ...rememberedListUrls(), [url.pathname]: `${url.pathname}${url.search}` });

export function takeQuery(name: string): string | null {
    const url = new URL(window.location.href);
    const value = url.searchParams.get(name);
    if (value !== null) {
        url.searchParams.delete(name);
        window.history.replaceState(window.history.state, '', url);
    }
    return value;
}

export function listUrl(path: string): string {
    return rememberedListUrls()[path] ?? path;
}

function queryState<T>(name: string, fallback: T, parse: (first: string, values: string[]) => T, format: (value: T) => string[]): Ref<T> {
    const values = new URLSearchParams(window.location.search).getAll(name);
    const [first] = values;
    const state = ref(first === undefined ? fallback : parse(first, values)) as Ref<T>;
    rememberListUrl(new URL(window.location.href));

    watch(state, (value) => {
        const url = new URL(window.location.href);
        url.searchParams.delete(name);
        for (const formatted of format(value)) {
            url.searchParams.append(name, formatted);
        }
        window.history.replaceState(window.history.state, '', url);
        rememberListUrl(url);
    }, { deep: true });

    return state;
}

export const queryText = (name: string, fallback = '') => queryState<string>(name, fallback, (first) => first, (value) => (value === fallback || value === '' ? [] : [value]));

export const queryFlag = (name: string, on: string) => queryState<boolean>(name, false, (first) => first === on, (value) => (value ? [on] : []));

export const queryList = (name: string) => queryState<string[]>(name, [], (_, values) => values, (value) => value);

export const queryNumber = (name: string, fallback: number) => queryState<number>(name, fallback, (first) => Number.parseInt(first, 10) || fallback, (value) => (value === fallback ? [] : [String(value)]));
