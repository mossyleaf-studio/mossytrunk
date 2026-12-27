import { ApiError, request, send } from './http.ts';
import { isFields } from './payloadGuards.ts';

const MAX_RESPONSES = 50;
const responses = new Map<string, unknown>();
const fetching = new Map<string, Promise<unknown>>();
const loadedOnPage = new Map<object, string>();
let generation = 0;
let writesStarted = 0;
let writesApplied = 0;
let preloaded = new Map<string, unknown>();

type Guard<T> = (data: unknown) => data is NonNullable<T>;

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
        const parsed: unknown = JSON.parse(element.textContent);
        preloaded = new Map(isFields(parsed) ? Object.entries(parsed) : []);
        element.remove();
    }
    if (!preloaded.has(url)) return { found: false };
    const data = preloaded.get(url);
    preloaded.delete(url);
    return { found: true, data };
}

function trusted(url: string, data: unknown, guard?: (data: unknown) => boolean): boolean {
    if (!guard || guard(data)) return true;
    responses.delete(url);
    return false;
}

function fresh(url: string, quietly: boolean, guard?: (data: unknown) => boolean): Promise<unknown> {
    if (!fetching.has(url)) {
        const startedAt = generation;
        const pending: Promise<unknown> = (quietly ? send<unknown>('GET', url) : request<unknown>('GET', url))
            .then((data) => {
                if (guard && !guard(data)) throw new ApiError('', 200, [], 'unknown');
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

function resume<T>(url: string, target: { value: T }, failure?: { value: Error | null }, guard?: Guard<T>): Promise<T> {
    if (!responses.has(url) || !trusted(url, responses.get(url), guard)) return load(url, target, failure, guard);
    target.value = responses.get(url) as T;
    if (failure) failure.value = null;
    return Promise.resolve(target.value);
}

export async function load<T>(url: string, target: { value: T }, failure?: { value: Error | null }, guard?: Guard<T>): Promise<T> {
    loadedOnPage.set(target, url);
    const preload = takePreloaded(url);
    if (preload.found && trusted(url, preload.data, guard)) {
        remember(url, preload.data);
        if (failure) failure.value = null;
        target.value = preload.data as T;
        return preload.data as T;
    }
    const cached = responses.has(url) && trusted(url, responses.get(url), guard);
    if (cached) {
        target.value = responses.get(url) as T;
        if (failure) failure.value = null;
    }
    const startedAt = generation;
    let data: T;
    try {
        data = (await fresh(url, cached, guard)) as T;
    } catch (error) {
        const current = loadedOnPage.get(target) === url;
        if (startedAt !== generation && current) return resume(url, target, failure, guard);
        if (!failure || cached) throw error;
        if (current) failure.value = error as Error;
        return target.value;
    }
    const current = loadedOnPage.get(target) === url;
    if (startedAt !== generation && current) return resume(url, target, failure, guard);
    if (current) {
        target.value = data;
        if (failure) failure.value = null;
    }
    return data;
}

export function loadedUrls(): string[] {
    return [...new Set(loadedOnPage.values())];
}

export const startWrite = (): number => ++writesStarted;

export function writeSucceeded(order: number, refreshed: Record<string, unknown>): void {
    if (order < writesApplied) return;
    writesApplied = order;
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
    writesStarted = 0;
    writesApplied = 0;
}
