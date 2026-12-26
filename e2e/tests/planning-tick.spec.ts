import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { hasId, readJson } from './support/json.ts';
import { unique } from './support/unique.ts';

const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Paris' }).format(new Date());
const inDays = (days: number) => new Date(Date.parse(today) + days * 86_400_000).toISOString().slice(0, 10);

async function plannedSteps(request: APIRequestContext) {
    const response = await request.post('/api/design-collections', { data: { name: unique('Sous-bois'), description: '' } });
    const { id } = await readJson(response, hasId);
    const steps = [{ label: 'Encrage', days: 1 }, { label: 'Vernis', days: 1 }];
    expect((await request.post(`/api/design-collections/${id}/release`, { data: { day: inDays(2), steps } })).status()).toBe(201);
}

async function openAgenda(page: Page, request: APIRequestContext, motion: 'reduce' | 'no-preference') {
    await page.emulateMedia({ reducedMotion: motion });
    await plannedSteps(request);
    await page.goto('/planning');
    const block = page.getByRole('region', { name: 'Cette semaine' });
    const row = (step: string) => block.getByRole('listitem').filter({ hasText: step });
    return { block, row, box: (step: string) => row(step).getByRole('checkbox', { name: step }) };
}

const movingIn = (row: Locator) => row.evaluate((element) => element.getAnimations({ subtree: true }).length);

test('a step ticked with the keyboard is crossed out, stays, then leaves and gives the focus to the next one', async ({ page, request }) => {
    const { block, row, box } = await openAgenda(page, request, 'no-preference');
    await expect(row('Vernis')).toBeVisible();
    expect(await movingIn(row('Encrage'))).toBe(0);

    await box('Encrage').focus();
    const ticked = Date.now();
    await page.keyboard.press('Space');
    await expect(box('Encrage')).toBeChecked();
    await expect(row('Encrage')).toHaveClass(/agenda-row--ticked/);
    await expect(box('Encrage')).toBeFocused();

    await expect(row('Encrage')).toHaveCount(0);
    expect(Date.now() - ticked).toBeGreaterThanOrEqual(650);
    await expect(box('Vernis')).toBeFocused();
    await expect(block.getByRole('heading')).toContainText('1');

    await page.keyboard.press('Space');
    await expect(block).toContainText('Rien à faire cette semaine.');
});

test('a step unticked before it leaves stays and is not done after a reload', async ({ page, request }) => {
    const { row, box } = await openAgenda(page, request, 'reduce');

    await box('Encrage').click();
    await box('Encrage').click();
    await box('Vernis').click();
    await expect(row('Vernis')).toHaveCount(0);
    await expect(box('Encrage')).not.toBeChecked();
    await page.reload();
    await expect(box('Encrage')).not.toBeChecked();
    await expect(row('Vernis')).toHaveCount(0);
    expect(await movingIn(row('Encrage'))).toBe(0);

});
