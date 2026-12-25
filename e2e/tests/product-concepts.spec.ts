import { boxOf } from './support/box.ts';
import { present } from './support/json.ts';
import type { APIRequestContext, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { createCategory, createProduct, restock } from './support/api.ts';
import { expectAccessible } from './support/accessibility.ts';
import { expectCleanLayout } from './support/layout.ts';
import { unique } from './support/unique.ts';

const switchOn = async (request: APIRequestContext) => expect((await request.put('/api/me/product-page', { data: { newProductPage: true } })).status()).toBe(204);

const card = (page: Page, name: string) => page.getByRole('region', { name, exact: true });

async function createFormatProduct(request: APIRequestContext) {
    const category = await createCategory(request, unique('Print'), { variants: ['A5', 'A4'] });
    const product = await createProduct(request, { name: unique('Renard'), category, variants: ['A5', 'A4'], sellingPrice: 900 });
    await restock(request, product, { variant: 'A5', quantity: 20, totalPaid: 2000 });
    return product;
}

test('the settings switch the product page over and back, and keep the choice', async ({ page, request }) => {
    const product = await createProduct(request);
    const toggle = page.getByRole('switch', { name: 'Nouvelle page produit' });
    const saved = page.getByTestId('toast').getByText('Affichage enregistré.');

    await page.goto(`/products/${product.id}`);
    await expect(card(page, 'Réserve')).toBeVisible();

    await page.goto('/settings');
    await expect(toggle).not.toBeChecked();
    await toggle.press('Space');
    await expect(saved).toBeVisible();
    await expect(toggle).toBeFocused();
    await page.getByRole('link', { name: 'Produits', exact: true }).click();
    await expect(page).toHaveURL('/products');
    await page.goBack();
    await expect(toggle).toBeChecked();
    await page.reload();
    await expect(toggle).toBeChecked();

    await page.goto(`/products/${product.id}`);
    await expect(card(page, 'Ce qui est vendu')).toBeVisible();
    await expect(card(page, 'Réserve')).toHaveCount(0);

    await page.goto('/settings');
    await toggle.click();
    await expect(saved).toBeVisible();
    await page.goto(`/products/${product.id}`);
    await expect(card(page, 'Réserve')).toBeVisible();
    await expect(card(page, 'Ce qui est vendu')).toHaveCount(0);
});

test('a product in formats shows each one with its stock, its lots and its prices', async ({ page, request }) => {
    const product = await createFormatProduct(request);
    await switchOn(request);

    await page.goto(`/products/${product.id}`);
    await expect(card(page, 'À surveiller')).toContainText('Stock bas : A4');
    const sold = card(page, 'Ce qui est vendu');
    await expect(sold).toContainText('20 en réserve');
    await expect(sold.getByRole('row', { name: /^A5 20/ })).toBeVisible();
    await expect(sold.getByRole('row', { name: /^A4 bas 0/ })).toBeVisible();
    await expect(card(page, 'Coût et marge')).toContainText('Marge A5');
    await expect(card(page, 'Coût et marge')).toContainText('8,00');
    await expectAccessible(page, 'product detail by concept');

    await sold.getByRole('button', { name: 'Détail du stock — A5' }).click();
    const stock = page.getByRole('dialog', { name: 'Stock de A5' });
    await expect(stock).toBeFocused();
    await expect(stock.getByRole('row')).toHaveCount(2);
    await expect(stock).toContainText('20 en réserve');
    await expectAccessible(page, 'product stock pop-in');
    await stock.getByRole('button', { name: 'Réapprovisionner' }).click();
    const restocking = page.getByRole('dialog', { name: 'Réapprovisionner' });
    await expect(restocking.getByRole('combobox', { name: 'Variante' })).toHaveText('A5');
    await restocking.getByLabel('Total payé').fill('1');
    await restocking.getByRole('button', { name: 'Ajouter au stock' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('ajoutée au stock');
    await expect(stock.getByRole('row')).toHaveCount(3);
    await expect(stock).toContainText('21 en réserve');
    await stock.getByRole('button', { name: 'Fermer' }).click();

    const prices = card(page, 'Prix');
    await prices.getByRole('button', { name: /^9,00.*Modifier le prix .+ — A5$/ }).click();
    const edit = page.getByRole('dialog', { name: /^Prix sur / });
    await edit.getByLabel('Prix', { exact: true }).fill('12');
    await edit.getByRole('button', { name: /^Enregistrer/ }).click();
    await expect(prices.getByRole('button', { name: /^12,00.*Modifier le prix .+ — A5$/ })).toBeVisible();

    const history = page.getByRole('dialog', { name: 'Historique des prix' });
    await prices.getByRole('button', { name: 'Historique des prix — A5' }).click();
    await history.getByRole('button', { name: 'Ajouter un prix passé' }).click();
    await page.keyboard.press('Escape');
    await expect(history).toHaveCount(0);
    await prices.getByRole('button', { name: 'Historique des prix — A5' }).click();
    await history.getByRole('button', { name: 'Ajouter un prix passé' }).click();
    await history.getByLabel('Prix', { exact: true }).fill('4,5');
    await page.keyboard.press('Escape');
    const discard = page.getByRole('alertdialog', { name: 'Abandonner la saisie ?' });
    await discard.getByRole('button', { name: 'Abandonner la saisie' }).click();
    await expect(history).toHaveCount(0);
    await prices.getByRole('button', { name: 'Historique des prix — A5' }).click();
    await expect(history.getByRole('listitem')).toHaveCount(2);
    await expect(history.getByRole('listitem').first()).toContainText('12,00');
    await history.getByRole('button', { name: /^Supprimer le prix du / }).first().click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le prix' }).click();
    await expect(history.getByRole('listitem')).toHaveCount(1);
});

test('a unique product never bought shows one line and no margin, and its movements ten at a time', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Original') });
    for (let index = 0; index < 11; index += 1) {
        await restock(request, product, { quantity: 1, totalPaid: 0 });
    }
    await switchOn(request);

    await page.goto(`/products/${product.id}`);
    await expect(card(page, 'À surveiller')).toContainText('Coût inconnu');
    await expect(card(page, 'Ce qui est vendu').getByRole('row')).toHaveCount(2);
    await expect(card(page, 'Coût et marge')).toContainText('Jamais acheté');
    await expect(card(page, 'Coût et marge')).not.toContainText('Marge ');
    await expect(card(page, 'Coût et marge')).not.toContainText('Revenu potentiel');
    await expect(card(page, 'Prix').getByRole('button', { name: 'Historique des prix' })).toBeVisible();

    const movements = card(page, 'Ventes et mouvements');
    await expect(movements).toContainText('pas encore vendu');
    await expect(movements.getByRole('row')).toHaveCount(11);
    await expect(movements).toContainText('1–10 sur 11');
    await expect(movements.getByRole('combobox')).toHaveCount(0);
    await movements.getByRole('button', { name: 'Page suivante' }).click();
    await expect(movements.getByRole('row')).toHaveCount(2);
});

test('a supply shows only its stock, its cost and its movements', async ({ page, request }) => {
    const supply = await createProduct(request, { name: unique('Enveloppes'), kind: 'supply', sellingPrice: 0 });
    await restock(request, supply, { quantity: 100, totalPaid: 1200 });
    await switchOn(request);

    await page.goto(`/products/${supply.id}`);
    await expect(page.getByText('Fourniture', { exact: true })).toBeVisible();
    await expect(card(page, 'En réserve').getByRole('row', { name: new RegExp(`^${supply.displayName} 100`) })).toBeVisible();
    await expect(card(page, 'Coût')).toContainText('0,12');
    await expect(card(page, 'Mouvements')).toBeVisible();
    for (const absent of ['À surveiller', 'Prix', 'Design']) {
        await expect(card(page, absent)).toHaveCount(0);
    }
});

test('on a phone the sections follow each other in one column, without sideways scrolling', async ({ page, request }) => {
    const product = await createFormatProduct(request);
    for (const name of ['Boutique Etsy', 'Site web']) {
        expect((await request.post('/api/sales-channels', { data: { name, kind: 'online' } })).status()).toBe(201);
    }
    await switchOn(request);

    await expectCleanLayout(page, `/products/${product.id}`);

    await page.setViewportSize({ width: 390, height: 844 });
    const prices = card(page, 'Prix');
    const frame = present(await boxOf(prices), 'the box of the prices');
    const table = present(await boxOf(prices.getByRole('table')), 'the box of the price table');
    expect(table.x + table.width).toBeLessThanOrEqual(frame.x + frame.width);
    const tops = [];
    for (const name of ['À surveiller', 'Ce qui est vendu', 'Prix', 'Coût et marge', 'Ventes et mouvements', 'Design']) {
        tops.push(present(await boxOf(card(page, name)), `the box of the card ${name}`).y);
    }
    expect(tops).toEqual([...tops].sort((a, b) => a - b));
});

test('the sold and price cards only scroll sideways when their table does not fit', async ({ page, request }) => {
    const products = [await createFormatProduct(request), await createProduct(request, { name: unique('Original') })];
    await switchOn(request);

    for (const product of products) {
        await page.goto(`/products/${product.id}`);
        for (const width of [1440, 1280, 1024, 390]) {
            await page.setViewportSize({ width, height: 844 });
            for (const name of ['Ce qui est vendu', 'Prix']) {
                const scroller = card(page, name).locator('.data-table__scroll');
                await expect.poll(() => scroller.evaluate((node) => node.scrollWidth - node.clientWidth), { message: `${name} of ${product.displayName} at ${width}` }).toBe(0);
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
        }
    }
});
