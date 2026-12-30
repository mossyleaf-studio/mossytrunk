import type { Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { fillDate } from './support/date.ts';
import { unique } from './support/unique.ts';
import { createProduct, createCategory, restock } from './support/api.ts';
import { choose } from './support/select.ts';
import { hasId, readJson } from './support/json.ts';

const region = (page: Page, name: string) => page.getByRole('region', { name, exact: true });

test('a restock and a new price saved from the header show on the product page', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400 });
    await restock(request, product, { quantity: 20, totalPaid: 1_000 });

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await page.getByRole('link', { name: product.name }).click();

    await expect(page.getByRole('heading', { level: 1, name: product.name })).toBeVisible();
    const movements = region(page, 'Ventes et mouvements');
    await expect(movements).toContainText('Achat');
    await expect(movements).toContainText('+20');

    await page.getByRole('button', { name: 'Réapprovisionner', exact: true }).click();
    const restocking = page.getByRole('dialog', { name: 'Réapprovisionner' });
    await restocking.getByRole('spinbutton', { name: 'Quantité reçue' }).fill('5');
    await restocking.getByRole('spinbutton', { name: 'Total payé' }).fill('15');
    await restocking.getByRole('button', { name: 'Ajouter au stock' }).click();
    await expect(region(page, 'Ce qui est vendu').getByRole('row', { name: /^Produit unique 25/ })).toBeVisible();
    await expect(movements).toContainText('+5');

    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    await page.getByRole('dialog', { name: 'Modifier le produit' }).getByLabel(/^Prix .+ principal$/).fill('5');
    await page.getByRole('dialog', { name: 'Modifier le produit' }).getByRole('button', { name: 'Enregistrer' }).click();

    const prices = region(page, 'Prix');
    await expect(prices.getByRole('button', { name: /^5,00.*Modifier le prix / })).toBeVisible();
    await prices.getByRole('button', { name: 'Historique des prix' }).click();
    const history = page.getByRole('dialog', { name: 'Historique des prix' });
    await expect(history.getByRole('listitem')).toHaveCount(2);
    await expect(history.getByRole('listitem').first()).toContainText('5,00');
    await expect(history.getByRole('listitem').first()).toContainText('+1,00');
});

test('fix an imported selling price and date it, then record the price it had before', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Import'), sellingPrice: 99_900 });

    await page.goto(`/products/${product.id}`);
    const prices = region(page, 'Prix');
    await prices.getByRole('button', { name: 'Historique des prix' }).click();
    const history = page.getByRole('dialog', { name: 'Historique des prix' });
    await history.getByRole('button', { name: /^Modifier le prix du/ }).click();
    await history.getByLabel('Prix', { exact: true }).fill('4,50');
    await fillDate(history.getByRole('group', { name: 'Depuis le' }), '2026-09-01');
    await history.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(history.getByRole('listitem')).toHaveCount(1);
    await expect(history.getByRole('listitem').first()).toContainText('4,50');
    await expect(history.getByRole('listitem').first()).toContainText('1er sept. 2026');

    await history.getByRole('button', { name: 'Ajouter un prix passé' }).click();
    await history.getByLabel('Prix', { exact: true }).fill('4');
    await fillDate(history.getByRole('group', { name: 'Depuis le' }), '2026-07-01');
    await history.getByRole('button', { name: 'Ajouter le prix' }).click();

    await expect(history.getByRole('listitem')).toHaveCount(2);
    await expect(history.getByRole('listitem').first()).toContainText('+0,50');
    await history.getByRole('button', { name: 'Fermer', exact: true }).click();
    await expect(prices.getByRole('button', { name: /^4,50.*Modifier le prix / })).toBeVisible();
});

test('a price set on another channel is its own and leaves the main price alone', async ({ page, request }) => {
    const channel = unique('Boutique');
    expect((await request.post('/api/sales-channels', { data: { name: channel, kind: 'online' } })).status()).toBe(201);
    const product = await createProduct(request, { name: unique('Affiche'), sellingPrice: 400 });

    await page.goto(`/products/${product.id}`);
    const prices = region(page, 'Prix');
    const other = prices.getByRole('row', { name: new RegExp(channel) });
    await expect(other).not.toContainText('prix propre');
    await other.getByRole('button', { name: new RegExp(`Modifier le prix ${channel}$`) }).click();
    const edit = page.getByRole('dialog', { name: `Prix sur ${channel}` });
    await edit.getByRole('switch', { name: /^Suivre le prix / }).click();
    await edit.getByLabel('Prix', { exact: true }).fill('6');
    await edit.getByRole('button', { name: /^Enregistrer/ }).click();

    await expect(other).toContainText('6,00');
    await expect(other).toContainText('prix propre');
    await expect(prices.getByRole('row', { name: /\(principal\)/ })).toContainText('4,00');
});

test('a product without a design is attached to an existing one', async ({ page, request }) => {
    const name = unique('Renard');
    const response = await request.post('/api/designs', { data: { name, collectionId: null, notes: '' } });
    const { id } = await readJson(response, hasId);
    const product = await createProduct(request, { name: unique('Original') });

    await page.goto(`/products/${product.id}`);
    const design = region(page, 'Design');
    await design.getByRole('button', { name: 'Rattacher à un design' }).click();
    await choose(page, design.getByRole('combobox', { name: 'Design' }), name);
    await design.getByRole('button', { name: 'Rattacher', exact: true }).click();

    await expect(page).toHaveURL(`/designs/${id}`);
    await page.goto(`/products/${product.id}`);
    await expect(design.getByRole('link', { name: new RegExp(name) })).toHaveAttribute('href', `/designs/${id}`);
});

test('an existing product gets its design, then a new rendition becomes a new product', async ({ page, request }) => {
    const card = await createCategory(request, unique('Carte'), { usualPrices: { '': 300 } });
    const product = await createProduct(request, { name: unique('Héron'), sellingPrice: 450 });

    await page.goto(`/products/${product.id}`);
    const design = page.getByRole('region', { name: 'Design' });
    await design.getByRole('button', { name: 'Créer son design' }).click();
    await design.getByRole('button', { name: 'Créer le design' }).click();

    await expect(page).toHaveURL(/\/designs\/[0-9A-Z]{26}$/);
    const designUrl = new URL(page.url()).pathname;
    await expect(page.getByRole('heading', { level: 1, name: product.name })).toBeVisible();
    await page.goto(`/products/${product.id}`);
    await expect(page.getByRole('region', { name: 'Design' }).getByRole('link')).toHaveAttribute('href', designUrl);
    await page.goto(designUrl);
    await expect(page.getByRole('article', { name: product.category.name }).getByRole('link', { name: 'Voir le produit' })).toBeVisible();

    await page.getByRole('button', { name: card.name }).click();
    const rendition = page.getByRole('article', { name: card.name });
    await page.getByRole('button', { name: 'Créer les nouveaux produits' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Créer 1 produit' }).click();

    await expect(page.getByTestId('toast').last()).toContainText('1 produit créé');
    await rendition.getByRole('link', { name: 'Voir le produit' }).click();
    await expect(page.getByRole('region', { name: 'Design' })).toContainText(product.name);
});
