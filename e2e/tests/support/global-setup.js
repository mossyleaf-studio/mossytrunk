import fs from 'node:fs';
import { chromium } from '@playwright/test';
import { LANE_SESSIONS, sessionOfLane, signIn, urlOfLane } from './account.js';

export default async function globalSetup(config) {
    fs.rmSync(LANE_SESSIONS, { recursive: true, force: true });
    fs.mkdirSync(LANE_SESSIONS, { recursive: true });
    const browser = await chromium.launch();
    const lanes = Array.from({ length: config.workers }, (_, index) => index + 1);
    await Promise.all(lanes.map((lane) => prepareLane(browser, config, lane)));
    await browser.close();
}

async function prepareLane(browser, config, lane) {
    await fetch(`${urlOfLane(lane)}/login`, { redirect: 'manual' });
    const page = await browser.newPage({ baseURL: urlOfLane(lane), locale: config.projects[0].use.locale });
    await signIn(page);
    await page.context().storageState({ path: sessionOfLane(lane) });
    const baseline = await page.request.post('/_e2e/baseline', { maxRedirects: 0 });
    if (baseline.status() !== 204) {
        throw new Error(`Saving the baseline of lane ${lane} answered ${baseline.status()}`);
    }
    await page.close();
}
