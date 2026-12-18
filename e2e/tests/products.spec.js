import { test, expect } from './support/test.js';
import { rowAction } from './support/rowActions.js';
import { pickOption } from './support/multiSelect.js';
import { choose } from './support/select.js';
import { fillDate } from './support/date.js';
import { unique, uniqueTypeCode } from './support/unique.js';
import { createCollectionProduct, createEvent, createProduct, createType, defineVariants } from './support/api.js';

const uniqueCode = (prefix) => `${prefix}${Date.now().toString(36)}${Math.floor(Math.random() * 1000)}`.toUpperCase();

test('create a product with variants and a suggested reference, then change its selling price and reference; its buying price comes from stock', async ({ page, request }) => {
    const type = await createType(request, unique('Textile'), { variants: ['Mousse', 'Fougère'] });
    const name = unique('T-shirt');
    const displayName = `${type.name} ${name}`;
    const reference = uniqueCode('TSH-');

    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau produit' });
    const form = dialog.locator('form');
    await expect(dialog).toHaveAccessibleDescription('Sans type · produit unique');
    await choose(page, form.getByRole('combobox', { name: 'Type' }), type.name);
    await form.getByLabel('Nom').fill(name);
    await form.getByRole('button', { name: 'Référence et stock' }).click();
    await expect(form.getByLabel('Référence')).toHaveValue(new RegExp(`^${type.code}-TSH`));
    await form.getByLabel(/^Prix .+ principal$/).fill('20');
    await form.getByRole('button', { name: 'Mousse', exact: true }).click();
    await form.getByRole('button', { name: 'Fougère', exact: true }).click();
    await expect(form.getByRole('button', { name: 'Fougère', exact: true })).toHaveAttribute('data-state', 'on');
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();

    await expect(page.getByTestId('toast')).toContainText(`Produit « ${displayName} » ajouté.`);
    await page.getByLabel('Rechercher un produit').fill(name);
    const row = page.getByRole('row').filter({ hasText: name });
    await expect(row).toContainText('Mousse, Fougère');
    await expect(row).toContainText('0,00');

    await expect(page.getByRole('dialog')).toHaveCount(0);

    await rowAction(page, displayName, 'Modifier');
    const edit = page.getByRole('dialog', { name: 'Modifier le produit' });
    await expect(edit.getByLabel('Nom')).toHaveValue(name);
    await edit.getByRole('button', { name: 'Référence et stock' }).click();
    await expect(edit.getByLabel('Référence')).toHaveValue(new RegExp(`^${type.code}-TSH`));
    await expect(edit.getByText('Pas encore acheté')).toBeVisible();
    await edit.getByLabel('Référence').fill(reference);
    await edit.getByLabel(/^Prix .+ principal$/).fill('25');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(page.getByTestId('toast').last()).toContainText('mis à jour');
    await expect(row).toContainText('25,00');
    await expect(row).toContainText(reference);
});

test('shows validation errors inline', async ({ page }) => {
    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const form = page.getByRole('dialog').locator('form');
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();

    await expect(form.getByText('Le nom est obligatoire.')).toBeVisible();
    await expect(form.getByRole('group', { name: 'Type', exact: true }).getByRole('alert')).toBeVisible();
});

test('a reference error opens the reference section and focuses its field', async ({ page, request }) => {
    const type = await createType(request, unique('Carte'));
    await page.route('**/api/products', (route) => (route.request().method() === 'POST'
        ? route.fulfill({ status: 422, json: { detail: 'Invalide', violations: [{ propertyPath: 'reference', title: 'Référence déjà utilisée.' }] } })
        : route.fallback()));

    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau produit' }).locator('form');
    await choose(page, form.getByRole('combobox', { name: 'Type' }), type.name);
    await form.getByLabel('Nom').fill(unique('Héron'));
    await form.getByLabel(/^Prix .+ principal$/).fill('5');
    await expect(form.getByLabel('Référence')).toBeHidden();
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();

    await expect(form.getByText('1 champ à corriger.')).toBeVisible();
    await expect(form.getByLabel('Référence')).toBeFocused();
});

test('nature is a segmented choice and secondary channels follow the main price while empty', async ({ page, request }) => {
    const shop = unique('Boutique');
    await request.post('/api/sales-channels', { data: { name: shop, kind: 'online' } });

    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau produit' }).locator('form');
    await expect(form.getByText('Article : vendu sur les canaux, avec un prix')).toBeVisible();
    await expect(form.getByLabel(`Prix ${shop}`)).toBeVisible();
    await expect(form.getByText(/^suit /)).toBeVisible();
    await form.getByLabel(`Prix ${shop}`).fill('7');
    await form.getByLabel(`Prix ${shop}`).press('Tab');
    await expect(form.getByText(/^suit /)).toHaveCount(0);

    await form.getByRole('radio', { name: /^Fourniture/ }).click();
    await expect(form.getByText('Fourniture : suivie en stock, jamais vendue')).toBeVisible();
    await expect(form.getByLabel(/^Prix /)).toHaveCount(0);
});

test('create a type inline with its colour and display products as "Type Nom"', async ({ page, request }) => {
    const typeName = unique('Print');

    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau produit' }).locator('form');
    await form.getByRole('button', { name: 'Nouveau type de produit' }).click();
    await form.getByLabel('Nom du nouveau type').fill(typeName);
    await form.getByRole('option', { name: 'Framboise' }).click();
    await form.getByRole('button', { name: 'Créer', exact: true }).click();
    await expect(form.getByRole('combobox', { name: 'Type' })).toHaveText(typeName);
    const types = await (await request.get('/api/product-types')).json();
    expect(types.find((type) => type.name === typeName).color).toBe('#a3485a');

    await form.getByLabel('Nom').fill('Forêt');
    await expect(page.getByRole('dialog', { name: 'Nouveau produit' })).toHaveAccessibleDescription(`${typeName} Forêt · produit unique`);
    await form.getByLabel(/^Prix .+ principal$/).fill('15');
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();

    await expect(page.getByTestId('toast')).toContainText(`Produit « ${typeName} Forêt » ajouté.`);
    await page.getByLabel('Rechercher un produit').fill(`${typeName} Forêt`);
    await expect(page.getByRole('row').filter({ hasText: `${typeName} Forêt` })).toContainText(typeName);
});

test('shift + click selects every product between two checkboxes', async ({ page, request }) => {
    const type = await createType(request, unique('Plage'));
    for (const name of ['Algue', 'Bigorneau', 'Coquillage', 'Dune']) {
        await createProduct(request, { name, type });
    }

    await page.goto('/products');
    await pickOption(page, 'Type', type.name);
    await page.getByRole('checkbox', { name: `Sélectionner ${type.name} Algue` }).click();
    await page.getByRole('checkbox', { name: `Sélectionner ${type.name} Coquillage` }).click({ modifiers: ['Shift'] });

    await expect(page.getByRole('region', { name: 'Sélection' })).toContainText('3 produits sélectionnés');
    await expect(page.getByRole('checkbox', { name: `Sélectionner ${type.name} Bigorneau` })).toBeChecked();
    await expect(page.getByRole('checkbox', { name: `Sélectionner ${type.name} Dune` })).not.toBeChecked();
});

test('filter by type and edit the selection in batch', async ({ page, request }) => {
    const sticker = await createType(request, unique('Sticker'));
    const mousse = await createProduct(request, { name: 'Mousse', sellingPrice: 400, type: sticker });
    const fougere = await createProduct(request, { name: 'Fougère', sellingPrice: 450, type: sticker });
    await defineVariants(request, sticker, ['Mat', 'Brillant']);
    const other = await createProduct(request, { name: unique('Print'), sellingPrice: 1_500 });

    await page.goto('/products');
    await pickOption(page, 'Type', sticker.name);
    await expect(page.getByRole('row').filter({ hasText: other.displayName })).toHaveCount(0);
    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).check();
    await expect(page.getByRole('region', { name: 'Sélection' })).toContainText('2 produits sélectionnés');

    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    const batch = page.getByRole('dialog', { name: 'Modifier la sélection' });
    await expect(batch).toHaveAccessibleDescription('2 produits · ce qui reste vide ne change pas');
    await expect(batch.getByRole('group', { name: 'Variantes à retirer' })).toHaveCount(0);
    await batch.getByLabel(/^Prix .+ principal$/).fill('5');
    await batch.getByRole('spinbutton', { name: 'Alerte stock bas' }).fill('2');
    await batch.getByRole('group', { name: 'Variantes à ajouter' }).getByRole('button', { name: 'Brillant' }).click();
    await batch.getByRole('button', { name: 'Appliquer à 2 produits' }).click();

    await expect(page.getByTestId('toast')).toContainText('2 produits mis à jour.');
    for (const product of [mousse, fougere]) {
        const row = page.getByRole('row').filter({ hasText: product.displayName });
        await expect(row).toContainText('5,00');
        await expect(row).toContainText('Brillant');
    }
    const listed = await (await request.get('/api/products')).json();
    expect(listed.filter((product) => [mousse.id, fougere.id].includes(product.id)).map((product) => product.lowStockThreshold)).toEqual([2, 2]);

    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).check();
    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    const toAdd = batch.getByRole('group', { name: 'Variantes à ajouter' });
    await expect(toAdd.getByRole('button', { name: 'Mat' })).toBeVisible();
    await expect(toAdd.getByRole('button', { name: 'Brillant' })).toHaveCount(0);
});

test('tick, search, tick again and edit both products in batch', async ({ page, request }) => {
    const type = await createType(request, unique('Badge'));
    const lune = await createProduct(request, { name: 'Lune', type });
    const soleil = await createProduct(request, { name: 'Soleil', type });

    await page.goto('/products');
    await pickOption(page, 'Type', type.name);
    const search = page.getByRole('searchbox', { name: 'Rechercher un produit' });
    const bar = page.getByRole('region', { name: 'Sélection' });
    await search.fill('Lune');
    await page.getByRole('checkbox', { name: `Sélectionner ${lune.displayName}` }).check();
    await search.fill('Soleil');
    await expect(bar).toContainText('1 produit sélectionné, dont 1 masqué par les filtres');
    await page.getByRole('checkbox', { name: `Sélectionner ${soleil.displayName}` }).check();
    await expect(bar).toContainText('2 produits sélectionnés, dont 1 masqué par les filtres');
    await expect(search).toBeVisible();

    await bar.getByRole('button', { name: 'Modifier les produits' }).click();
    const batch = page.getByRole('dialog', { name: 'Modifier la sélection' });
    await batch.getByLabel(/^Prix .+ principal$/).fill('7');
    await batch.getByRole('button', { name: 'Appliquer à 2 produits' }).click();

    await expect(page.getByTestId('toast')).toContainText('2 produits mis à jour.');
    const listed = await (await request.get('/api/products')).json();
    expect(listed.filter((product) => [lune.id, soleil.id].includes(product.id)).map((product) => product.sellingPrice)).toEqual([700, 700]);
});

test('filter by collection, keep it on reload and remove it from its tag', async ({ page, request }) => {
    const collection = unique('Sous-bois');
    const { id } = await (await request.post('/api/design-collections', { data: { name: collection, description: '' } })).json();
    const inside = await createCollectionProduct(request, id);
    const outside = await createProduct(request);

    await page.goto('/products');
    await pickOption(page, 'Collection', collection);
    await expect(page.getByRole('row').filter({ hasText: inside.name })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: outside.displayName })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: inside.name })).toContainText(collection);

    await page.reload();
    await expect(page.getByRole('row').filter({ hasText: inside.name })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: outside.displayName })).toHaveCount(0);

    await page.getByRole('button', { name: `Retirer Collection : ${collection}` }).click();
    await expect(page.getByRole('row').filter({ hasText: outside.displayName })).toBeVisible();
});

test('a long collection name shows whole, without cutting the page', async ({ page, request }) => {
    const collection = unique('Collection au nom très long').padEnd(30, 'x');
    const { id } = await (await request.post('/api/design-collections', { data: { name: collection, description: '' } })).json();
    const product = await createCollectionProduct(request, id);

    await page.goto('/products');
    const cell = page.getByRole('row').filter({ hasText: product.name }).getByRole('cell', { name: collection });
    await expect(cell).toBeVisible();
    expect(await cell.evaluate((td) => td.scrollWidth <= td.clientWidth)).toBe(true);
    await page.setViewportSize({ width: 1280, height: 900 });
    expect(await page.getByRole('table').evaluate((table) => table.offsetWidth - table.closest('.data-table__scroll').clientWidth)).toBeLessThanOrEqual(0);
    expect(await cell.evaluate((td) => td.offsetHeight)).toBeLessThanOrEqual(52);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});

test('the pagination keeps the margin of its card at every width', async ({ page, request }) => {
    for (let index = 0; index < 21; index++) await createProduct(request);

    for (const width of [1440, 1280, 390]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/products');
        const margins = await page.locator('.table-pagination').evaluate((pagination) => {
            const card = pagination.closest('.card').getBoundingClientRect();
            const own = pagination.getBoundingClientRect();
            return [own.left - card.left, card.right - own.right].map(Math.round);
        });
        expect(margins).toEqual([25, 25]);
    }
});

test('the list shows the main channel price alone and the sales last', async ({ page, request }) => {
    const shop = unique('Boutique');
    await request.post('/api/sales-channels', { data: { name: shop, kind: 'online' } });
    await createProduct(request);

    await page.goto('/products');
    const headers = page.getByRole('columnheader');
    await expect(headers.filter({ hasText: shop })).toHaveCount(0);
    await expect(headers.filter({ hasText: /^Ventes \d{4}$/ })).toHaveCount(1);
    const names = (await headers.allInnerTexts()).map((name) => name.trim());
    expect(names.slice(1, 5)).toEqual(['Nom', 'Type', 'Collection', 'Variantes']);
    expect(names.at(-2)).toMatch(/^Ventes \d{4}$/);
});

test('the batch price date explains itself in a popover and a channel price opens its fields', async ({ page, request }) => {
    const type = await createType(request, unique('Carte'));
    await createProduct(request, { name: 'Héron', sellingPrice: 300, type });
    const shop = unique('Boutique');
    await request.post('/api/sales-channels', { data: { name: shop, kind: 'online' } });

    await page.goto('/products');
    await pickOption(page, 'Type', type.name);
    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).check();
    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    const batch = page.getByRole('dialog', { name: 'Modifier la sélection' });
    await expect(batch.getByText('vide : dès maintenant')).toBeVisible();
    const info = batch.getByRole('button', { name: 'À propos de Prix à partir du' });
    await info.click();
    await expect(page.getByText(/Une date passée ajoute le prix à l'historique/)).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByText(/Une date passée ajoute le prix à l'historique/)).toHaveCount(0);
    await expect(info).toBeFocused();

    await expect(batch.getByLabel('Nouveau prix')).toHaveCount(0);
    await choose(page, batch.getByRole('combobox', { name: "Prix d'un canal" }), shop);
    await expect(batch.getByRole('combobox', { name: 'Nouveau prix' })).toBeVisible();
});

test('a batch price can start on a past day, kept in the price history', async ({ page, request }) => {
    const type = await createType(request, unique('Carte'));
    const card = await createProduct(request, { name: 'Héron', sellingPrice: 300, type });
    const since = new Date(Date.now() - 10 * 86_400_000).toISOString().slice(0, 10);

    await page.goto('/products');
    await pickOption(page, 'Type', type.name);
    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).check();
    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    const batch = page.getByRole('dialog', { name: 'Modifier la sélection' });
    await batch.getByLabel(/^Prix .+ principal$/).fill('3,50');
    await fillDate(batch.getByRole('group', { name: 'Prix à partir du' }), since);
    await batch.getByRole('button', { name: 'Appliquer à 1 produit' }).click();
    await expect(page.getByTestId('toast')).toContainText('1 produit mis à jour.');

    const detail = await (await request.get(`/api/products/${card.id}`)).json();
    expect(detail.priceHistory.map((change) => [change.price, change.sinceDay])).toContainEqual([350, since]);
});

test('long lists are paginated', async ({ page, request }) => {
    const type = await createType(request, unique('Carte'));
    for (let i = 1; i <= 25; i++) {
        await createProduct(request, { name: `Modèle ${String(i).padStart(2, '0')}`, sellingPrice: 300, type });
    }

    await page.goto('/products');
    await pickOption(page, 'Type', type.name);

    const pagination = page.getByRole('navigation', { name: 'Pagination' });
    await expect(pagination).toContainText('1–20 sur 25');
    await expect(page.getByRole('row')).toHaveCount(21);
    await pagination.getByRole('button', { name: 'Page suivante' }).click();
    await expect(pagination).toContainText('21–25 sur 25');
    await expect(page.getByRole('row').filter({ hasText: `${type.name} Modèle 25` })).toBeVisible();
    await expect(pagination.getByRole('button', { name: 'Page 2' })).toHaveAttribute('aria-current', 'page');

    await page.getByRole('link', { name: `${type.name} Modèle 25` }).click();
    await expect(page.getByRole('heading', { level: 1, name: `${type.name} Modèle 25` })).toBeVisible();
    await page.locator('.back-link').click();
    await expect(pagination).toContainText('21–25 sur 25');

    await choose(page, pagination.getByRole('combobox', { name: 'Par page' }), '50');
    await expect(page.getByRole('row')).toHaveCount(26);
    await expect(pagination).toContainText('1–25 sur 25');
});

test('the dashboard leads to the products never bought', async ({ page, request }) => {
    const unknown = await createProduct(request, { name: unique('Mystère'), sellingPrice: 1_000, buyingPrice: 0 });
    const known = await createProduct(request, { name: unique('Connu'), sellingPrice: 1_000, buyingPrice: 400 });
    const event = await createEvent(request);
    const order = await request.post('/api/orders', { data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: known.id, variant: null, quantity: 1 }] } });
    expect(order.status()).toBe(201);

    await page.goto('/dashboard');
    await page.getByRole('region', { name: 'À traiter' }).getByRole('link', { name: "Voir les articles sans coût d'achat" }).click();

    const missingCost = page.getByRole('button', { name: /sans coût d'achat/ });
    await expect(missingCost).toHaveAttribute('data-state', 'on');
    await page.getByLabel('Rechercher un produit').fill(unknown.name);
    await expect(page.getByRole('row').filter({ hasText: unknown.name })).toBeVisible();
    await page.getByLabel('Rechercher un produit').fill(known.name);
    await expect(page.getByRole('row').filter({ hasText: known.name })).toHaveCount(0);

    await missingCost.click();
    const row = page.getByRole('row').filter({ hasText: known.name });
    await expect(row).toContainText('4,00');
});

test('the dashboard counts the articles and the supplies without cost apart, each count leading to its own list', async ({ page, request }) => {
    const article = await createProduct(request, { name: unique('Article') });
    const supply = await createProduct(request, { name: unique('Pochette'), kind: 'supply' });
    const event = await createEvent(request);
    const order = await request.post('/api/orders', { data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: article.id, variant: null, quantity: 1 }] } });
    expect(order.status()).toBe(201);
    const todo = page.getByRole('region', { name: 'À traiter' });

    await page.goto('/dashboard');
    await expect(todo).toContainText('1 article sans coût d\'achat');
    await expect(todo).toContainText('1 fourniture sans coût d\'achat');

    await todo.getByRole('link', { name: "Voir les articles sans coût d'achat" }).click();
    await expect(page.getByRole('row')).toHaveCount(2);
    await expect(page.getByRole('row').filter({ hasText: article.name })).toBeVisible();

    await page.goto('/dashboard');
    await todo.getByRole('link', { name: "Voir les fournitures sans coût d'achat" }).click();
    await expect(page.getByRole('row')).toHaveCount(2);
    await expect(page.getByRole('row').filter({ hasText: supply.name })).toBeVisible();
});

test('delete a product', async ({ page, request }) => {
    const doomed = await createProduct(request, { name: unique('Obsolète') });

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(doomed.name);
    await rowAction(page, doomed.name, 'Supprimer');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le produit' }).click();

    await expect(page.getByTestId('toast')).toContainText(`Produit « ${doomed.name} » supprimé.`);
    await expect(page.getByRole('row').filter({ hasText: doomed.name })).toHaveCount(0);
});

test('create a product type with a colour and a suggested code, then rename it, change its code and give it a custom colour offered to other types', async ({ page, request }) => {
    const name = unique('Carte');
    const renamed = unique('Affiche');
    const code = uniqueTypeCode();

    await page.goto('/products');
    await page.getByRole('button', { name: 'Types de produit' }).click();
    const types = page.getByRole('dialog', { name: 'Types de produit' });
    await types.getByRole('button', { name: 'Ajouter un type' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau type de produit' });
    await dialog.getByRole('textbox', { name: /^Nom/ }).fill(name);
    await dialog.getByRole('button', { name: 'Code et affichage' }).click();
    await expect(dialog.getByRole('textbox', { name: /^Code/ })).toHaveValue(/^CAR\d*$/);
    await dialog.getByRole('option', { name: 'Sarcelle' }).click();
    await dialog.getByRole('button', { name: 'Créer le type' }).click();
    await expect(page.getByTestId('toast')).toContainText(`Type « ${name} » créé.`);
    await expect(types.getByRole('row').filter({ hasText: name })).toBeVisible();

    await types.getByRole('button', { name: `Modifier le type ${name}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier le type' });
    await expect(edit.getByRole('option', { name: 'Sarcelle' })).toHaveAttribute('aria-selected', 'true');
    await edit.getByRole('textbox', { name: /^Nom/ }).fill(renamed);
    await edit.getByRole('button', { name: 'Code et affichage' }).click();
    await edit.getByRole('textbox', { name: /^Code/ }).clear();
    await edit.getByRole('textbox', { name: /^Code/ }).fill(code.toLowerCase());
    await edit.getByRole('button', { name: 'Couleur personnalisée' }).click();
    const custom = page.getByRole('dialog', { name: 'Couleur personnalisée' });
    await custom.getByLabel('Code hexadécimal').fill('#123abc');
    await custom.getByLabel('Code hexadécimal').press('Enter');
    await custom.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(edit.getByRole('option', { name: 'Personnalisée #123ABC' })).toHaveAttribute('aria-selected', 'true');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(page.getByTestId('toast').filter({ hasText: `Type « ${renamed} » modifié.` })).toBeVisible();
    await expect(types).toContainText(renamed);
    const saved = (await (await request.get('/api/product-types')).json()).find((type) => type.name === renamed);
    expect(saved.color).toBe('#123abc');
    expect(saved.code).toBe(code);

    await types.getByRole('button', { name: 'Ajouter un type' }).click();
    await expect(page.getByRole('dialog', { name: 'Nouveau type de produit' }).getByRole('option', { name: 'Personnalisée #123ABC' })).toBeVisible();
});

test('delete the selected products', async ({ page, request }) => {
    const type = await createType(request, unique('Badge'));
    const [first, second, kept] = [
        await createProduct(request, { name: 'Lune', type }),
        await createProduct(request, { name: 'Soleil', type }),
        await createProduct(request, { name: 'Étoile', type }),
    ];

    await page.goto('/products');
    await pickOption(page, 'Type', type.name);
    await page.getByRole('checkbox', { name: `Sélectionner ${first.displayName}` }).check();
    await page.getByRole('checkbox', { name: `Sélectionner ${second.displayName}` }).check();
    await page.getByRole('region', { name: 'Sélection' }).getByRole('button', { name: 'Supprimer les produits' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer 2 produits' }).click();

    await expect(page.getByTestId('toast')).toContainText('2 produits supprimés.');
    await expect(page.getByRole('row').filter({ hasText: first.displayName })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: second.displayName })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: kept.displayName })).toBeVisible();
});

test('a supply is stocked like a product but never priced nor sold', async ({ page, request }) => {
    const type = await createType(request, unique('Emballage'));
    const name = unique('Pochette');

    await page.goto('/products');
    await page.getByRole('group', { name: 'Articles ou fournitures' }).getByRole('button', { name: 'Fournitures' }).click();
    await page.getByRole('button', { name: 'Nouvelle fourniture' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle fourniture' }).locator('form');
    await expect(form.getByRole('radio', { name: /^Fourniture/ })).toBeChecked();
    await expect(form.getByLabel(/^Prix /)).toHaveCount(0);
    await choose(page, form.getByRole('combobox', { name: 'Type' }), type.name);
    await form.getByLabel('Nom').fill(name);
    await form.getByRole('button', { name: 'Ajouter la fourniture' }).click();
    await expect(page.getByTestId('toast')).toContainText(name);

    await page.getByLabel('Rechercher un produit').fill(name);
    await expect(page.getByRole('row').filter({ hasText: name })).toBeVisible();
    await expect(page.getByRole('columnheader', { name: 'Marge' })).toHaveCount(0);

    await page.getByRole('group', { name: 'Articles ou fournitures' }).getByRole('button', { name: 'Articles' }).click();
    await page.getByLabel('Rechercher un produit').fill(name);
    await expect(page.getByRole('row').filter({ hasText: name })).toHaveCount(0);
});

test('a refused archive shows the reason in an error toast and keeps the product', async ({ page, request }) => {
    const product = await createProduct(request);
    const reason = 'Ce produit ne peut pas être archivé.';
    await page.route(`**/api/products/${product.id}/archive`, (route) => route.fulfill({
        status: 422,
        contentType: 'application/json',
        body: JSON.stringify({ detail: reason }),
    }));

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await rowAction(page, product.displayName, 'Archiver');

    await expect(page.getByTestId('toast')).toContainText(reason);
    await expect(page.getByRole('row').filter({ hasText: product.name })).toBeVisible();
});

test('archiving a product offers an undo that brings it back', async ({ page, request }) => {
    const product = await createProduct(request);

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await rowAction(page, product.displayName, 'Archiver');

    const toast = page.getByTestId('toast').filter({ hasText: 'archivé' });
    await expect(toast).toContainText(product.displayName);
    await expect(page.getByRole('row').filter({ hasText: product.name })).toHaveCount(0);

    await toast.getByRole('button', { name: 'Annuler' }).click();
    await expect(page.getByTestId('toast').filter({ hasText: 'désarchivé' })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: product.name })).toBeVisible();
});

test('the batch edit dialog closes at once when nothing was typed and asks before dropping typed input', async ({ page, request }) => {
    const type = await createType(request, unique('Sticker'));
    await createProduct(request, { name: 'Mousse', sellingPrice: 400, type });

    await page.goto('/products');
    await pickOption(page, 'Type', type.name);
    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).check();
    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    const dialog = page.getByRole('dialog', { name: 'Modifier la sélection' });
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('alertdialog')).toHaveCount(0);

    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    await dialog.getByRole('spinbutton', { name: 'Alerte stock bas' }).fill('3');
    await dialog.getByRole('spinbutton', { name: 'Alerte stock bas' }).press('Tab');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('alertdialog', { name: 'Abandonner la saisie ?' })).toBeVisible();
});

test('the type filter picks several types, shows them as tags and keeps them in the URL', async ({ page, request }) => {
    const print = await createType(request, unique('Print'));
    const sticker = await createType(request, unique('Sticker'));
    const badge = await createType(request, unique('Badge'));
    const inPrint = await createProduct(request, { name: 'Forêt', type: print });
    const inSticker = await createProduct(request, { name: 'Rivière', type: sticker });
    const inBadge = await createProduct(request, { name: 'Dune', type: badge });

    await page.goto('/products');
    await pickOption(page, 'Type', print.name);
    await pickOption(page, 'Type', sticker.name);

    await expect(page.getByRole('row').filter({ hasText: inPrint.displayName })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: inSticker.displayName })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: inBadge.displayName })).toHaveCount(0);
    await expect(page.getByRole('list', { name: 'Filtres appliqués' })).toContainText(`Type : ${print.name}`);
    await expect(page.getByRole('list', { name: 'Filtres appliqués' })).toContainText(`Type : ${sticker.name}`);
    await expect(page).toHaveURL(new RegExp(`type=${print.id}.*type=${sticker.id}|type=${sticker.id}.*type=${print.id}`));

    await page.reload();
    await expect(page.getByRole('row').filter({ hasText: inBadge.displayName })).toHaveCount(0);

    await page.getByRole('button', { name: `Retirer Type : ${print.name}` }).click();
    await expect(page.getByRole('row').filter({ hasText: inPrint.displayName })).toHaveCount(0);
    await page.getByRole('button', { name: 'Tout effacer' }).click();
    await expect(page.getByRole('row').filter({ hasText: inBadge.displayName })).toBeVisible();
});

test('filters that hide every product say so and can be cleared', async ({ page, request }) => {
    const product = await createProduct(request);

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill('zzzz-introuvable');
    await expect(page.getByText('Aucun produit ne correspond aux filtres.')).toBeVisible();
    await page.getByRole('button', { name: 'Effacer les filtres' }).click();
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await expect(page.getByRole('row').filter({ hasText: product.name })).toBeVisible();
});
