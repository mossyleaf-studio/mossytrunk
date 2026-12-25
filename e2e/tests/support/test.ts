import { present } from './json.ts';
import { test as base, expect } from '@playwright/test';
import { sessionOfLane, urlOfLane } from './account.ts';
import { watchFocus } from './focus.ts';
import { watchToasts } from './toast.ts';

type TestFixtures = { baselineDatabase: void };
type LaneFixtures = { laneURL: string; laneSession: string };

export const test = base.extend<TestFixtures, LaneFixtures>({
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
        const request = await playwright.request.newContext({ baseURL: present(baseURL, 'the URL of the lane'), storageState: present(storageState, 'the session of the lane'), extraHTTPHeaders: { 'Accept-Language': present(locale, 'the locale of the run') } });
        await use(request);
        await request.dispose();
    },
});

export { expect };
