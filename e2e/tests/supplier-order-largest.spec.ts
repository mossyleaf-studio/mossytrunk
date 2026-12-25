import { present, hasId, listOf, shaped, readJson } from './support/json.ts';
import type { Locator } from '@playwright/test';
import type { Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { choose } from './support/select.ts';
import { unique } from './support/unique.ts';
import { createCategory, createProduct } from './support/api.ts';

test('the largest quantity and price are read in full in the supplier order form', async ({ page, request }) => {
    const category = await createCategory(request);
    const product = await createProduct(request, { name: unique('Print'), category });
    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Devise' }), 'Dollar ($)');
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.displayName);
    const picker = form.getByRole('spinbutton', { name: 'Quantité commandée' });
    await picker.fill('1000000');
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await picker.fill('1000000');
    const fields = [
        form.getByRole('spinbutton', { name: `Quantité de ${product.displayName}` }),
        form.getByLabel(`Prix total de ${product.displayName}`, { exact: true }).getByRole('spinbutton'),
        form.getByLabel('Frais de livraison'),
        form.getByLabel('Remise globale'),
    ];
    for (const field of fields.slice(1)) {
        await field.fill('21474836,47');
        await field.press('Tab');
    }
    await form.getByRole('checkbox', { name: `Sélectionner ${product.displayName}` }).click();
    await form.getByRole('button', { name: 'Nouveau groupe' }).click();
    const group = form.getByLabel('Prix du groupe', { exact: true }).getByRole('spinbutton');
    await group.fill('21474836,47');
    await group.press('Tab');

    await expectReadInFull(page, [picker, group, ...fields]);

    await form.getByText('Toute une catégorie').click();
    await choose(page, form.getByRole('combobox', { name: 'Catégorie' }), category.name);
    const each = form.getByRole('spinbutton', { name: 'Quantité par article' });
    await each.fill('1000000');
    await expectReadInFull(page, [each]);
});

test('the largest received quantity and paid amount are read in full', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Print') });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), hasId);
    const { id } = await readJson(await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', currency: 'USD', lines: [{ productId: product.id, variant: null, quantity: 1_000_000, totalPrice: 2_147_483_647 }] } }), hasId);
    const [first] = (await readJson(await request.get(`/api/supplier-orders/${id}`), shaped<{ lines: { id: string }[] }>({ lines: listOf(hasId) }))).lines;
    const line = present(first, 'the line of the order');
    await request.post(`/api/supplier-orders/${id}/reception`, { data: { lines: [{ lineId: line.id, received: 1_000_000 }] } });

    await page.goto(`/supplier-orders/${id}`);
    await page.getByRole('button', { name: 'Modifier' }).click();
    const form = page.getByRole('dialog', { name: 'Modifier la commande fournisseur' });
    await form.getByRole('button', { name: 'Par le total payé' }).click();
    const paid = form.getByLabel('Total réellement payé');
    await paid.fill('21474836,47');
    await paid.press('Tab');
    await expectReadInFull(page, [
        form.getByRole('spinbutton', { name: `Quantité de ${product.displayName}` }),
        form.getByRole('spinbutton', { name: `Quantité reçue de ${product.displayName}` }),
        form.getByLabel(`Prix total de ${product.displayName}`, { exact: true }).getByRole('spinbutton'),
        paid,
    ]);
    await page.setViewportSize({ width: 390, height: 900 });
    await expect(form.locator('.supplier-order-rows__head')).toBeHidden();
});

async function expectReadInFull(page: Page, fields: [Locator, ...Locator[]]) {
    for (const width of [390, 641, 768, 897, 1280, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        for (const field of fields) {
            await expect.poll(() => field.evaluate((input) => input.scrollWidth - input.clientWidth), { message: `field at ${width}` }).toBeLessThanOrEqual(0);
        }
        for (const label of await fields[0].page().locator('.supplier-order-rows__label').all()) {
            expect(present(await label.boundingBox(), 'the box of the product name').width, `product name at ${width}`).toBeGreaterThan(100);
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
    }
}
