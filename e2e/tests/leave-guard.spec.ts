import { hasId, readJson } from './support/json.ts';
import type { Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { fillDate } from './support/date.ts';
import { unique } from './support/unique.ts';
import { createCategory } from './support/api.ts';

const DISCARD = 'Abandonner la saisie ?';

declare global {
    interface Window {
        __sameDocument?: boolean;
    }
}

async function openDirtyOrderForm(page: Page) {
    await page.goto('/products');
    await page.evaluate(() => { window.__sameDocument = true; });
    const nav = page.getByRole('navigation', { name: 'Navigation principale' });
    await nav.getByRole('link', { name: 'Commandes', exact: true }).click();
    await expect(page).toHaveURL(/\/orders$/);
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouvelle commande' });
    await fillDate(dialog.getByRole('group', { name: 'Date', exact: true }), '2099-12-31T10:00');
    return { dialog };
}

async function answer(page: Page, accept: boolean, trigger: () => Promise<unknown>) {
    const asked = new Promise<void>((resolve) => {
        page.once('dialog', async (dialog) => {
            expect(dialog.message()).toContain(DISCARD);
            await (accept ? dialog.accept() : dialog.dismiss());
            resolve();
        });
    });
    await trigger();
    await asked;
}

test('the back button asks before dropping a dirty order form, and refusing keeps the page and the form', async ({ page }) => {
    const { dialog } = await openDirtyOrderForm(page);

    await answer(page, false, () => page.goBack());
    await expect(page).toHaveURL(/\/orders$/);
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('group', { name: 'Date', exact: true }).getByRole('spinbutton').nth(2)).toHaveText('2099');

    await answer(page, true, () => page.goBack());
    await expect(page).toHaveURL(/\/products$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Produits' })).toBeVisible();
    expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});

test('a link click asks before dropping a dirty rendition form outside a modal, and refusing keeps the page and the form', async ({ page, request }) => {
    const category = await createCategory(request, unique('Carte'));
    const design = await readJson(await request.post('/api/designs', { data: { name: unique('Clairière'), collectionId: null, notes: '' } }), hasId);
    const declined = await request.post(`/api/designs/${design.id}/renditions`, { data: { categoryId: category.id } });
    expect(declined.status()).toBe(201);

    await page.goto(`/designs/${design.id}`);
    await page.evaluate(() => { window.__sameDocument = true; });
    const card = page.getByRole('article', { name: category.name });
    await card.getByRole('button', { name: /Modifier le produit/ }).click();
    const field = card.getByLabel('Nom du produit');
    await field.fill('Brouillon');
    const products = page.getByRole('navigation', { name: 'Navigation principale' }).getByRole('link', { name: 'Produits', exact: true });

    await answer(page, false, () => products.click());
    await expect(page).toHaveURL(new RegExp(`/designs/${design.id}$`));
    await expect(field).toHaveValue('Brouillon');

    await answer(page, true, () => products.click());
    await expect(page).toHaveURL(/\/products$/);
    expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});
