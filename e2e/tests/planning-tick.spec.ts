import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { hasId, readJson } from './support/json.ts';
import { unique } from './support/unique.ts';

const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Paris' }).format(new Date());
const inDays = (days: number) => new Date(Date.parse(today) + days * 86_400_000).toISOString().slice(0, 10);

async function plannedSteps(request: APIRequestContext, day = inDays(2), labels = ['Encrage', 'Vernis']) {
    const response = await request.post('/api/design-collections', { data: { name: unique('Sous-bois'), description: '' } });
    const { id } = await readJson(response, hasId);
    const steps = labels.map((label) => ({ label, days: 1 }));
    expect((await request.post(`/api/design-collections/${id}/release`, { data: { day, steps } })).status()).toBe(201);
}

async function openAgenda(page: Page, request: APIRequestContext, motion: 'reduce' | 'no-preference') {
    await page.emulateMedia({ reducedMotion: motion });
    const settings = await request.put('/api/planning-settings', { data: { steps: [], readyDaysBefore: 3, restDay: null } });
    expect(settings.status()).toBe(204);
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
    expect(await movingIn(row('Vernis'))).toBe(0);
    await expect(row('Vernis')).toHaveCount(0);
    await expect(box('Encrage')).not.toBeChecked();
    await page.reload();
    await expect(box('Encrage')).not.toBeChecked();
    await expect(row('Vernis')).toHaveCount(0);
    expect(await movingIn(row('Encrage'))).toBe(0);
});

test('a row is still ticked while it fades out', async ({ page, request }) => {
    await openAgenda(page, request, 'no-preference');
    await page.addStyleTag({ content: ':root { --duration-120: 3000ms; }' });
    const row = page.locator('.agenda-row', { hasText: 'Encrage' });

    await row.getByRole('checkbox').click();
    await expect(row).toHaveClass(/agenda-row-leave-active/);
    await expect(row).toHaveClass(/agenda-row--ticked/);
    await expect(row.locator('[role="checkbox"]')).toHaveAttribute('aria-checked', 'true');
});

test('the only row of « Plus tard » ticked with the keyboard gives the focus to the previous row', async ({ page, request }) => {
    await plannedSteps(request, inDays(40), ['Reliure']);
    const { box } = await openAgenda(page, request, 'no-preference');
    const later = page.getByRole('region', { name: 'Plus tard' });
    await later.getByRole('button', { name: 'Plus tard' }).click();

    await later.getByRole('checkbox', { name: 'Reliure' }).focus();
    await page.keyboard.press('Space');
    await expect(later).toHaveCount(0);
    await expect(box('Vernis')).toBeFocused();
});

test('a second row leaving during a slide makes no row jump', async ({ page, request }) => {
    await plannedSteps(request);
    await openAgenda(page, request, 'no-preference');
    await page.addStyleTag({ content: ':root { --duration-240: 2000ms; }' });
    const rows = page.locator('.agenda-row');
    await expect(rows).toHaveCount(4);
    await page.evaluate(() => {
        const tops = new Map<Element, number>();
        let jump = 0;
        let last = performance.now();
        const sample = (now: number) => {
            const frames = Math.max(1, (now - last) / 17);
            last = now;
            for (const row of document.querySelectorAll('.agenda-row')) {
                const top = row.getBoundingClientRect().top + window.scrollY;
                jump = Math.max(jump, Math.abs(top - (tops.get(row) ?? top)) / frames);
                tops.set(row, top);
            }
            document.body.dataset['jump'] = String(jump);
            requestAnimationFrame(sample);
        };
        requestAnimationFrame(sample);
    });

    await rows.nth(0).getByRole('checkbox').click();
    await rows.nth(1).getByRole('checkbox').click();
    await expect(rows).toHaveCount(2);
    await expect.poll(() => rows.evaluateAll((left) => left.flatMap((row) => row.getAnimations()).length)).toBe(0);
    expect(Number(await page.locator('body').getAttribute('data-jump'))).toBeLessThan(20);
});
