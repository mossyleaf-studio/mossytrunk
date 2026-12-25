import { isListedCategories, isListedProducts } from './support/views.ts';
import { checked, isText, listOf, shaped, present, readJson } from './support/json.ts';
import { boxOf } from './support/box.ts';
import { test, expect } from './support/test.ts';
import { clearFilter, pickOption } from './support/multiSelect.ts';
import { choose } from './support/select.ts';
import { unique, uniqueCategoryCode } from './support/unique.ts';
import { createProduct, createCategory, restock } from './support/api.ts';

test('a category owns its variants: rename one everywhere, then filter products by variant with the stock of those variants', async ({ page, request }) => {
    const print = unique('Print');

    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    const categories = page.getByRole('dialog', { name: 'Catégories' });
    await categories.getByRole('button', { name: 'Ajouter une catégorie' }).click();
    const creation = page.getByRole('dialog', { name: 'Nouvelle catégorie' });
    await creation.getByRole('textbox', { name: /^Nom/ }).fill(print);
    for (const variant of ['A5', 'A4', 'A3']) {
        await creation.getByLabel('Nouvelle variante').fill(variant);
        await creation.getByLabel('Nouvelle variante').press('Enter');
    }
    await creation.getByRole('button', { name: 'Code et affichage' }).click();
    await creation.getByRole('textbox', { name: /^Code/ }).clear();
    await creation.getByRole('textbox', { name: /^Code/ }).fill(uniqueCategoryCode());
    await expect(creation.getByRole('switch', { name: 'Préfixer le nom des produits' })).toBeChecked();
    await expect(creation.getByText(`Ses produits s'affichent « ${print} Forêt ».`)).toBeVisible();
    await creation.getByRole('button', { name: 'Créer la catégorie' }).click();
    await expect(page.getByTestId('toast')).toContainText(`Catégorie « ${print} » créée.`);
    await expect(categories.getByRole('row').filter({ hasText: print })).toContainText('A5 · A4 · A3');

    await categories.getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la catégorie' });
    await edit.getByRole('button', { name: 'Renommer A4', exact: true }).click();
    await edit.getByRole('textbox', { name: 'Nouveau nom de A4' }).fill('A4+');
    await edit.getByRole('textbox', { name: 'Nouveau nom de A4' }).press('Tab');
    await expect(page.getByTestId('toast').last()).toContainText('Variante « A4 » renommée « A4+ »');
    await expect(edit.getByRole('button', { name: 'Renommer A4+' })).toBeVisible();
    await expect(edit.getByRole('button', { name: 'Renommer A4', exact: true })).toHaveCount(0);
    await edit.getByRole('button', { name: 'Toutes les catégories' }).click();
    await expect(categories.getByRole('row').filter({ hasText: print })).toContainText('A5 · A4+ · A3');
    await page.keyboard.press('Escape');

    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau produit' }).locator('form');
    await choose(page, form.getByRole('combobox', { name: 'Catégorie' }), print);
    await form.getByLabel('Nom').fill('Forêt');
    await form.getByLabel(/^Prix .+ principal$/).fill('15');
    await form.getByRole('button', { name: 'A5', exact: true }).click();
    await form.getByRole('button', { name: 'A3', exact: true }).click();
    await form.getByRole('spinbutton', { name: /^Prix .+ — A3 principal$/ }).fill('15');
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Produit « ${print} Forêt » ajouté.`);

    const categoryList = await readJson(await request.get('/api/categories'), isListedCategories);
    const category = present(categoryList.find((candidate) => candidate.name === print), 'the category');
    expect(category.variants).toEqual(['A5', 'A4+', 'A3']);
    const foret = present((await readJson(await request.get('/api/products'), isListedProducts)).find((product) => product.displayName === `${print} Forêt`), 'the product');
    expect(foret.variants).toEqual(['A5', 'A3']);
    const riviere = await createProduct(request, { name: 'Rivière', sellingPrice: 1_500, variants: ['A4+', 'A3'], category });
    for (const [product, variant, quantity] of [[foret, 'A5', 3], [foret, 'A3', 5], [riviere, 'A4+', 7], [riviere, 'A3', 2]] satisfies [{ id: string }, string, number][]) {
        await restock(request, product, { variant, quantity, totalPaid: quantity * 400 });
    }

    await page.reload();
    await pickOption(page, 'Catégorie', print);
    const rows = page.getByRole('row').filter({ hasText: print });
    await expect(rows).toHaveCount(2);
    const stockOf = (name: string) => page.getByRole('button', { name: `Historique de la réserve de ${print} ${name}` });
    await expect(stockOf('Forêt')).toHaveText('8');
    await expect(stockOf('Rivière')).toHaveText('9');

    await pickOption(page, 'Variante', 'A4+');
    await expect(rows).toHaveCount(1);
    await expect(stockOf('Rivière')).toHaveText('7');

    await pickOption(page, 'Variante', 'A3');
    await expect(rows).toHaveCount(2);
    await expect(stockOf('Forêt')).toHaveText('5');
    await expect(stockOf('Rivière')).toHaveText('9');

    await pickOption(page, 'Variante', 'A4+');
    await expect(stockOf('Forêt')).toHaveText('5');
    await expect(stockOf('Rivière')).toHaveText('2');

    await clearFilter(page, 'Catégorie');
    await expect(page.locator('button.multi-select__trigger').filter({ hasText: /^Variante/ })).toHaveCount(0);
});

test('a category shows its actions on its row, and archiving moves it to the archived ones', async ({ page, request }) => {
    const print = unique('Print');
    await createCategory(request, print);

    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    const categories = page.getByRole('dialog', { name: 'Catégories' });
    const row = categories.getByRole('row').filter({ hasText: print });
    await expect(row.getByRole('button', { name: `Modifier la catégorie ${print}` })).toBeVisible();
    await expect(row.getByRole('button', { name: `Supprimer la catégorie ${print}` })).toBeVisible();

    await row.getByRole('button', { name: `Archiver la catégorie ${print}` }).click();
    await expect(page.getByTestId('toast').last()).toContainText(print);
    await expect(categories.getByRole('row').filter({ hasText: print }).getByRole('button', { name: `Désarchiver la catégorie ${print}` })).toBeVisible();
});

test('on a phone, a category shows its variants and its actions without any sideways scroll', async ({ page, request }) => {
    const name = `${unique('Print')} grand format encadré`;
    const variants = ['A5', 'A4', 'A3', 'A2', 'Carte postale', 'Marque-page'];
    await createCategory(request, name, { variants });
    const archived = await createCategory(request, `${unique('Pochette')} rembourrée à fermeture`, { variants });
    expect((await request.put(`/api/categories/${archived.id}/archive`)).ok()).toBe(true);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    const categories = page.getByRole('dialog', { name: 'Catégories' });
    await expect(categories.getByRole('row').filter({ hasText: name })).toContainText(variants.join(' · '));

    for (const action of [`Modifier la catégorie ${name}`, `Archiver la catégorie ${name}`, `Supprimer la catégorie ${name}`, `Désarchiver la catégorie ${archived.name}`]) {
        const button = categories.getByRole('button', { name: action });
        await button.scrollIntoViewIfNeeded();
        await expect(button).toBeInViewport({ ratio: 1 });
    }
    for (const viewport of await categories.locator('.data-table__viewport').all()) {
        expect(await viewport.evaluate((element) => element.scrollWidth - element.clientWidth)).toBe(0);
    }
});

test('a variant still used by a product cannot be dropped from its category', async ({ page, request }) => {
    const print = unique('Print');
    const category = await createCategory(request, print, { variants: ['A4', 'A3'] });
    await createProduct(request, { name: 'Forêt', variants: ['A3'], category });

    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    await page.getByRole('dialog', { name: 'Catégories' }).getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la catégorie' });
    await edit.getByRole('button', { name: 'Retirer A3' }).click();
    await edit.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(edit.getByRole('alert')).toBeVisible();
    const saved = (await readJson(await request.get('/api/categories'), isListedCategories)).find((candidate) => candidate.name === print);
    expect(saved?.variants).toEqual(['A4', 'A3']);
});

test('typed variants are sold in every combination with the formats, and one can be unticked', async ({ page, request }) => {
    const print = await createCategory(request, unique('Carré'), { variants: ['15x15', '8x8'] });

    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau produit' }).locator('form');
    await choose(page, form.getByRole('combobox', { name: 'Catégorie' }), print.name);
    await form.getByLabel('Nom').fill('Forêt');
    await form.getByLabel(/^Prix .+ principal$/).fill('15');
    await form.getByRole('group', { name: 'Formats', exact: true }).getByRole('button', { name: '8x8' }).click();
    await form.getByRole('spinbutton', { name: /^Prix .+ — 8x8 principal$/ }).fill('15');
    for (const variant of ['vert', 'rouge']) {
        await form.getByRole('textbox', { name: 'Nouvelle variante' }).fill(variant);
        await form.getByRole('textbox', { name: 'Nouvelle variante' }).press('Enter');
    }
    await form.getByRole('button', { name: '8x8 · rouge' }).click();
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Produit « ${print.name} Forêt » ajouté.`);

    const products = await readJson(await request.get('/api/products'), isListedProducts);
    expect(products.find((product) => product.displayName === `${print.name} Forêt`)?.variants).toEqual(['15x15 · vert', '15x15 · rouge', '8x8 · vert']);
});

test('a variant typed and not added is saved with the category, a duplicate blocks one submit', async ({ page }) => {
    const print = unique('Print');
    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    const categories = page.getByRole('dialog', { name: 'Catégories' });
    await categories.getByRole('button', { name: 'Ajouter une catégorie' }).click();
    const creation = page.getByRole('dialog', { name: 'Nouvelle catégorie' });
    await creation.getByRole('textbox', { name: /^Nom/ }).fill(print);
    await creation.getByLabel('Nouvelle variante').fill('A5');
    await creation.getByRole('button', { name: 'Créer la catégorie' }).click();
    const row = categories.getByRole('row').filter({ hasText: print });
    await expect(row).toContainText('A5');

    await categories.getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la catégorie' });
    await edit.getByLabel('Nouvelle variante').fill('A4');
    await edit.getByRole('button', { name: 'Enregistrer la catégorie' }).click();
    await expect(row).toContainText('A5 · A4');

    await categories.getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    await edit.getByLabel('Nouvelle variante').fill('a4');
    await edit.getByRole('button', { name: 'Enregistrer la catégorie' }).click();
    await expect(edit.getByRole('alert')).toContainText('a4');
    await expect(edit.getByLabel('Nouvelle variante')).toHaveValue('');
    await edit.getByRole('button', { name: 'Enregistrer la catégorie' }).click();
    await expect(row).toContainText('A5 · A4');
    await expect(edit).toHaveCount(0);
});

test('the price field clicked with a typed first variant keeps what is typed in it', async ({ page }) => {
    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    await page.getByRole('dialog', { name: 'Catégories' }).getByRole('button', { name: 'Ajouter une catégorie' }).click();
    const creation = page.getByRole('dialog', { name: 'Nouvelle catégorie' });
    await creation.getByRole('spinbutton', { name: 'Prix habituel' }).fill('9');
    await creation.getByLabel('Nouvelle variante').fill('A5');
    await creation.getByRole('spinbutton', { name: 'Prix habituel' }).click();
    await expect(creation.getByRole('spinbutton', { name: 'Prix habituel A5' })).toHaveValue('');
    await page.keyboard.type('12');

    await expect(creation.getByRole('spinbutton', { name: 'Prix habituel A5' })).toHaveValue('12');
    await expect(creation.getByRole('button', { name: /^Renommer / })).toHaveCount(1);
});

test('the message of a duplicate that stops the submit is not under the buttons', async ({ page, request }) => {
    const print = unique('Print');
    await createCategory(request, print, { variants: ['A0', 'A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7'] });
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    await page.getByRole('dialog', { name: 'Catégories' }).getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la catégorie' });
    await expect(edit.getByRole('button', { name: 'Renommer A7' })).toBeVisible();
    await edit.getByLabel('Nouvelle variante').evaluate((input) => input.focus({ preventScroll: true }));
    await page.keyboard.type('a5');
    const submit = await boxOf(edit.getByRole('button', { name: 'Enregistrer la catégorie' }));
    await page.mouse.click(submit.x + submit.width / 2, submit.y + submit.height / 2);

    const alert = edit.getByRole('alert');
    await expect(alert).toBeVisible();
    await expect.poll(() => alert.evaluate((element) => {
        const box = element.getBoundingClientRect();
        return element.contains(document.elementFromPoint(box.x + 4, box.y + box.height / 2));
    })).toBe(true);
});

test('a rename typed and not validated is saved with the category, with its usual price, and a refused one keeps the form open', async ({ page, request }) => {
    const print = unique('Print');
    await createCategory(request, print, { variants: ['A4', 'A5'], usualPrices: { A4: 900, A5: 700 } });
    const saved = async () => (await readJson(await request.get('/api/categories'), isListedCategories)).find((candidate) => candidate.name === print);

    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    const categories = page.getByRole('dialog', { name: 'Catégories' });
    const open = () => categories.getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la catégorie' });
    const save = edit.getByRole('button', { name: 'Enregistrer la catégorie' });

    await open();
    await edit.getByRole('button', { name: 'Renommer A4', exact: true }).click();
    await edit.getByRole('textbox', { name: 'Nouveau nom de A4' }).fill('a5');
    await save.click();
    await expect(edit.getByRole('alert')).toContainText('a5');
    await expect(edit.getByRole('textbox', { name: 'Nouveau nom de A4' })).toHaveValue('a5');
    expect((await saved())?.usualPrices).toEqual({ A4: 900, A5: 700 });

    await edit.getByRole('textbox', { name: 'Nouveau nom de A4' }).fill('A44');
    await save.click();
    await expect(edit).toHaveCount(0);
    expect(await saved()).toMatchObject({ variants: ['A44', 'A5'], usualPrices: { A44: 900, A5: 700 } });

    await open();
    await edit.getByRole('button', { name: 'Renommer A44', exact: true }).click();
    await edit.getByRole('textbox', { name: 'Nouveau nom de A44' }).fill('A · 9');
    await page.keyboard.press('Enter');
    await expect(edit.getByRole('alert')).toContainText('·');
    await expect(edit.getByRole('textbox', { name: 'Nouveau nom de A44' })).toHaveValue('A · 9');
    await edit.getByRole('textbox', { name: 'Nouveau nom de A44' }).press('Escape');
    await save.click();
    await expect(edit).toHaveCount(0);
    expect(await saved()).toMatchObject({ variants: ['A44', 'A5'], usualPrices: { A44: 900, A5: 700 } });

    await open();
    await edit.getByRole('button', { name: 'Renommer A5', exact: true }).click();
    await edit.getByRole('textbox', { name: 'Nouveau nom de A5' }).fill('A55');
    await save.focus();
    await page.keyboard.press('Enter');
    await expect(edit).toHaveCount(0);
    expect(await saved()).toMatchObject({ variants: ['A44', 'A55'], usualPrices: { A44: 900, A55: 700 } });
});

test('on a phone, a refusal naming no field is seen and focused, and a saved rename leaves nothing to discard', async ({ page, request }) => {
    const taken = unique('Affiche');
    const print = unique('Print');
    await createCategory(request, taken);
    await createCategory(request, print, { variants: Array.from({ length: 12 }, (_, index) => `F${index + 1}`) });

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    await page.getByRole('dialog', { name: 'Catégories' }).getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la catégorie' });

    await edit.getByRole('textbox', { name: /^Nom/ }).fill(`${print} bis`);
    await edit.getByRole('button', { name: 'Renommer F1', exact: true }).click();
    await edit.getByRole('textbox', { name: 'Nouveau nom de F1' }).fill('G1');
    await edit.getByRole('textbox', { name: 'Nouveau nom de F1' }).press('Enter');
    await expect(edit.getByRole('button', { name: 'Renommer G1' })).toBeVisible();
    await page.keyboard.press('Escape');
    const discard = page.getByRole('alertdialog');
    await expect(discard).toContainText('Abandonner la saisie ?');
    await page.keyboard.press('Escape');
    await expect(discard).toHaveCount(0);
    await edit.getByRole('textbox', { name: /^Nom/ }).fill(print);
    await page.keyboard.press('Escape');
    await expect(edit).toHaveCount(0);
    await expect(page.getByRole('alertdialog')).toHaveCount(0);

    await page.reload();
    await page.getByRole('button', { name: 'Catégories' }).click();
    await page.getByRole('dialog', { name: 'Catégories' }).getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
    await edit.getByRole('textbox', { name: /^Nom/ }).fill(taken);
    await edit.getByRole('button', { name: 'Enregistrer la catégorie' }).click();
    const alert = edit.getByRole('alert');
    await expect(alert).toBeInViewport({ ratio: 1 });
    await expect(alert.locator('..')).toBeFocused();
    await expect(edit.getByRole('textbox', { name: /^Nom/ })).toHaveValue(taken);
});

for (const [name, viewport] of [['on a phone', { width: 390, height: 844 }], ['on a computer', { width: 1280, height: 800 }]] satisfies [string, { width: number; height: number }][]) {
    test(`${name}, a refused variant of a long list is seen under the list`, async ({ page, request }) => {
        const print = unique('Print');
        await createCategory(request, print, { variants: Array.from({ length: 16 }, (_, index) => `F${index + 1}`) });
        await page.route('**/api/categories/*', (route) => {
            if (route.request().method() !== 'PUT') return route.continue();
            const sent = checked(route.request().postDataJSON(), shaped<{ variants: string[] }>({ variants: listOf(isText) }), 'the saved category');
            sent.variants[3] = 'x'.repeat(101);
            return route.continue({ postData: JSON.stringify(sent) });
        });

        await page.setViewportSize(viewport);
        await page.goto('/products');
        await page.getByRole('button', { name: 'Catégories' }).click();
        await page.getByRole('dialog', { name: 'Catégories' }).getByRole('button', { name: `Modifier la catégorie ${print}` }).click();
        const edit = page.getByRole('dialog', { name: 'Modifier la catégorie' });
        await edit.getByRole('button', { name: 'Enregistrer la catégorie' }).click();

        await expect(edit.getByRole('alert').filter({ hasText: '100' })).toBeInViewport({ ratio: 1 });
        await expect(edit.getByLabel('Nouvelle variante')).toBeFocused();
    });
}

test('on a phone, a refused field of a folded section is seen once the section has opened', async ({ page, request }) => {
    const print = unique('Print');
    await createCategory(request, print, { variants: Array.from({ length: 14 }, (_, index) => `F${index + 1}`) });
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau produit' }).locator('form');
    await choose(page, form.getByRole('combobox', { name: 'Catégorie' }), print);
    await form.getByLabel('Nom').fill('Forêt');
    await form.getByLabel(/^Prix .+ principal$/).fill('15');
    const section = form.getByRole('button', { name: 'Référence et stock' });
    await section.click();
    await form.getByRole('spinbutton', { name: 'Alerte stock bas' }).fill('999999999');
    await section.click();
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();

    await expect(form.getByRole('alert').filter({ hasText: '1 000 000' })).toBeInViewport({ ratio: 1 });
});
