import type { Locator } from '@playwright/test';
import { isNamed, isSupplierOrder, isSupplierOrderList } from './support/views.ts';
import { hasId, present, readJson } from './support/json.ts';
import { boxOf } from './support/box.ts';
import type { APIRequestContext, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { choose } from './support/select.ts';
import { unique } from './support/unique.ts';
import { createProduct, createCategory } from './support/api.ts';
import { settle } from './support/accessibility.ts';
import { SIZES, expectNothingUnderSelectionBar } from './support/layout.ts';

const moneyOf = (scope: Page | Locator, label: string) => scope.getByLabel(label, { exact: true }).getByRole('spinbutton');

async function expectHeadingOver(heading: Locator, field: Locator) {
    const [head, input] = await Promise.all([boxOf(heading), boxOf(field)]);
    expect(head.x).toBeLessThan(input.x + input.width);
    expect(head.x + head.width).toBeGreaterThan(input.x);
}

async function expectFieldsApart(fields: [Locator, ...Locator[]]) {
    await settle(fields[0].page());
    const boxes = await Promise.all(fields.map(boxOf));
    boxes.forEach((first, i) => boxes.slice(i + 1).forEach((second) => {
        const apart = first.x + first.width <= second.x || second.x + second.width <= first.x || first.y + first.height <= second.y || second.y + second.height <= first.y;
        expect(apart).toBe(true);
    }));
}

test('order from a new supplier, receive more than ordered, and stock the real unit cost', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Print'), sellingPrice: 1_500, variants: ['A4'] });
    const sleeve = await createProduct(request, { name: unique('Pochette'), sellingPrice: 100 });
    const supplier = unique('Imprimerie');

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form');
    await form.getByRole('button', { name: 'Nouveau fournisseur' }).click();
    await form.getByLabel('Nom du nouveau fournisseur').fill(supplier);
    await form.getByRole('button', { name: 'Créer', exact: true }).click();
    await expect(form.getByRole('combobox', { name: 'Fournisseur' })).toHaveText(supplier);

    await choose(page, form.getByRole('combobox', { name: 'Produit' }), sleeve.name);
    await expect(form.getByRole('group', { name: 'Variante' })).toHaveCount(0);
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
    await expect(form.getByRole('group', { name: 'Variante' }).getByRole('button', { name: 'A4' })).toHaveAttribute('data-state', 'on');
    await form.getByRole('spinbutton', { name: 'Quantité commandée' }).fill('20');
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(moneyOf(form, `Prix total de ${product.name} — A4`)).toHaveValue('');
    await moneyOf(form, `Prix total de ${product.name} — A4`).fill('60');
    await moneyOf(form, `Prix total de ${product.name} — A4`).press('Tab');
    await expect(form.getByRole('row').filter({ hasText: `${product.name} — A4` })).toContainText('3,00');
    await form.getByLabel('Frais de livraison').fill('4');
    await form.getByLabel('Frais de livraison').press('Tab');
    await expect(form.getByRole('row').filter({ hasText: `${product.name} — A4` })).toContainText('3,20');
    await expect(form.getByText(/^Total payé/)).toContainText('64,00');
    await form.getByRole('button', { name: 'Passer la commande' }).click();

    await expect(page.getByTestId('toast').last()).toContainText('Commande fournisseur passée.');
    const row = page.getByRole('row').filter({ hasText: supplier });
    await expect(row).toContainText('Commandée');
    await row.getByRole('link').click();

    await expect(page.getByRole('heading', { level: 1, name: /^CMF-/ })).toBeVisible();
    await page.getByRole('button', { name: 'Déballer le colis' }).click();
    await expect(page.getByText('Ligne 1 sur 1')).toBeVisible();
    const received = page.getByRole('spinbutton', { name: 'Quantité reçue' });
    await received.fill('24');
    await received.press('Enter');
    await expect(page.getByRole('region', { name: 'Vérifier et valider' })).toContainText('+4');
    await expect(page.getByRole('region', { name: 'Vérifier et valider' })).toContainText('2,67');
    await page.getByRole('button', { name: 'Valider le déballage' }).click();

    await expect(page.getByTestId('toast').last()).toContainText('déballée');
    await expect(page.getByText('Reçue', { exact: true })).toBeVisible();

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    const productRow = page.getByRole('row').filter({ hasText: product.name });
    await expect(productRow).toContainText('24');
    await expect(productRow).toContainText('2,67');
});

test('a parcel is typed with digits and Enter only, and a held Enter validates nothing', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Affiche'), variants: ['A4', 'A5'] });
    const created = await request.post('/api/suppliers', { data: { name: unique('Atelier') } });
    const supplierId = (await readJson(created, hasId)).id;
    const lines = ['A4', 'A5'].map((variant) => ({ productId: product.id, variant, quantity: 3, totalPrice: 900 }));
    const order = await readJson(await request.post('/api/supplier-orders', { data: { supplierId, orderedOn: '2026-09-01', lines } }), hasId);

    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Déballer le colis' }).click();
    const received = page.getByRole('spinbutton', { name: 'Quantité reçue' });
    await received.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByText('Ligne 1 sur 2')).toBeVisible();
    await expect(received).toBeFocused();
    await page.keyboard.type('3');
    await page.keyboard.press('Enter');
    await expect(page.getByText('Ligne 2 sur 2')).toBeVisible();
    await expect(received).toBeFocused();
    await expect(received).toHaveValue('');
    await page.keyboard.type('4');
    await page.keyboard.down('Enter');
    const review = page.getByRole('region', { name: 'Vérifier et valider' });
    const title = review.getByRole('heading', { level: 3 });
    await expect(title).toBeFocused();
    await page.keyboard.down('Enter');
    await page.keyboard.up('Enter');
    await page.keyboard.press('Enter');
    await expect(title).toBeFocused();
    await expect(review).toContainText('+1');
});

test('the supplier order form groups its fields into Commande, Produits commandés and Frais et total', async ({ page, request }) => {
    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    const section = (title: string) => form.locator('section').filter({ has: page.getByRole('heading', { level: 3, name: title, exact: true }) });

    await expect(form.getByRole('heading', { level: 3 })).toHaveText(['Commande', 'Produits commandés', 'Frais et total']);

    const order = section('Commande');
    await expect(order.getByRole('combobox', { name: 'Fournisseur' })).toBeVisible();
    await expect(order.getByLabel('Référence fournisseur')).toBeVisible();
    await expect(order.getByLabel('Commandée le')).toBeVisible();
    await expect(order.getByLabel('Reçue le')).toHaveCount(0);

    const products = section('Produits commandés');
    await expect(products.getByRole('combobox', { name: 'Devise' })).toBeVisible();
    await expect(products.getByRole('spinbutton', { name: 'Taux de change' })).toHaveCount(0);
    await choose(page, products.getByRole('combobox', { name: 'Devise' }), 'Dollar ($)');
    await expect(products.getByRole('spinbutton', { name: 'Taux de change' })).toBeVisible();

    const fees = section('Frais et total');
    await expect(fees.getByLabel('Frais de livraison')).toBeVisible();
    await expect(fees.locator('.segmented')).toBeVisible();
    await expect(fees.getByLabel('Remise globale')).toBeVisible();
    await fees.getByRole('button', { name: 'Par le total payé' }).click();
    await expect(fees.getByLabel('Total réellement payé')).toBeVisible();
    await expect(fees.getByText('Remise déduite')).toBeVisible();

    await form.getByRole('combobox', { name: 'Fournisseur' }).focus();
    await page.keyboard.press('Tab');
    await expect(order.getByRole('button', { name: 'Nouveau fournisseur' })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(form.getByLabel('Référence fournisseur')).toBeFocused();
    await form.getByLabel('Frais de livraison').focus();
    await page.keyboard.press('Tab');
    await expect(fees.locator('.segmented').locator(':focus')).toHaveCount(1);
});

test('create a supply from the order form, correct the order once received, then merge another order into it', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Emballages') } }), isNamed);
    const category = await readJson(await request.post('/api/categories', { data: { name: unique('Emballage'), code: `E${Date.now().toString(36).slice(-5)}`.toUpperCase(), variants: [], prefixesNames: false } }), isNamed);
    const sleeve = unique('Pochette');

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await form.getByRole('button', { name: 'Nouveau produit' }).click();
    const productForm = page.getByRole('dialog', { name: 'Nouveau produit' });
    await productForm.getByRole('radio', { name: /^Fourniture/ }).click();
    await choose(page, productForm.getByRole('combobox', { name: 'Catégorie' }), category.name);
    await productForm.getByLabel('Nom').fill(sleeve);
    await productForm.getByRole('button', { name: 'Ajouter la fourniture' }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Produit « ${sleeve} » créé`);
    await expect(form.getByRole('combobox', { name: 'Produit' })).toHaveValue(sleeve);
    await form.getByRole('spinbutton', { name: 'Quantité commandée' }).fill('100');
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await moneyOf(form, `Prix total de ${sleeve}`).fill('10');
    await form.getByRole('button', { name: 'Passer la commande' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Commande fournisseur passée.');

    const orders = (await readJson(await request.get('/api/supplier-orders'), isSupplierOrderList)).filter((order) => order.supplier.id === supplier.id);
    const order = present(orders[0], 'the order of the supplier');
    await request.post(`/api/supplier-orders/${order.id}/reception`, { data: { lines: [{ lineId: order.lines[0]?.id, received: 100 }] } });

    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Modifier' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la commande fournisseur' });
    await edit.getByRole('spinbutton', { name: `Quantité reçue de ${sleeve}` }).fill('80');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('mise à jour');
    await expect(edit).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: sleeve })).toContainText('80');

    const other = await readJson(await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', lines: [{ productId: order.lines[0]?.productId, variant: null, quantity: 50, totalPrice: 500 }] } }), hasId);
    const otherLines = (await readJson(await request.get(`/api/supplier-orders/${other.id}`), isSupplierOrder)).lines;
    await request.post(`/api/supplier-orders/${other.id}/reception`, { data: { lines: [{ lineId: otherLines[0]?.id, received: 50 }] } });

    await page.reload();
    await page.getByRole('button', { name: 'Fusionner' }).click();
    const merge = page.getByRole('dialog', { name: 'Fusionner avec une autre commande' });
    await merge.getByRole('radio').first().click();
    await merge.getByRole('button', { name: 'Fusionner' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('fusionnée');
    await expect(merge).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: sleeve })).toContainText('130');
});

test('an order being written survives closing the modal, and its discount can come from the total paid', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const product = await createProduct(request, { name: unique('Badge'), sellingPrice: 500 });

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    let form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
    await form.getByRole('spinbutton', { name: 'Quantité commandée' }).fill('10');
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await form.getByRole('checkbox', { name: `Sélectionner ${product.name}` }).click();
    await form.getByRole('button', { name: 'Nouveau groupe' }).click();
    await expect(form.getByRole('group', { name: 'Groupe 1' })).toBeVisible();
    await moneyOf(form, 'Prix du groupe').fill('60');
    await moneyOf(form, 'Prix du groupe').press('Tab');
    await expect(form.getByRole('group', { name: 'Groupe 1' })).not.toHaveClass(/supplier-order-group--red/);
    await form.getByRole('button', { name: 'Annuler' }).click();

    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await expect(form.getByRole('status')).toContainText('Commande reprise');
    await expect(form.getByRole('row').filter({ hasText: product.name })).toBeVisible();
    await expect(form.getByRole('group', { name: 'Groupe 1' })).toBeVisible();
    await expect(moneyOf(form, 'Prix du groupe')).toHaveValue(/60,00/);
    await expect(moneyOf(form, `Prix total de ${product.name}`)).toHaveValue('');
    await expect(moneyOf(form, `Prix total de ${product.name}`)).toHaveAttribute('placeholder', /60,00/);
    await expect(form.getByText('Part du groupe : 60,00')).toBeAttached();

    await form.getByRole('button', { name: 'Par le total payé' }).click();
    await form.getByLabel('Total réellement payé').fill('50');
    await form.getByLabel('Total réellement payé').press('Tab');
    await expect(form.getByText('Remise déduite')).toContainText('10,00');
    await form.getByRole('button', { name: 'Passer la commande' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Commande fournisseur passée.');

    const order = present((await readJson(await request.get('/api/supplier-orders'), isSupplierOrderList)).find((candidate) => candidate.supplier.id === supplier.id), 'the order of the supplier');
    expect([order.discount, order.total]).toEqual([1_000, 5_000]);
});

test('a category billed as one group is split between its lines, saved, and comes back on edit', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie') } }), isNamed);
    const category = await createCategory(request, unique('Sticker'), { prefixesNames: false });
    const product = (name: string) => createProduct(request, { name: unique(name), category });
    const designs = await Promise.all([product('Renard'), product('Loup'), product('Lapin')]);
    const badge = await createProduct(request, { name: unique('Badge') });

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await expect(form.getByText('Ajoutez les produits de la facture.')).toBeVisible();

    await form.getByRole('button', { name: 'Toute une catégorie' }).click();
    await choose(page, form.getByRole('combobox', { name: 'Catégorie' }), category.name);
    await expect(form.getByLabel('Prix', { exact: true })).toHaveCount(0);
    await form.getByRole('spinbutton', { name: 'Quantité par article' }).fill('5');
    await form.getByRole('button', { name: 'Ajouter 3 lignes' }).click();
    await expect(form.getByRole('group', { name: 'Groupe 1' })).toBeVisible();
    await expect(form.getByLabel('Nom du groupe')).toHaveCount(0);
    await expect(form.getByText('3 lignes · 15 articles')).toBeVisible();
    await expect(moneyOf(form, `Prix total de ${designs[0].name}`)).toHaveAttribute('placeholder', 'auto');

    await moneyOf(form, 'Prix du groupe').fill('100');
    await moneyOf(form, 'Prix du groupe').press('Tab');
    await expect(form.getByRole('group', { name: 'Groupe 1' })).not.toHaveClass(/supplier-order-group--red/);
    await form.getByRole('spinbutton', { name: `Quantité de ${designs[0].name}` }).fill('10');
    await form.getByRole('spinbutton', { name: `Quantité de ${designs[0].name}` }).press('Tab');
    await expect(moneyOf(form, `Prix total de ${designs[0].name}`)).toHaveValue('');
    await expect(moneyOf(form, `Prix total de ${designs[0].name}`)).toHaveAttribute('placeholder', /50,00/);
    await expect(form.getByText('3 lignes · 20 articles')).toBeVisible();
    await moneyOf(form, `Prix total de ${designs[1].name}`).fill('40');
    await moneyOf(form, `Prix total de ${designs[1].name}`).press('Tab');
    await expect(moneyOf(form, `Prix total de ${designs[0].name}`)).toHaveAttribute('placeholder', /40,00/);
    await expect(moneyOf(form, `Prix total de ${designs[2].name}`)).toHaveAttribute('placeholder', /20,00/);
    await expect(form.getByRole('group', { name: 'Groupe 1' })).not.toHaveClass(/supplier-order-group--red/);

    await form.getByRole('button', { name: 'Un produit' }).click();
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), badge.name);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await moneyOf(form, `Prix total de ${badge.name}`).fill('7');
    await moneyOf(form, `Prix total de ${badge.name}`).press('Tab');
    await form.getByRole('button', { name: 'Passer la commande' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Commande fournisseur passée.');

    const order = present((await readJson(await request.get('/api/supplier-orders'), isSupplierOrderList)).find((candidate) => candidate.supplier.id === supplier.id), 'the order of the supplier');
    const key = order.lines[0]?.group;
    expect(key).toEqual(expect.any(String));
    const saved = Object.fromEntries(order.lines.map((line) => [line.label, [line.orderedQuantity, line.totalPrice, line.group]]));
    expect(saved).toEqual({
        [designs[0].name]: [10, 4_000, key],
        [designs[1].name]: [5, 4_000, key],
        [designs[2].name]: [5, 2_000, key],
        [badge.name]: [1, 700, null],
    });

    await page.goto(`/supplier-orders/${order.id}`);
    await expect(page.getByRole('row').filter({ hasText: designs[1].name })).toContainText('40,00');
    await page.getByRole('button', { name: 'Modifier' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la commande fournisseur' });
    await expect(edit.getByRole('group', { name: 'Groupe 1' })).toBeVisible();
    await expect(moneyOf(edit, 'Prix du groupe')).toHaveValue(/100,00/);
    await expect(moneyOf(edit, `Prix total de ${designs[2].name}`)).toHaveValue(/20,00/);
    await expect(edit.getByRole('group', { name: 'Groupe 1' })).not.toHaveClass(/supplier-order-group--red/);
});

test('an order whose group does not add up is not sent', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie') } }), isNamed);
    const category = await createCategory(request, unique('Sticker'), { prefixesNames: false });
    const product = (name: string) => createProduct(request, { name: unique(name), category });
    const designs = await Promise.all([product('Renard'), product('Loup')]);

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await form.getByRole('button', { name: 'Toute une catégorie' }).click();
    await choose(page, form.getByRole('combobox', { name: 'Catégorie' }), category.name);
    await form.getByRole('button', { name: 'Ajouter 2 lignes' }).click();
    await moneyOf(form, 'Prix du groupe').fill('100');
    for (const design of designs) {
        await moneyOf(form, `Prix total de ${design.name}`).fill('30');
        await moneyOf(form, `Prix total de ${design.name}`).press('Tab');
    }
    const group = form.getByRole('group', { name: 'Groupe 1' });
    await expect(group).toHaveClass(/supplier-order-group--red/);
    await expect(group.getByText('Les lignes font 60,00 € : il manque 40,00 €.')).toBeVisible();
    await expect(group.getByText('Les lignes font bien')).toHaveCount(0);
    await moneyOf(form, 'Prix du groupe').fill('55');
    await moneyOf(form, 'Prix du groupe').press('Tab');
    await expect(group.getByText('Les lignes font 60,00 € : 5,00 € de trop.')).toBeVisible();
    await moneyOf(form, 'Prix du groupe').fill('100');
    await moneyOf(form, 'Prix du groupe').press('Tab');
    await expect(group).toHaveClass(/supplier-order-group--red/);

    await form.getByRole('button', { name: 'Passer la commande' }).click();
    await expect(form.getByRole('alert').first()).toContainText('Des prix ne tombent pas juste');
    const orders = await readJson(await request.get('/api/supplier-orders'), isSupplierOrderList);
    expect(orders.filter((candidate) => candidate.supplier.id === supplier.id)).toHaveLength(0);

    await moneyOf(form, 'Prix du groupe').fill('');
    await form.getByRole('button', { name: 'Passer la commande' }).click();
    await expect(form.getByText('Indiquez le prix du groupe.')).toBeVisible();
    await expect(group).toHaveClass(/supplier-order-group--red/);
    await expect(group).toBeInViewport();

    await moneyOf(form, 'Prix du groupe').fill('60');
    await moneyOf(form, 'Prix du groupe').press('Tab');
    await expect(group).not.toHaveClass(/supplier-order-group--red/);
});

test('lines are grouped, completed and released with checkboxes, saved, and come back as Groupe 1', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const product = (name: string) => createProduct(request, { name: unique(name), sellingPrice: 500 });
    const [fox, wolf, owl, badge] = await Promise.all([product('Renard'), product('Loup'), product('Chouette'), product('Badge')]);

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    for (const product of [fox, wolf, owl, badge]) {
        await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
        await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    }
    const tick = (product: { name: string }) => form.getByRole('checkbox', { name: `Sélectionner ${product.name}` });
    const group = form.getByRole('group', { name: 'Groupe 1' });
    await expect(form.getByRole('combobox', { name: /^Groupe de / })).toHaveCount(0);

    await tick(fox).click();
    await tick(wolf).click();
    await expect(form.getByRole('status').filter({ hasText: '2 lignes sélectionnées' })).toBeVisible();
    await form.getByRole('button', { name: 'Nouveau groupe' }).click();
    await expect(group).toContainText(fox.name);
    await expect(group).toContainText(wolf.name);
    await expect(moneyOf(group, 'Prix du groupe')).toBeFocused();

    await tick(owl).click();
    await expect(form.getByRole('button', { name: 'Retirer du groupe' })).toHaveCount(0);
    await form.getByRole('button', { name: 'Ajouter à Groupe 1' }).click();
    await expect(group).toContainText(owl.name);

    await tick(badge).click();
    await tick(owl).click();
    await expect(form.getByRole('button', { name: 'Retirer du groupe' })).toBeVisible();
    await form.getByRole('button', { name: 'Désélectionner' }).click();
    await tick(fox).click();
    await form.getByRole('button', { name: 'Retirer du groupe' }).click();
    await expect(group).not.toContainText(fox.name);
    await expect(form.getByText('Sans groupe', { exact: true })).toBeVisible();

    await moneyOf(group, 'Prix du groupe').fill('100');
    await moneyOf(group, `Prix total de ${wolf.name}`).fill('40');
    await moneyOf(group, `Prix total de ${wolf.name}`).press('Tab');
    await moneyOf(form, `Prix total de ${fox.name}`).fill('10');
    await moneyOf(form, `Prix total de ${badge.name}`).fill('5');
    await moneyOf(form, `Prix total de ${badge.name}`).press('Tab');
    await expect(moneyOf(group, `Prix total de ${owl.name}`)).toHaveAttribute('placeholder', /60,00/);
    await expect(group.getByText('Part du groupe : 60,00')).toBeAttached();
    await expect(group.getByText('2 lignes · 2 articles')).toBeVisible();
    await expect(group).not.toHaveClass(/supplier-order-group--red/);

    const box = (locator: Locator) => boxOf(locator);
    const rowOf = (scope: Page | Locator, product: { name: string }) => scope.getByRole('row').filter({ hasText: product.name });
    const [wolfPrice, owlPrice, groupPrice, wolfRemove, owlRemove, frame, ungroup] = await Promise.all([
        box(moneyOf(group, `Prix total de ${wolf.name}`)),
        box(moneyOf(group, `Prix total de ${owl.name}`)),
        box(group.locator('[data-group-price]')),
        box(group.getByRole('button', { name: `Retirer ${wolf.name}` })),
        box(group.getByRole('button', { name: `Retirer ${owl.name}` })),
        box(group),
        box(group.getByRole('button', { name: 'Défaire Groupe 1' })),
    ]);
    expect(wolfPrice.x).toBeCloseTo(owlPrice.x, 0);
    expect(wolfRemove.x).toBeCloseTo(owlRemove.x, 0);
    expect(groupPrice.x).toBeCloseTo(wolfPrice.x, 0);
    expect(groupPrice.x + groupPrice.width).toBeCloseTo(wolfRemove.x + wolfRemove.width, 0);
    expect(ungroup.y).toBeLessThan(frame.y + 4);
    const wolfRow = rowOf(group, wolf);
    expect((await box(wolfRow)).height).toBeLessThanOrEqual(52);
    expect((await box(wolfRow.getByText(wolf.name))).height).toBeLessThan(24);
    expect((await box(wolfRow.getByText(/l'unité/))).x).toBeCloseTo((await box(rowOf(group, owl).getByText(/l'unité/))).x, 0);
    expect((await box(wolfRow.getByText(/l'unité/))).y).toBeGreaterThan((await box(wolfRow.getByText(wolf.name))).y);

    await tick(badge).click();
    await form.getByRole('button', { name: 'Passer la commande' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Commande fournisseur passée.');

    const order = present((await readJson(await request.get('/api/supplier-orders'), isSupplierOrderList)).find((candidate) => candidate.supplier.id === supplier.id), 'the order of the supplier');
    const keys = Object.fromEntries(order.lines.map((line) => [line.label, line.group]));
    expect(keys[wolf.name]).toEqual(expect.any(String));
    expect(keys[owl.name]).toBe(keys[wolf.name]);
    expect([keys[fox.name], keys[badge.name]]).toEqual([null, null]);
    expect(order.lines.map((line) => line.label)).toEqual([wolf.name, owl.name, fox.name, badge.name]);

    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Modifier' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la commande fournisseur' });
    await expect(edit.getByRole('group', { name: 'Groupe 1' })).toContainText(wolf.name);
    await expect(edit.getByRole('group', { name: 'Groupe 1' })).toContainText(owl.name);
    await expect(moneyOf(edit, 'Prix du groupe')).toHaveValue(/100,00/);
});

test('on a phone the supplier order form shows whole product names with its actions in view, and its line fields show what they are there and on desktop', async ({ page, request }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const product = await createProduct(request, { name: unique('Autocollant holographique') });

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' });
    const form = dialog.locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();

    const label = form.locator('.supplier-order-rows__label', { hasText: product.name });
    await expect(label).toBeVisible();
    expect(await label.evaluate((cell) => cell.scrollWidth <= cell.clientWidth)).toBe(true);
    await expectFieldsApart([form.getByRole('spinbutton', { name: `Quantité de ${product.name}` }), moneyOf(form, `Prix total de ${product.name}`)]);
    await expect(dialog.getByRole('button', { name: 'Passer la commande' })).toBeInViewport();
    const quantity = form.getByRole('spinbutton', { name: `Quantité de ${product.name}` });
    const price = moneyOf(form, `Prix total de ${product.name}`);
    const rows = form.locator('.supplier-order-rows');
    const visibleTexts: ['desktop' | 'phone', Locator][] = [['desktop', rows.locator('.supplier-order-rows__heading')], ['phone', rows.locator('.supplier-order-rows__caption')]];
    for (const [size, titles] of visibleTexts) {
        await page.setViewportSize(SIZES[size]);
        await expect(quantity).toBeVisible();
        await expect(price).toBeVisible();
        await expect(titles.getByText('Quantité', { exact: true })).toBeVisible();
        await expect(titles.getByText('Prix total', { exact: true })).toBeVisible();
    }
    await page.setViewportSize(SIZES.desktop);
    await expectHeadingOver(rows.locator('.supplier-order-rows__heading--quantity'), quantity);
    await expectHeadingOver(rows.locator('.supplier-order-rows__heading--price'), price);
});

test('on a phone a received supplier order with a group fits its sheet without scrolling sideways, and its received quantity shows what it is there and on desktop', async ({ page, request }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const product = (name: string) => createProduct(request, { name: unique(name) });
    const [fox, wolf] = await Promise.all([product('Renard holographique'), product('Loup holographique')]);
    const order = await readJson(await request.post('/api/supplier-orders', { data: {
        supplierId: supplier.id,
        orderedOn: '2026-09-01',
        lines: [
            { productId: fox.id, variant: null, quantity: 10, totalPrice: 500, group: 'g' },
            { productId: wolf.id, variant: null, quantity: 10, totalPrice: 500, group: 'g' },
        ],
    } }), hasId);
    const { lines } = await readJson(await request.get(`/api/supplier-orders/${order.id}`), isSupplierOrder);
    await request.post(`/api/supplier-orders/${order.id}/reception`, { data: { lines: lines.map((line) => ({ lineId: line.id, received: 10 })) } });

    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Modifier' }).click();
    const dialog = page.getByRole('dialog', { name: 'Modifier la commande fournisseur' });
    await expect(dialog.getByRole('group', { name: 'Groupe 1' })).toContainText(fox.name);

    const body = dialog.locator('.modal__body');
    expect(await body.evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true);
    const label = dialog.locator('.supplier-order-rows__label', { hasText: fox.name });
    expect(await label.evaluate((cell) => cell.scrollWidth <= cell.clientWidth)).toBe(true);
    await expectFieldsApart([
        dialog.getByRole('spinbutton', { name: `Quantité de ${fox.name}` }),
        dialog.getByRole('spinbutton', { name: `Quantité reçue de ${fox.name}` }),
        moneyOf(dialog, `Prix total de ${fox.name}`),
    ]);
    await expect(dialog.getByRole('button', { name: 'Enregistrer' })).toBeInViewport();
    const quantity = dialog.getByRole('spinbutton', { name: `Quantité de ${fox.name}` });
    const received = dialog.getByRole('spinbutton', { name: `Quantité reçue de ${fox.name}` });
    const price = moneyOf(dialog, `Prix total de ${fox.name}`);
    const rows = dialog.locator('.supplier-order-rows');
    const visibleTexts: ['desktop' | 'phone', Locator][] = [['desktop', rows.locator('.supplier-order-rows__heading')], ['phone', rows.locator('.supplier-order-rows__caption')]];
    for (const [size, titles] of visibleTexts) {
        await page.setViewportSize(SIZES[size]);
        await expect(received).toBeVisible();
        for (const text of ['Quantité', 'Reçu', 'Prix total']) await expect(titles.getByText(text, { exact: true }).first()).toBeVisible();
    }
    await page.setViewportSize(SIZES.desktop);
    await expectHeadingOver(rows.locator('.supplier-order-rows__heading--quantity'), quantity);
    await expectHeadingOver(rows.locator('.supplier-order-rows__heading--received'), received);
    await expectHeadingOver(rows.locator('.supplier-order-rows__heading--price'), price);
});

test('the selection bar leaving after a new group keeps the groups it offered', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const [fox, wolf] = await Promise.all([createProduct(request, { name: unique('Renard') }), createProduct(request, { name: unique('Loup') })]);

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    for (const product of [fox, wolf]) {
        await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
        await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    }
    const tick = (product: { name: string }) => form.getByRole('checkbox', { name: `Sélectionner ${product.name}` });
    for (const product of [fox, wolf]) {
        await tick(product).click();
        await form.getByRole('button', { name: 'Nouveau groupe' }).click();
    }
    await tick(fox).click();
    await tick(wolf).click();
    await page.addStyleTag({ content: ':root { --duration-140: 3s; }' });
    await form.getByRole('button', { name: 'Nouveau groupe' }).click();

    const bar = form.locator('.selection-bar');
    await expect(bar).toHaveAttribute('inert');
    await expect(bar).toContainText('Ajouter à Groupe 1');
    await expect(bar).toContainText('Ajouter à Groupe 2');
});

test('the selection bar floats at the bottom of the form above the actions and never covers them', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const product = (name: string) => createProduct(request, { name: unique(name), sellingPrice: 500 });
    const products = await Promise.all([product('Renard'), product('Loup'), product('Chouette'), product('Badge'), product('Lynx'), product('Cerf')]);
    await page.setViewportSize({ width: 1440, height: 1300 });

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    for (const product of products) {
        await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
        await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    }
    await form.getByRole('checkbox', { name: `Sélectionner ${products[0].name}` }).click();
    await form.getByRole('checkbox', { name: `Sélectionner ${products[1].name}` }).click();

    const bar = form.getByRole('region', { name: 'Sélection' });
    await expect(bar).toBeInViewport();
    const actions = form.getByRole('button', { name: 'Passer la commande' });
    await expect(actions).toBeInViewport();
    const [barBox, actionsBox] = [await boxOf(bar), await boxOf(actions)];
    expect(barBox.y + barBox.height).toBeLessThanOrEqual(actionsBox.y);
});

test('on a phone the selection bar of the order form never covers the control being tabbed to', async ({ page, request }) => {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const product = (name: string) => createProduct(request, { name: unique(name), sellingPrice: 500 });
    const products = await Promise.all([product('Renard'), product('Loup'), product('Chouette'), product('Badge'), product('Lynx'), product('Cerf'), product('Hibou'), product('Lièvre')]);
    await page.setViewportSize(SIZES.phone);

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await choose(page, form.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    for (const product of products) {
        await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
        await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    }
    await form.getByRole('checkbox', { name: `Sélectionner ${products[0].name}` }).click();
    await form.getByRole('checkbox', { name: `Sélectionner ${products[1].name}` }).click();
    await expect(form.getByRole('region', { name: 'Sélection' })).toBeVisible();
    await expectNothingUnderSelectionBar(page, 30);
});

async function placeOrder(request: APIRequestContext, { lines, ...extra }: { lines: [string, number, number][] } & Record<string, unknown>) {
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), isNamed);
    const products = await Promise.all(lines.map(([name]) => createProduct(request, { name: unique(name) })));
    const placed = await readJson(await request.post('/api/supplier-orders', { data: {
        supplierId: supplier.id,
        orderedOn: '2026-09-01',
        supplierReference: 'REF-471',
        lines: lines.map(([, quantity, totalPrice], index) => ({ productId: products[index]?.id, variant: null, quantity, totalPrice })),
        ...extra,
    } }), hasId);
    const order = { id: placed.id, ...(await readJson(await request.get(`/api/supplier-orders/${placed.id}`), isSupplierOrder)) };
    return { order, supplier, products };
}

const columnTitles = (page: Page) => page.getByRole('columnheader').allTextContents();

test('the list gives lines their own column and sums the listed orders, unless currencies are mixed', async ({ page, request }) => {
    const { supplier } = await placeOrder(request, { lines: [['Autocollant', 10, 10_000], ['Badge', 5, 15_200]] });
    await placeOrder(request, { lines: [['Poster', 2, 4_000]], currency: 'USD', exchangeRate: 0.9 });

    await page.goto('/supplier-orders?status=all');
    await expect(page.locator('.list-toolbar__count')).toContainText(/\d+ commandes? fournisseur/);
    const row = page.getByRole('row').filter({ hasText: supplier.name });
    const headers = await columnTitles(page);
    expect(headers.indexOf('Lignes')).toBe(headers.indexOf('Articles') - 1);
    await expect(row.getByRole('cell').nth(headers.indexOf('Lignes'))).toHaveText('2');
    await expect(row.getByRole('cell').nth(headers.indexOf('Statut'))).toHaveText('Commandée');
    await expect(page.locator('.list-toolbar__count')).not.toContainText('·');
});

test('the list total follows the filter', async ({ page, request }) => {
    const { order } = await placeOrder(request, { lines: [['Autocollant', 10, 25_200]] });
    await placeOrder(request, { lines: [['Badge', 4, 28_240]] });
    await request.post(`/api/supplier-orders/${order.id}/reception`, { data: { lines: [{ lineId: order.lines[0]?.id, received: 10 }] } });

    await page.goto('/supplier-orders?status=all');
    await expect(page.locator('.list-toolbar__count')).toContainText('2 commandes fournisseur · 534,40');
    await page.getByRole('button', { name: 'Reçues' }).click();
    await expect(page.locator('.list-toolbar__count')).toContainText('1 commande fournisseur · 252,00');
});

test('an order without fees shows one Total column and its total once', async ({ page, request }) => {
    const { order } = await placeOrder(request, { lines: [['Autocollant', 10, 10_000], ['Badge', 5, 15_200]] });

    await page.goto(`/supplier-orders/${order.id}`);
    await expect(page.getByRole('heading', { level: 1, name: order.reference })).toBeVisible();
    await expect(page.locator('.app-layout__titleline')).toContainText('Commandée');
    await expect(page.locator('.supplier-order-page__facts')).toContainText('REF-471');
    expect(await columnTitles(page)).toEqual(['Produit', 'Commandé', 'Coût unitaire', 'Total']);
    await expect(page.locator('.money', { hasText: '252,00' })).toHaveCount(1);
    await expect(page.getByRole('row').filter({ hasText: 'Total payé' })).toContainText('15');
});

test('an order with a discount and delivery fees shows the shares and a breakdown that adds up', async ({ page, request }) => {
    const { order } = await placeOrder(request, { lines: [['Autocollant', 10, 10_000], ['Badge', 5, 15_200]], discount: 1_000, deliveryFees: 500 });

    await page.goto(`/supplier-orders/${order.id}`);
    expect(await columnTitles(page)).toEqual(['Produit', 'Commandé', 'Coût unitaire', 'Prix', 'Remise', 'Frais', 'Coût total']);
    await expect(page.getByRole('row').filter({ hasText: 'Produits' })).toContainText('252,00');
    await expect(page.getByRole('row').filter({ hasText: /^Remise/ })).toContainText('10,00');
    await expect(page.getByRole('row').filter({ hasText: 'Livraison' })).toContainText('5,00');
    await expect(page.getByRole('row').filter({ hasText: 'Total payé' })).toContainText('247,00');
});

test('a received order with a gap shows what came, the gap and the planned unit cost', async ({ page, request }) => {
    const { order } = await placeOrder(request, { lines: [['Autocollant', 10, 500]] });
    await request.post(`/api/supplier-orders/${order.id}/reception`, { data: { lines: [{ lineId: order.lines[0]?.id, received: 8 }] } });

    await page.goto(`/supplier-orders/${order.id}`);
    expect(await columnTitles(page)).toEqual(['Produit', 'Commandé', 'Reçu', 'Coût unitaire', 'Total']);
    const row = page.getByRole('row').filter({ hasText: 'Autocollant' });
    await expect(row).toContainText('8');
    await expect(row).toContainText('-2');
    await expect(row).toContainText('prévu 0,50');
    await expect(page.getByRole('row').filter({ hasText: 'Total payé' })).toContainText('10');
});

test('an order in dollars keeps its exchange rate and its euro amount in the footer', async ({ page, request }) => {
    const { order } = await placeOrder(request, { lines: [['Poster', 10, 10_000]], currency: 'USD', exchangeRate: 0.9 });

    await page.goto(`/supplier-orders/${order.id}`);
    await expect(page.getByRole('row').filter({ hasText: 'Total payé' })).toContainText('100,00');
    await expect(page.getByRole('row').filter({ hasText: 'Taux de change' })).toContainText(/1 \$ = 0,9 €.*soit 90,00/);
});

test('on a phone a supplier order keeps its meta line and footer inside the page', async ({ page, request }) => {
    await page.setViewportSize(SIZES.phone);
    const { order } = await placeOrder(request, { lines: [['Autocollant', 10, 10_000], ['Badge', 5, 15_200]], discount: 1_000, deliveryFees: 500 });

    await page.goto(`/supplier-orders/${order.id}`);
    await expect(page.getByRole('row').filter({ hasText: 'Total payé' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await expect(page.getByRole('button', { name: 'Modifier', exact: true })).toBeInViewport();
});
