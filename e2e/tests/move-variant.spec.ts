import { hasId, readJson } from './support/json.ts';
import { test, expect } from './support/test.ts';
import { rowAction } from './support/rowActions.ts';
import { choose } from './support/select.ts';
import { unique } from './support/unique.ts';
import { createEvent, createProduct, createCategory, defineVariants } from './support/api.ts';

test('products split per variant are gathered into one product, their sales with them', async ({ page, request }) => {
    const mug = unique('Mug');
    const category = await createCategory(request, unique('Mugs'), { prefixesNames: false });
    const lichen = await createProduct(request, { name: `${mug} Lichen`, sellingPrice: 1_200, category });
    const fougere = await createProduct(request, { name: `${mug} Fougère`, sellingPrice: 1_200, category });
    await defineVariants(request, category, ['Lichen', 'Fougère']);
    const event = await createEvent(request);
    const response = await request.post('/api/orders', {
        data: { placedAt: `${event.startDate}T11:00`, lines: [{ productId: lichen.id, variant: null, quantity: 2 }] },
    });
    expect(response.status()).toBe(201);
    const order = await readJson(response, hasId);

    await page.goto('/products');
    const search = page.getByLabel('Rechercher un produit');
    await search.fill(lichen.name);
    await rowAction(page, lichen.name, 'Faire une variante');
    let dialog = page.getByRole('dialog', { name: 'Faire une variante de ce produit' });
    await expect(dialog.getByLabel('Nom du produit')).toHaveValue(mug);
    await expect(dialog.getByRole('group', { name: 'Dans la variante' }).getByRole('button', { name: 'Lichen' })).toHaveAttribute('data-state', 'on');
    await dialog.getByRole('button', { name: 'En faire une variante' }).click();
    await expect(page.getByTestId('toast')).toContainText(`Déplacé vers « ${mug} — Lichen ».`);

    await search.fill(fougere.name);
    await rowAction(page, fougere.name, 'Faire une variante');
    dialog = page.getByRole('dialog', { name: 'Faire une variante de ce produit' });
    await dialog.getByRole('radiogroup', { name: 'Destination' }).getByRole('radio', { name: /^Produit existant/ }).click();
    await choose(page, dialog.getByRole('combobox', { name: 'Produit', exact: true }), mug);
    await expect(dialog.getByRole('group', { name: 'Dans la variante' }).getByRole('button', { name: 'Fougère' })).toHaveAttribute('data-state', 'on');
    await dialog.getByRole('button', { name: 'En faire une variante' }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Déplacé vers « ${mug} — Fougère ».`);

    await search.fill(mug);
    const rows = page.getByRole('row').filter({ hasText: mug });
    await expect(rows).toHaveCount(1);
    await expect(rows).toContainText('Lichen, Fougère');

    await page.goto(`/orders/${order.id}`);
    await expect(page.getByRole('cell', { name: `${mug} — Lichen` })).toBeVisible();
});

test('a product moved into a product without variants is offered no variant', async ({ page, request }) => {
    const category = await createCategory(request, unique('Badges'), { prefixesNames: false });
    const target = await createProduct(request, { name: unique('Badge'), category });
    const moved = await createProduct(request, { name: unique('Badge rond'), category });

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(moved.name);
    await rowAction(page, moved.name, 'Faire une variante');
    const dialog = page.getByRole('dialog', { name: 'Faire une variante de ce produit' });
    await dialog.getByRole('radiogroup', { name: 'Destination' }).getByRole('radio', { name: /^Produit existant/ }).click();
    await choose(page, dialog.getByRole('combobox', { name: 'Produit', exact: true }), target.name);
    await expect(dialog.getByRole('group', { name: 'Dans la variante' })).toHaveCount(0);
    await expect(dialog.getByText("Cette catégorie n'a pas de variante")).toBeVisible();
});

test('a move without a destination says why under the name', async ({ page, request }) => {
    const category = await createCategory(request, unique('Pins'), { prefixesNames: false });
    const product = await createProduct(request, { name: unique('Pin rond'), category });

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await rowAction(page, product.name, 'Faire une variante');
    const dialog = page.getByRole('dialog', { name: 'Faire une variante de ce produit' });
    await dialog.getByLabel('Nom du produit').fill('');
    await dialog.getByRole('button', { name: 'En faire une variante' }).click();
    await expect(dialog.getByRole('alert').filter({ hasText: /\S/ }).first()).toBeInViewport();
    await expect(dialog.getByLabel('Nom du produit')).toBeFocused();
});
