import { test, expect } from './support/test.js';
import { rowAction } from './support/rowActions.js';
import { expectAccessible } from './support/accessibility.js';
import { createEvent, createProduct, createCategory } from './support/api.js';
import { unique } from './support/unique.js';

test('product page', async ({ page, request }) => {
    const product = await createProduct(request);

    await page.goto(`/products/${product.id}`);
    await expect(page.getByRole('heading', { level: 1, name: product.name })).toBeVisible();

    await expectAccessible(page, 'product detail');
});

test('event page', async ({ page, request }) => {
    const event = await createEvent(request);

    await page.goto(`/events/${event.id}`);
    await expect(page.getByRole('heading', { level: 1, name: event.name })).toBeVisible();

    await expectAccessible(page, 'event detail');
});

test('product form and its category select', async ({ page, request }) => {
    const category = await createCategory(request, unique('Textile'));

    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau produit' });
    await expect(dialog).toBeVisible();
    await expectAccessible(page, 'product form');

    await dialog.getByRole('combobox', { name: 'Catégorie' }).click();
    await expect(page.getByRole('option', { name: category.name })).toBeVisible();
    await expectAccessible(page, 'product form category select');
});

test('order modal and its product combobox', async ({ page, request }) => {
    const product = await createProduct(request, { sellingPrice: 400 });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouvelle commande' });
    await expect(dialog).toBeVisible();
    await expectAccessible(page, 'order modal');

    await dialog.getByRole('combobox', { name: 'Produit' }).click();
    await expect(page.getByRole('option', { name: `${product.name} — 4,00 €` })).toBeVisible();
    await expectAccessible(page, 'order modal product combobox');
});

test('delete confirmation', async ({ page, request }) => {
    const product = await createProduct(request);

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await rowAction(page, product.name, 'Supprimer');
    await expect(page.getByRole('alertdialog')).toBeVisible();

    await expectAccessible(page, 'delete product confirmation');
});
