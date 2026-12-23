import { test, expect } from './support/test.js';
import { fillDate } from './support/date.js';
import { choose } from './support/select.js';
import { unique } from './support/unique.js';
import { createProduct, createCategory, restock } from './support/api.js';

test('the product page shows stock, movements and selling price history', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400 });
    await restock(request, product, { quantity: 20, totalPaid: 1_000 });

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await page.getByRole('link', { name: product.name }).click();

    await expect(page.getByRole('heading', { level: 1, name: product.name })).toBeVisible();
    const movements = page.getByRole('region', { name: 'Mouvements' });
    await expect(movements).toContainText('Achat');
    await expect(movements).toContainText('+20');

    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    await page.getByRole('dialog', { name: 'Modifier le produit' }).getByLabel(/^Prix .+ principal$/).fill('5');
    await page.getByRole('dialog', { name: 'Modifier le produit' }).getByRole('button', { name: 'Enregistrer' }).click();

    const prices = page.getByRole('region', { name: /^Prix .+ \(canal principal\)$/ });
    await expect(prices.getByRole('listitem')).toHaveCount(2);
    await expect(prices.getByRole('listitem').first()).toContainText('5,00');
    await expect(prices.getByRole('listitem').first()).toContainText('+1,00');
});

test('fix an imported selling price and date it, then record the price it had before', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Import'), sellingPrice: 99_900 });

    await page.goto(`/products/${product.id}`);
    const prices = page.getByRole('region', { name: /^Prix .+ \(canal principal\)$/ });
    await prices.getByRole('button', { name: /^Modifier le prix du/ }).click();
    await prices.getByLabel('Prix', { exact: true }).fill('4,50');
    await fillDate(prices.getByRole('group', { name: 'Depuis le' }), '2026-09-01');
    await prices.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(prices.getByRole('listitem')).toHaveCount(1);
    await expect(prices.getByRole('listitem').first()).toContainText('4,50');
    await expect(prices.getByRole('listitem').first()).toContainText('1 sept. 2026');

    await prices.getByRole('button', { name: 'Ajouter un prix passé' }).click();
    await prices.getByLabel('Prix', { exact: true }).fill('4');
    await fillDate(prices.getByRole('group', { name: 'Depuis le' }), '2026-07-01');
    await prices.getByRole('button', { name: 'Ajouter le prix' }).click();

    await expect(prices.getByRole('listitem')).toHaveCount(2);
    await expect(prices.getByRole('listitem').first()).toContainText('+0,50');
    await expect(page.getByRole('definition').filter({ hasText: '4,50' }).first()).toBeVisible();
});

test('an existing product gets its design, then a new rendition becomes a new product', async ({ page, request }) => {
    const glossy = unique('Brillant');
    const card = unique('Carte');
    const glossyCategory = await createCategory(request, unique('Brillant'));
    const cardCategory = await createCategory(request, unique('Carte'));
    for (const [name, categoryId, adaptations] of [[glossy, glossyCategory.id, []], [card, cardCategory.id, ['Marges 5 mm']]]) {
        expect((await request.post('/api/formats', { data: { name, categoryId, sellingPrice: 300, adaptations } })).status()).toBe(201);
    }
    const product = await createProduct(request, { name: unique('Héron'), sellingPrice: 450 });

    await page.goto(`/products/${product.id}`);
    const design = page.getByRole('region', { name: 'Design' });
    await design.getByRole('button', { name: 'Créer son design' }).click();
    await choose(page, design.getByRole('combobox', { name: 'Format' }), `${glossy} (${glossyCategory.name})`);
    await design.getByRole('button', { name: 'Créer le design' }).click();

    await expect(page.getByRole('heading', { level: 1, name: product.name })).toBeVisible();
    await expect(page.getByRole('article', { name: glossy }).getByRole('link', { name: 'Voir le produit' })).toBeVisible();

    await page.getByRole('button', { name: card }).click();
    const rendition = page.getByRole('article', { name: card });
    await rendition.getByRole('checkbox').click();
    await expect(rendition).toContainText('Prête');
    await page.getByRole('button', { name: 'Créer les nouveaux produits' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Créer 1 produit' }).click();

    await expect(page.getByTestId('toast').last()).toContainText('1 produit créé');
    await rendition.getByRole('link', { name: 'Voir le produit' }).click();
    await expect(page.getByRole('region', { name: 'Design' })).toContainText(product.name);
});
