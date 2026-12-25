import { test as base, expect } from '@playwright/test';
import { sessionOfLane, urlOfLane } from './account.js';
import { watchFocus } from './focus.js';
import { watchToasts } from './toast.js';

export const test = base.extend({
    laneURL: [
        async ({}, use, workerInfo) => {
            await use(urlOfLane(workerInfo.parallelIndex + 1));
        },
        { scope: 'worker' },
    ],
    laneSession: [
        async ({}, use, workerInfo) => {
            await use(sessionOfLane(workerInfo.parallelIndex + 1));
        },
        { scope: 'worker' },
    ],
    context: async ({ context }, use) => {
        const focus = await watchFocus(context);
        await watchToasts(context);
        await use(context);
        await focus.expectKept();
    },
    baseURL: async ({ laneURL }, use) => use(laneURL),
    storageState: async ({ laneSession }, use) => use(laneSession),
    baselineDatabase: [
        async ({ playwright, laneURL, laneSession }, use) => {
            const api = await playwright.request.newContext({ baseURL: laneURL, storageState: laneSession });
            const response = await api.post('/_e2e/rollback', { maxRedirects: 0 });
            await api.dispose();
            if (response.status() !== 204) {
                throw new Error(`Rolling the database back answered ${response.status()}`);
            }
            await use();
        },
        { auto: true },
    ],
    request: async ({ playwright, baseURL, storageState, locale }, use) => {
        const request = await playwright.request.newContext({ baseURL, storageState, extraHTTPHeaders: { 'Accept-Language': locale } });
        await use(request);
        await request.dispose();
    },
});

export { expect };
