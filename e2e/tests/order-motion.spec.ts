import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { createEvent, createProduct, placeOrder } from './support/api.ts';
import { unique } from './support/unique.ts';
import { fillDate } from './support/date.ts';
import { choose } from './support/select.ts';

async function openOrders(page: Page, request: APIRequestContext, count: number, motion: 'reduce' | 'no-preference' = 'no-preference') {
    await page.emulateMedia({ reducedMotion: motion });
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    for (let minute = 0; minute < count; minute += 1) {
        await placeOrder(request, `${event.startDate}T10:${String(minute).padStart(2, '0')}`, [{ product: sticker }]);
    }
    await page.goto(`/orders?event=${event.id}`);
    const rows = page.locator('.order-list__row');
    await expect(rows).toHaveCount(count);
    return { event, sticker, rows, bar: page.locator('.selection-bar') };
}

const movingIn = (list: Locator) => list.evaluateAll((elements) => elements.flatMap((element) => element.getAnimations()).filter((animation) => !(animation instanceof CSSTransition && animation.transitionProperty.startsWith('background'))).length);

const tick = (rows: Locator, at: number) => rows.nth(at).getByRole('checkbox').click();

async function deleteTicked(page: Page) {
    await page.getByRole('button', { name: 'Supprimer les commandes' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: /^Supprimer/ }).click();
}

test('deleted rows fade out ticked and out of reach, the bar leaves with its last text, then the others close the gap', async ({ page, request }) => {
    const { rows, bar } = await openOrders(page, request, 3);
    expect(await movingIn(rows)).toBe(0);
    await tick(rows, 0);
    await page.addStyleTag({ content: ':root { --duration-120: 2s; --duration-140: 2s; --duration-240: 2s; }' });

    await deleteTicked(page);

    const leaving = page.locator('.order-list__row-leave-active');
    await expect(leaving).toHaveCount(1);
    await expect(leaving).toHaveAttribute('inert');
    await expect(leaving.locator('[role="checkbox"]')).toHaveAttribute('aria-checked', 'true');
    await expect(bar).toHaveAttribute('inert');
    await expect(bar).toContainText('1 commande sélectionnée');
    expect(await page.evaluate(() => document.activeElement?.closest('[inert]') ?? document.activeElement === document.body)).toBeFalsy();

    await expect(leaving).toHaveCount(0);
    await expect(rows.nth(0)).toHaveAttribute('data-sliding');
    await expect(bar).toHaveCount(0);
    await expect(rows).toHaveCount(2);
});

test('a box ticked while the bar leaves brings back the same bar, usable', async ({ page, request }) => {
    const { rows, bar } = await openOrders(page, request, 2);
    await tick(rows, 0);
    await page.addStyleTag({ content: ':root { --duration-140: 3s; }' });

    await bar.getByRole('button', { name: 'Désélectionner' }).click();
    await expect(bar).toHaveAttribute('inert');
    await expect(bar).toContainText('1 commande sélectionnée');
    await tick(rows, 1);
    await tick(rows, 0);

    await expect(bar).toHaveCount(1);
    await expect(bar).not.toHaveAttribute('inert');
    await expect(bar).toContainText('2 commandes sélectionnées');
});

test('a search moves nothing, and the last orders fade before the empty message', async ({ page, request }) => {
    const { rows } = await openOrders(page, request, 2);
    await page.getByLabel('Rechercher une commande').fill('introuvable');
    await expect(rows).toHaveCount(0);
    await page.getByLabel('Rechercher une commande').fill('');
    await expect(rows).toHaveCount(2);
    expect(await movingIn(rows)).toBe(0);

    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).click();
    await page.addStyleTag({ content: ':root { --duration-120: 2s; }' });
    await deleteTicked(page);
    await expect(page.locator('.order-list__row-leave-active')).toHaveCount(3);
    await expect(rows).toHaveCount(0);
    await expect(page.getByText('Aucune commande', { exact: false }).first()).toBeVisible();
});

test('a saved order fades in while the rows below slide', async ({ page, request }) => {
    const { event, sticker, rows } = await openOrders(page, request, 2);
    await page.addStyleTag({ content: ':root { --duration-240: 3s; }' });
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande' }).locator('form');
    await fillDate(form.getByRole('group', { name: 'Date', exact: true }), `${event.startDate}T12:00`);
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${sticker.name} — 4,00 €`);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await form.getByRole('button', { name: 'Enregistrer la commande' }).click();

    await expect(page.locator('.order-list__entering')).toHaveCount(1);
    await expect(page.locator('.order-list__row[data-sliding]')).toHaveCount(2);
    await expect(rows).toHaveCount(3);
});

test('with reduced motion rows and bar go at once', async ({ page, request }) => {
    const { rows, bar } = await openOrders(page, request, 2, 'reduce');
    await tick(rows, 0);
    await deleteTicked(page);
    await expect(rows).toHaveCount(1);
    await expect(bar).toHaveCount(0);
    expect(await movingIn(rows)).toBe(0);

    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).click();
    await deleteTicked(page);
    await expect(rows).toHaveCount(0);
    expect(await page.evaluate(() => document.activeElement === document.body)).toBe(false);
});

test('the bar leaves without scrolling the page, by ✕ or by a deletion, and focus stays in view', async ({ page, request }) => {
    const { rows, bar } = await openOrders(page, request, 20);
    const where = () => page.evaluate(() => window.scrollY);
    const focusInView = () => page.evaluate(() => {
        const box = document.activeElement === document.body ? undefined : document.activeElement?.getBoundingClientRect();
        return box !== undefined && box.top >= 0 && box.bottom <= window.innerHeight;
    });
    const expectStayed = async () => {
        await expect(bar).toHaveCount(0);
        expect(await where()).toBe(0);
        expect(await focusInView()).toBe(true);
    };

    await tick(rows, 0);
    await bar.getByRole('button', { name: 'Désélectionner' }).click();
    await expectStayed();

    await tick(rows, 0);
    await deleteTicked(page);
    await expect(rows).toHaveCount(19);
    await expectStayed();
});
