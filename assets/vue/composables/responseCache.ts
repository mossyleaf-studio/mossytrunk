import { request, send } from './http.ts';

const MAX_RESPONSES = 50;
const responses = new Map<string, unknown>();
const fetching = new Map<string, Promise<unknown>>();
const loadedOnPage = new Map<object, string>();
let generation = 0;
let preloaded = new Map<string, unknown>();

type Preloaded = { found: false } | { found: true; data: unknown };

document.addEventListener('turbo:visit', () => {
    loadedOnPage.clear();
    preloaded = new Map();
});

function remember(url: string, data: unknown): void {
    responses.delete(url);
    responses.set(url, data);
    if (responses.size > MAX_RESPONSES) responses.delete(responses.keys().next().value as string);
}

function takePreloaded(url: string): Preloaded {
    const element = document.getElementById('app-preload');
    if (element) {
        preloaded = new Map(Object.entries(JSON.parse(element.textContent ?? '{}')));
        element.remove();
    }
    if (!preloaded.has(url)) return { found: false };
    const data = preloaded.get(url);
    preloaded.delete(url);
    return { found: true, data };
}

function fresh(url: string, quietly: boolean): Promise<unknown> {
    if (!fetching.has(url)) {
        const startedAt = generation;
        const pending: Promise<unknown> = (quietly ? send<unknown>('GET', url) : request<unknown>('GET', url))
            .then((data) => {
                if (startedAt === generation) remember(url, data);
                return data;
            })
            .finally(() => {
                if (fetching.get(url) === pending) fetching.delete(url);
            });
        fetching.set(url, pending);
    }
    return fetching.get(url) as Promise<unknown>;
}

export function load<T>(url: string, target: { value: T }, failure?: { value: Error | null }): Promise<T> {
    return loadOnce(url, target, failure, false);
}

async function loadOnce<T>(url: string, target: { value: T }, failure: { value: Error | null } | undefined, overtaken: boolean): Promise<T> {
    loadedOnPage.set(target, url);
    const preload = takePreloaded(url);
    if (preload.found) {
        remember(url, preload.data);
        if (failure) failure.value = null;
        target.value = preload.data as T;
        return preload.data as T;
    }
    const cached = responses.has(url);
    if (cached) {
        target.value = responses.get(url) as T;
        if (failure) failure.value = null;
        if (overtaken) return target.value;
    }
    const startedAt = generation;
    let data: T;
    try {
        data = (await fresh(url, cached)) as T;
    } catch (error) {
        if (!overtaken && startedAt !== generation && loadedOnPage.get(target) === url) return loadOnce(url, target, failure, true);
        if (!failure || cached) throw error;
        if (loadedOnPage.get(target) === url && startedAt === generation) failure.value = error as Error;
        return target.value;
    }
    if (!overtaken && startedAt !== generation && loadedOnPage.get(target) === url) return loadOnce(url, target, failure, true);
    if (loadedOnPage.get(target) === url && startedAt === generation) {
        target.value = data;
        if (failure) failure.value = null;
    }
    return data;
}

export function loadedUrls(): string[] {
    return [...new Set(loadedOnPage.values())];
}

export function writeSucceeded(refreshed: Record<string, unknown>): void {
    generation += 1;
    responses.clear();
    fetching.clear();
    preloaded = new Map(Object.entries(refreshed));
    preloaded.forEach((data, refreshedUrl) => remember(refreshedUrl, data));
}

export function resetResponseCacheForTests(): void {
    responses.clear();
    fetching.clear();
    loadedOnPage.clear();
    preloaded = new Map();
    generation = 0;
}
