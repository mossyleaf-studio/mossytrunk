import { test, expect } from './support/test.js';
import { addSumUp, createProduct } from './support/api.js';
import { unique } from './support/unique.js';
import { choose } from './support/select.js';

test('import SumUp orders: one error for uncovered dates, no duplicates on re-import', async ({ page, request }) => {
    await addSumUp(request);
    const products = await (await request.get('/api/products')).json();
    if (!products.some((product) => product.displayName === 'Sticker Mousse')) {
        await createProduct(request, { name: 'Sticker Mousse', sellingPrice: 400 });
    }
    const response = await request.post('/api/events', {
        data: { name: 'Salon de printemps 2030', location: 'Lyon', startDate: '2030-03-14', endDate: '2030-03-15' },
    });
    expect(response.status()).toBe(201);

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Importer les ventes' }).click();

    await expect(page.getByTestId('toast')).toContainText('3 commandes importées');
    await expect(page.getByTestId('toast')).toContainText('2 produits créés');
    const problem = page.getByTestId('import-problem');
    await expect(problem).toHaveCount(1);
    await expect(problem).toContainText('2 commandes non importées');
    await expect(problem).toContainText('21 mars 2030, 23 mars 2030');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await expect(page.getByRole('row').filter({ hasText: 'TFAKE0001' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Salon de printemps 2030' }).first()).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'TFAKE0002' })).toContainText('SumUp');
    await expect(page.getByRole('row').filter({ hasText: 'TFAKE0002' })).toContainText('Espèces');
    await expect(page.getByRole('row').filter({ hasText: 'TFAKE0001' })).toContainText('Carte');
    await expect(page.getByRole('row').filter({ hasText: 'TFAKE0005' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Importer les ventes' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('0 commande importée, 3 déjà importées');
    await expect(page.getByRole('row').filter({ hasText: /TFAKE000[12]/ })).toHaveCount(2);

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill('Tote bag');
    await expect(page.getByRole('row').filter({ hasText: 'Tote bag' })).toContainText('Négatif');
});

test('an amount typed on the terminal is imported without product, then linked to one', async ({ page, request }) => {
    await addSumUp(request);
    const print = await createProduct(request, { name: unique('Print'), sellingPrice: 1_500, variants: ['A4', 'A3'] });
    const pin = await createProduct(request, { name: unique('Pin'), sellingPrice: 600, variants: ['Doré'] });
    await request.post('/api/events', { data: { name: 'Salon de printemps 2030', location: 'Lyon', startDate: '2030-03-14', endDate: '2030-03-15' } });
    await request.post('/api/services/sumup/import');

    await page.goto('/orders');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await page.getByRole('button', { name: /commandes? avec .* sans produit/ }).click();
    const unassigned = page.getByRole('row').filter({ hasText: 'TFAKE0002' });
    await expect(unassigned.getByText(/à associer/)).toBeVisible();
    await unassigned.getByRole('link', { name: /^CMD-/ }).click();
    await expect(page.getByRole('row').filter({ hasText: 'Produit inconnu' })).toContainText('2,00');

    await page.getByRole('button', { name: /^Identifier / }).click();
    const dialog = page.getByRole('dialog', { name: 'Choisir le produit' });
    await choose(page, dialog.getByRole('combobox', { name: 'Produit' }), print.name);
    await expect(dialog.getByRole('group', { name: 'Variante' }).locator('[data-state="on"]')).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Associer' }).click();
    await expect(dialog.getByRole('alert')).toContainText(`Choisissez une variante pour « ${print.name} ».`);
    await choose(page, dialog.getByRole('combobox', { name: 'Produit' }), pin.name);
    await expect(dialog.getByRole('group', { name: 'Variante' }).getByRole('button', { name: 'Doré' })).toHaveAttribute('data-state', 'on');
    await choose(page, dialog.getByRole('combobox', { name: 'Produit' }), 'Tote bag');
    await expect(dialog.getByRole('group', { name: 'Variante' })).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Associer' }).click();

    await expect(page.getByTestId('toast')).toContainText('Vente associée à « Tote bag ».');
    await expect(page.getByRole('row').filter({ hasText: 'Produit inconnu' })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: 'Tote bag' })).toHaveCount(2);
});

test('an amount typed on the terminal is marked outside the catalogue in one click and leaves the lines without product', async ({ page, request }) => {
    await addSumUp(request);
    await request.post('/api/events', { data: { name: 'Salon de printemps 2030', location: 'Lyon', startDate: '2030-03-14', endDate: '2030-03-15' } });
    await request.post('/api/services/sumup/import');

    await page.goto('/orders');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await page.getByRole('row').filter({ hasText: 'TFAKE0002' }).getByRole('link', { name: /^CMD-/ }).click();
    const total = await page.getByTestId('order-total').innerText();

    await page.getByRole('button', { name: /^Marquer .* hors catalogue/ }).click();

    await expect(page.getByTestId('toast')).toContainText('est maintenant hors catalogue');
    await expect(page.getByRole('row').filter({ hasText: 'Produit inconnu' })).toContainText('Hors catalogue');
    await expect(page.getByRole('button', { name: /^Marquer .* hors catalogue/ })).toHaveCount(0);
    await expect(page.getByTestId('order-total')).toHaveText(total);

    await page.goto('/orders');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await expect(page.getByRole('row').filter({ hasText: 'TFAKE0002' })).not.toContainText('à associer');
});

test('an amount typed on the terminal for several items is split into their products, the difference becoming a discount', async ({ page, request }) => {
    await addSumUp(request);
    const badge = await createProduct(request, { name: unique('Badge'), sellingPrice: 150 });
    await request.post('/api/events', { data: { name: 'Salon de printemps 2030', location: 'Lyon', startDate: '2030-03-14', endDate: '2030-03-15' } });
    await request.post('/api/services/sumup/import');

    await page.goto('/orders');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await page.getByRole('row').filter({ hasText: 'TFAKE0002' }).getByRole('link', { name: /^CMD-/ }).click();

    await page.getByRole('button', { name: /^Répartir / }).click();
    const dialog = page.getByRole('dialog', { name: 'Répartir en plusieurs produits' });
    await choose(page, dialog.getByRole('combobox', { name: 'Produit' }), `${badge.name} — 1,50 €`);
    await dialog.getByLabel('Quantité', { exact: true }).fill('2');
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(dialog.getByTestId('split-summary')).toContainText('Remise ajoutée');
    await expect(dialog.getByTestId('split-summary')).toContainText('1,00');
    await dialog.getByRole('button', { name: 'Répartir' }).click();

    await expect(page.getByTestId('toast')).toContainText('Vente répartie entre les produits choisis.');
    await expect(page.getByRole('row').filter({ hasText: 'Produit inconnu' })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: badge.name })).toContainText('3,00');
    await expect(page.getByText('Remise SumUp')).toBeVisible();
});

test('a basket SumUp took in two payments is merged, then both typed amounts are split into its products', async ({ page, request }) => {
    await addSumUp(request);
    const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 250 });
    await request.post('/api/events', { data: { name: 'Salon de printemps 2030', location: 'Lyon', startDate: '2030-03-14', endDate: '2030-03-15' } });
    await request.post('/api/services/sumup/import');

    await page.goto('/orders');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await page.getByRole('row').filter({ hasText: 'TFAKE0006' }).getByRole('link', { name: /^CMD-/ }).click();
    await page.getByRole('button', { name: 'Fusionner avec…' }).click();
    const merge = page.getByRole('dialog', { name: 'Fusionner deux commandes' });
    await merge.getByRole('radio').filter({ hasText: 'TFAKE0002' }).click();
    await merge.getByRole('button', { name: 'Fusionner les commandes', exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText('fusionnée dans celle-ci');
    await expect(page.getByRole('row').filter({ hasText: 'Produit inconnu' })).toHaveCount(2);

    await page.getByRole('button', { name: /^Répartir / }).first().click();
    const dialog = page.getByRole('dialog', { name: 'Répartir en plusieurs produits' });
    await dialog.getByRole('checkbox', { name: /Répartir aussi « Produit inconnu »/ }).click();
    await expect(dialog.getByTestId('split-summary')).toContainText('6,00');
    await choose(page, dialog.getByRole('combobox', { name: 'Produit' }), `${sticker.displayName} — 2,50 €`);
    await dialog.getByLabel('Quantité', { exact: true }).fill('3');
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(dialog.getByTestId('split-summary')).toContainText('1,50');
    await dialog.getByRole('button', { name: 'Répartir' }).click();

    await expect(page.getByTestId('toast').last()).toContainText('Vente répartie entre les produits choisis.');
    await expect(page.getByRole('row').filter({ hasText: 'Produit inconnu' })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: sticker.displayName })).toContainText('7,50');
});

test('two SumUp sales of one customer are merged into one order', async ({ page, request }) => {
    await addSumUp(request);
    await request.post('/api/events', { data: { name: 'Salon de printemps 2030', location: 'Lyon', startDate: '2030-03-14', endDate: '2030-03-15' } });
    await request.post('/api/services/sumup/import');

    await page.goto('/orders');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await page.getByRole('row').filter({ hasText: 'TFAKE0001' }).getByRole('link', { name: /^CMD-/ }).click();
    await page.getByRole('button', { name: 'Fusionner avec…' }).click();
    const dialog = page.getByRole('dialog', { name: 'Fusionner deux commandes' });
    await dialog.getByRole('radio').filter({ hasText: 'TFAKE0002' }).click();
    await dialog.getByRole('button', { name: 'Fusionner les commandes', exact: true }).click();

    await expect(page.getByTestId('toast')).toContainText('fusionnée dans celle-ci');
    await expect(page.getByText('TFAKE0001, TFAKE0002')).toBeVisible();
    await expect(page.getByText('Mixte')).toBeVisible();

    await page.goto('/orders');
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), 'Salon de printemps 2030');
    await expect(page.getByRole('row').filter({ hasText: /TFAKE000[12]/ })).toHaveCount(1);
});

test('the catalogue goes to SumUp as a CSV, and SumUp\'s catalogue links its items back', async ({ page, request }) => {
    await addSumUp(request);
    const candle = unique('Bougie');
    await createProduct(request, { name: candle, sellingPrice: 1_800 });

    await page.goto('/products');
    const download = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Plus', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Exporter pour SumUp' }).click();
    const file = await download;
    expect(file.suggestedFilename()).toMatch(/^catalogue-sumup-\d{4}-\d{2}-\d{2}\.csv$/);

    await page.goto('/settings');
    await page.getByLabel('Importer le catalogue').setInputFiles({
        name: 'sumup.csv',
        mimeType: 'text/csv',
        buffer: Buffer.from(`Item name,Variations,Price,SKU,Category\r\n${candle},,18.00,,\r\n${unique('Inconnue')},,9.00,,\r\n`),
    });
    await expect(page.getByTestId('toast').last()).toContainText('Catalogue SumUp importé');
    await expect(page.getByTestId('toast').last()).toContainText('sur 2');
});
