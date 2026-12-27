import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { createEvent, createProduct, placeOrder } from './support/api.ts';
import { present, readJson, isNumber, listOf, shaped, type Guard } from './support/json.ts';
import { choose } from './support/select.ts';
import { unique } from './support/unique.ts';

test('dashboard shows the results of a year, month by month', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: '2035-03-10' });
    const print = await createProduct(request, { name: unique('Print'), sellingPrice: 1_000, buyingPrice: 250 });
    await request.post(`/api/events/${event.id}/expenses`, { data: { label: 'Stand', amount: 2_000 } });
    const response = await request.post('/api/orders', {
        data: { placedAt: '2035-03-10T14:00', lines: [{ productId: print.id, variant: null, quantity: 10 }] },
    });
    expect(response.status()).toBe(201);

    await page.goto('/');
    await expect(page).toHaveURL(/\/dashboard$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Carnet de bord' })).toBeVisible();
    await choose(page, page.getByRole('combobox', { name: 'Année' }), '2035');

    await expect(page.getByTestId('year-result')).toHaveText(/42,20/);
    const march = page.getByRole('row').filter({ hasText: /^mars/ });
    await expect(march).toContainText('100,00');
    await expect(march).toContainText('12,80');
    await expect(page.getByRole('listitem', { name: /mars : résultat 42,20/ })).toBeVisible();
});

type Months = { months: { month: number; result: number }[] };
const isMonths: Guard<Months> = shaped<Months>({ months: listOf(shaped<Months['months'][number]>({ month: isNumber, result: isNumber })) });

const TRACK = 160;

async function twoYears(request: APIRequestContext) {
    const print = await createProduct(request, { name: unique('Print'), sellingPrice: 1_000 });
    const sell = async (day: string, quantity: number) => {
        await createEvent(request, { startDate: day });
        await placeOrder(request, `${day}T10:00`, [{ product: print, quantity }]);
    };
    const spend = async (day: string, amount: number) => {
        const event = await createEvent(request, { startDate: day });
        expect((await request.post(`/api/events/${event.id}/expenses`, { data: { label: 'Stand', amount } })).status()).toBe(201);
    };
    await sell('2034-03-10', 10);
    await spend('2034-04-10', 2_000);
    await sell('2034-05-10', 12);
    await spend('2034-06-10', 2_000);
    await spend('2035-03-10', 5_000);
    await sell('2035-04-10', 8);
    await sell('2035-07-10', 4);
}

async function atRest(request: APIRequestContext, year: number) {
    const { months } = await readJson(await request.get(`/api/dashboard?year=${year}`), isMonths);
    const first = months.findIndex((month) => month.result !== 0);
    const shown = months.slice(first, months.findLastIndex((month) => month.result !== 0) + 1);
    const max = Math.max(0, ...shown.map((month) => month.result));
    const span = max - Math.min(0, ...shown.map((month) => month.result));
    const size = (result: number) => (result > 0 ? Math.round(Math.max(3, (result / span) * TRACK)) : 0);
    return shown.map(({ result }) => ({ zero: Math.round((max / span) * TRACK), gain: size(result), loss: size(-result), gap: result === 0 ? null : 4 }));
}

const drawn = (figure: Locator) => figure.getByRole('listitem').evaluateAll((slots) => slots.map((slot) => {
    const box = (selector: string) => slot.querySelector(selector)?.getBoundingClientRect();
    const track = box('.monthly-chart__track');
    const zero = box('.monthly-chart__zero');
    if (!track || !zero) throw new Error('The month has no track or zero line');
    const [gain = 0, loss = 0] = [...slot.querySelectorAll('.monthly-chart__bar')].map((bar) => {
        const inside = bar.parentElement?.getBoundingClientRect();
        const outside = bar.getBoundingClientRect();
        return inside ? Math.max(0, Math.min(inside.bottom, outside.bottom) - Math.max(inside.top, outside.top)) : 0;
    });
    const amount = box('.monthly-chart__value');
    const gap = amount ? (slot.querySelector('.monthly-chart__value--gain') ? zero.top - gain - amount.bottom : amount.top - zero.top - loss) : null;
    return { zero: Math.round(zero.top - track.top), gain: Math.round(gain), loss: Math.round(loss), gap: gap === null ? null : Math.round(gap) };
}));

const motions = (figure: Locator) => figure.evaluate((element) => element.getAnimations({ subtree: true }).filter((animation) => !(animation instanceof CSSTransition && animation.transitionProperty.startsWith('background'))).length);

const finish = (figure: Locator) => figure.evaluate((element) => element.getAnimations({ subtree: true }).forEach((animation) => animation.finish()));

async function showYear(page: Page, year: number) {
    await choose(page, page.getByRole('combobox', { name: 'Année' }), String(year));
    await expect(page.getByRole('region', { name: `Résultat ${year}` })).toBeVisible();
}

test('the monthly bars move from one year to the other, and the last year chosen wins', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await twoYears(request);
    const [before, after] = [await atRest(request, 2034), await atRest(request, 2035)];
    await page.goto('/dashboard');
    const figure = page.getByRole('figure', { name: 'Résultat par mois' });
    await expect(figure).toBeVisible();
    expect(await motions(figure)).toBe(0);
    await showYear(page, 2034);
    await finish(figure);
    expect(await drawn(figure)).toEqual(before);

    await page.addStyleTag({ content: ':root { --duration-280: 20s; --delay-20: 4s; }' });
    await showYear(page, 2035);
    await figure.evaluate((element) => element.getAnimations({ subtree: true }).forEach((animation) => {
        animation.pause();
        animation.currentTime = 7_000;
    }));
    const midway = await drawn(figure);
    const march = present(midway[0], 'March midway');
    expect(march.zero).not.toBe(present(before[0], 'March before').zero);
    expect(march.zero).not.toBe(present(after[0], 'March after').zero);
    expect(march.gain).toBeGreaterThan(0);
    expect(march.gain).toBeLessThan(present(before[0], 'March before').gain);
    expect(present(midway[4], 'July midway').gain).toBeLessThan(present(after[4], 'July after').gain);
    for (const month of midway) {
        expect(month.gain).toBeLessThanOrEqual(month.zero);
        expect(month.loss).toBeLessThanOrEqual(TRACK - month.zero);
    }

    await showYear(page, 2034);
    const interrupted = await drawn(figure);
    expect(present(interrupted[0], 'March when interrupted').gain).toBeCloseTo(march.gain, -1);
    expect([present(interrupted[2], 'May when interrupted').gap, present(interrupted[3], 'June when interrupted').gap]).toEqual([4, 4]);
    await showYear(page, 2035);
    await showYear(page, 2034);
    await finish(figure);
    expect(await drawn(figure)).toEqual(before);
    await showYear(page, 2035);
    await finish(figure);
    expect(await drawn(figure)).toEqual(after);
});

test('with reduced motion another year shows at once', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await twoYears(request);
    await page.goto('/dashboard');
    const figure = page.getByRole('figure', { name: 'Résultat par mois' });
    for (const year of [2034, 2035]) {
        await showYear(page, year);
        expect(await motions(figure)).toBe(0);
        expect(await drawn(figure)).toEqual(await atRest(request, year));
    }
});
