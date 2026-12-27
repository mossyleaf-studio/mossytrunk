import { readFileSync } from 'node:fs';
import { expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { checked, isText, listOf, recordOf } from './json.ts';

const known = checked(JSON.parse(readFileSync(new URL('./accessibility-known.json', import.meta.url), 'utf8')), recordOf(listOf(isText)), 'accessibility-known.json');

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const IMPACTS = ['serious', 'critical'];
const TARGETS_SHOWN = 5;

export const settle = async (page: Page) => {
    await page.waitForLoadState('load');
    await page.evaluate(async () => {
        const running = () => document.getAnimations().filter((animation) => animation.playState !== 'finished');
        while (running().length > 0) {
            await Promise.allSettled(running().map((animation) => animation.finished));
        }
    });
};

export async function expectAccessible(page: Page, scan: string) {
    await settle(page);
    const { violations } = await new AxeBuilder({ page }).setLegacyMode().withTags(TAGS).analyze();
    const found = violations.filter((violation) => IMPACTS.includes(violation.impact ?? ''));
    const allowed = known[scan] ?? [];
    const unexpected = found
        .filter((violation) => !allowed.includes(violation.id))
        .map((violation) => `${violation.id}: ${violation.help} (${violation.nodes.slice(0, TARGETS_SHOWN).map((node) => node.target.join(' ')).join(' | ')})`);
    const fixed = allowed
        .filter((id) => !found.some((violation) => violation.id === id))
        .map((id) => `${id} is no longer found on "${scan}": remove it from accessibility-known.json`);
    expect({ unexpected, fixed }, `accessibility of "${scan}"`).toEqual({ unexpected: [], fixed: [] });
}
