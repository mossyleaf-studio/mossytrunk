import { request, send } from './http.js';

const MAX_RESPONSES = 50;
const responses = new Map();
const fetching = new Map();
const loadedOnPage = new Map();
let generation = 0;
let preloaded = new Map();

document.addEventListener('turbo:visit', () => {
    loadedOnPage.clear();
    preloaded = new Map();
});

function remember(url, data) {
    responses.delete(url);
    responses.set(url, data);
    if (responses.size > MAX_RESPONSES) responses.delete(responses.keys().next().value);
}

function takePreloaded(url) {
    const element = document.getElementById('app-preload');
    if (element) {
        preloaded = new Map(Object.entries(JSON.parse(element.textContent)));
        element.remove();
    }
    if (!preloaded.has(url)) return { found: false };
    const data = preloaded.get(url);
    preloaded.delete(url);
    return { found: true, data };
}

function fresh(url, quietly) {
    if (!fetching.has(url)) {
        const startedAt = generation;
        const pending = (quietly ? send('GET', url) : request('GET', url))
            .then((data) => {
                if (startedAt === generation) remember(url, data);
                return data;
            })
            .finally(() => {
                if (fetching.get(url) === pending) fetching.delete(url);
            });
        fetching.set(url, pending);
    }
    return fetching.get(url);
}

export async function load(url, target) {
    loadedOnPage.set(target, url);
    const preload = takePreloaded(url);
    if (preload.found) {
        remember(url, preload.data);
        target.value = preload.data;
        return preload.data;
    }
    const cached = responses.has(url);
    if (cached) target.value = responses.get(url);
    const startedAt = generation;
    const data = await fresh(url, cached);
    if (loadedOnPage.get(target) === url && startedAt === generation) target.value = data;
    return data;
}

export function loadedUrls() {
    return [...new Set(loadedOnPage.values())];
}

export function writeSucceeded(refreshed) {
    generation += 1;
    responses.clear();
    fetching.clear();
    preloaded = new Map(Object.entries(refreshed));
    preloaded.forEach((data, refreshedUrl) => remember(refreshedUrl, data));
}
