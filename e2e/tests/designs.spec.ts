import { present, hasId, isNumber, isText, listOf, readJson, shaped } from './support/json.ts';
import { boxOf } from './support/box.ts';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { unique, uniqueDay } from './support/unique.ts';
import { createCategory } from './support/api.ts';
import { SIZES } from './support/layout.ts';

const SEARCH = 'Rechercher un design, une collection, une catégorie';

const isDesigned = listOf(shaped<{ id: string; name: string; variants: string[]; formats: { name: string; price: number }[] }>({ id: isText, name: isText, variants: listOf(isText), formats: listOf(shaped<{ name: string; price: number }>({ name: isText, price: isNumber })) }));

test('decline a design with two variants on a category, validate it into one product and add a variant', async ({ page, request }) => {
    const design = unique('Clairière');
    const category = await createCategory(request, unique('Print'), { variants: ['15x15', '8x8'], usualPrices: { '15x15': 500, '8x8': 300 } });
    const productOfDesign = async () => (await readJson(await request.get('/api/products'), isDesigned)).find((candidate) => candidate.name === design);

    await page.goto('/designs');
    await page.getByRole('button', { name: 'Nouveau design' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau design' }).locator('form');
    await form.getByLabel('Nom du design').fill(design);
    await form.getByRole('button', { name: category.name }).click();
    for (const variant of ['vert', 'rouge']) {
        await form.getByRole('textbox', { name: 'Nouvelle variante' }).fill(variant);
        await form.getByRole('textbox', { name: 'Nouvelle variante' }).press('Enter');
    }
    await form.getByRole('button', { name: 'Commencer le design' }).click();

    await expect(page.getByRole('heading', { level: 1, name: design })).toBeVisible();
    const card = page.getByRole('article', { name: category.name });
    await expect(card).toContainText('15x15, 8x8 · vert / rouge');

    await page.getByRole('button', { name: "Sortir de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Créer 1 produit' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('1 produit créé');
    await expect(card.getByRole('link', { name: 'Voir le produit' })).toBeVisible();
    const product = present(await productOfDesign(), 'the product of the design');
    expect(product.variants).toEqual(['15x15 · vert', '15x15 · rouge', '8x8 · vert', '8x8 · rouge']);
    expect(product.formats.map(({ name, price }) => [name, price])).toEqual([['15x15', 500], ['8x8', 300]]);

    await page.getByRole('textbox', { name: 'Nouvelle variante' }).fill('bleu');
    await page.getByRole('textbox', { name: 'Nouvelle variante' }).press('Enter');
    await expect(page.getByTestId('toast').last()).toContainText('« bleu » ajoutée');
    expect((await productOfDesign())?.variants).toContain('8x8 · bleu');

    await page.goto(`/products/${product.id}`);
    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier le produit' }).locator('form');
    const combination = edit.getByRole('button', { name: '8x8 · bleu', exact: true });
    await combination.click();
    await edit.getByRole('button', { name: 'Enregistrer le produit' }).click();
    await expect(edit).toBeHidden();
    expect((await productOfDesign())?.variants).not.toContain('8x8 · bleu');
});

test('create a collection from a new design, keep what was typed, and find the collection after cancelling', async ({ page }) => {
    const design = unique('Lichen');
    const collection = unique('Sous-bois');

    await page.goto('/designs');
    await page.getByRole('button', { name: 'Nouveau design' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau design' });
    const form = dialog.locator('form');
    await form.getByLabel('Nom du design').fill(design);
    await form.getByRole('button', { name: 'Nouvelle collection' }).click();
    await form.getByLabel('Nom de la nouvelle collection').fill(collection);
    await form.getByRole('button', { name: 'Créer', exact: true }).click();

    await expect(form.getByRole('combobox', { name: 'Collection' })).toHaveText(collection);
    await expect(form.getByLabel('Nom du design')).toHaveValue(design);

    await form.getByRole('button', { name: 'Annuler' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('navigation', { name: 'Collections' }).getByRole('button', { name: new RegExp(collection) })).toBeVisible();
});

test('find a design by searching, then open its collection alone', async ({ page, request }) => {
    const collection = unique('Sous-bois');
    const design = unique('Mycelium');
    const { id } = await readJson(await request.post('/api/design-collections', { data: { name: collection, description: '' } }), hasId);
    await request.post('/api/designs', { data: { name: design, collectionId: id, notes: '' } });

    await page.goto('/designs');
    await page.getByRole('searchbox', { name: SEARCH }).fill(design);
    const shelf = page.getByRole('region', { name: 'Toutes les créations' });
    await expect(shelf.getByRole('link', { name: design })).toBeVisible();

    await shelf.getByRole('button', { name: collection }).click();
    await expect(page.getByRole('heading', { level: 2, name: collection })).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`collection=${id}`));

    await page.getByRole('group', { name: 'Statut des designs' }).getByRole('button', { name: /Sortis de l'atelier/ }).click();
    await expect(page.getByText('Aucun motif ne correspond aux filtres.')).toBeVisible();

    await page.getByRole('button', { name: 'Effacer les filtres' }).click();
    await expect(page.getByRole('searchbox', { name: SEARCH })).toHaveValue('');
    await expect(page.getByRole('table').getByRole('link', { name: design })).toBeVisible();
});

test('a release step keeps its checkbox and label on one row, its dates and pill under them, in the side column', async ({ page, request }) => {
    const design = unique('Renard');
    const { id } = await readJson(await request.post('/api/designs', { data: { name: design, collectionId: null, notes: '' } }), hasId);
    const planned = await request.post(`/api/designs/${id}/release`, { data: { day: uniqueDay(), steps: [{ label: 'Impression', days: 5 }] } });
    expect(planned.status()).toBe(201);

    await page.goto(`/designs/${id}`);
    const step = page.getByRole('listitem').filter({ hasText: 'Impression' });
    const [box, label, pill] = await Promise.all([
        boxOf(step.getByRole('checkbox')),
        boxOf(step.getByText('Impression', { exact: true })),
        boxOf(step.locator('.status-badge')),
    ]);
    expect(Math.abs(box.y - label.y)).toBeLessThan(label.height);
    expect(pill.y).toBeGreaterThan(label.y + label.height - 1);
    expect(pill.x).toBeGreaterThan(box.x);
});

async function arrangeDesignsInEveryState(request: APIRequestContext) {
    const collection = unique('Sous-bois');
    const category = await createCategory(request, unique('Carte'), { usualPrices: { '': 250 } });
    const { id: collectionId } = await readJson(await request.post('/api/design-collections', { data: { name: collection, description: 'Palette de mousses' } }), hasId);
    const make = async (label: string, { declined = true, aside = false, validate = false } = {}) => {
        const name = unique(label);
        const { id } = await readJson(await request.post('/api/designs', { data: { name, collectionId, notes: '', categoryIds: declined ? [category.id] : [] } }), hasId);
        if (validate) expect((await request.post(`/api/designs/${id}/validation`)).ok()).toBe(true);
        if (aside) expect((await request.put(`/api/designs/${id}/current`, { data: { current: false } })).ok()).toBe(true);
        return { id, name };
    };
    const designs = {
        aside: await make('Mis de côté', { aside: true }),
        validated: await make('Validé', { validate: true }),
        bare: await make('Nu', { declined: false }),
        done: await make('Fini'),
    };
    return { collection, collectionId, category, designs };
}

test('the list says each design once with its state, the ones on the bench first', async ({ page, request }) => {
    const { collection, category, designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs?status=all&q=${encodeURIComponent(collection)}`);
    const rows = page.getByRole('table').locator('tbody tr');
    await expect(rows).toHaveCount(5);
    await expect(page.getByRole('table')).toHaveCount(1);
    await expect(rows.first()).toContainText(collection);

    const row = (design: { name: string }) => rows.filter({ hasText: design.name });
    await expect(row(designs.bare)).toHaveCount(1);
    await expect(row(designs.bare)).toContainText('Pas encore décliné');
    await expect(row(designs.bare).getByRole('cell').nth(1)).toHaveText('');
    await expect(row(designs.done)).toContainText(category.name);
    await expect(row(designs.done).getByText('Prêt', { exact: true })).toBeVisible();
    await expect(row(designs.aside)).toContainText('Mis de côté');
    await expect(row(designs.validated)).toContainText("Sorti de l'atelier le");

    const order = (await rows.allTextContents()).map((text) => Object.values(designs).findIndex((design) => text.includes(design.name)));
    const position = (design: { id: string; name: string }) => order.indexOf(Object.values(designs).indexOf(design));
    for (const onBench of [designs.bare, designs.done]) {
        for (const other of [designs.aside, designs.validated]) expect(position(onBench)).toBeLessThan(position(other));
    }
});

test('the status filter, the search and the collection scope still narrow the list', async ({ page, request }) => {
    const { collection, collectionId, designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs?q=${encodeURIComponent(collection)}`);
    const rows = page.getByRole('table').locator('tbody tr');
    await expect(rows).toHaveCount(4);
    await expect(rows.filter({ hasText: designs.validated.name })).toHaveCount(0);

    await page.getByRole('group', { name: 'Statut des designs' }).getByRole('button', { name: /Sortis de l'atelier/ }).click();
    await expect(rows.filter({ hasText: designs.validated.name })).toHaveCount(1);
    await expect(page).toHaveURL(/status=validated/);

    await rows.first().getByRole('button', { name: collection }).click();
    await expect(page).toHaveURL(new RegExp(`collection=${collectionId}`));
    const shelf = page.getByRole('region', { name: collection });
    await expect(shelf).toContainText('Palette de mousses');
    await expect(shelf.getByRole('switch')).toBeVisible();
    await expect(shelf.getByRole('button', { name: 'Ajouter un design' })).toBeVisible();
});

test('the list holds in a phone width with no page scroll and every design reachable', async ({ page, request }) => {
    const { collection, designs } = await arrangeDesignsInEveryState(request);

    await page.setViewportSize(SIZES.phone);
    await page.goto(`/designs?status=all&q=${encodeURIComponent(collection)}`);
    await expect(page.getByRole('link', { name: designs.done.name })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    const categoriesCell = page.getByRole('row').filter({ hasText: designs.done.name }).getByRole('cell').nth(1);
    expect((await boxOf(categoriesCell)).width).toBeGreaterThanOrEqual(150);
    await page.setViewportSize({ width: 1280, height: 800 });
    expect((await boxOf(categoriesCell)).width).toBeGreaterThanOrEqual(150);
    await page.setViewportSize(SIZES.phone);
    await page.getByRole('link', { name: designs.done.name }).click();
    await expect(page.getByRole('heading', { level: 1, name: designs.done.name })).toBeVisible();
});

test('the design page puts the renditions first, with the release beside them and below them on a phone', async ({ page, request }) => {
    const { collection, collectionId, designs } = await arrangeDesignsInEveryState(request);
    const steps = ['Finaliser', 'Imprimer', 'Contrôler', 'Annoncer'].map((label) => ({ label, days: 2 }));
    expect((await request.post(`/api/designs/${designs.done.id}/release`, { data: { day: uniqueDay(), steps } })).status()).toBe(201);

    await page.setViewportSize(SIZES.desktop);
    await page.goto(`/designs/${designs.done.id}`);
    const card = page.getByRole('article').first();
    const release = page.getByRole('region', { name: 'Planning de sortie' });
    await expect(page.getByRole('link', { name: collection })).toHaveAttribute('href', `/designs?collection=${collectionId}`);
    await expect(page.getByRole('heading', { level: 2, name: 'Déclinaisons' })).toBeVisible();
    await expect(release.getByRole('listitem')).toHaveCount(4);
    await expect(page.getByRole('switch', { name: "Sur l'établi" })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Planifier ce design à part' })).toHaveCount(0);
    await expect(card).toBeInViewport({ ratio: 1 });
    const [cardBox, releaseBox] = await Promise.all([boxOf(card), boxOf(release)]);
    expect(releaseBox.x).toBeGreaterThan(cardBox.x + cardBox.width);

    await page.setViewportSize(SIZES.phone);
    await expect.poll(async () => (await boxOf(release)).y).toBeGreaterThan((await boxOf(card)).y);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
});

test('a design without release or with an inherited one offers its own plan, a validated one no bench switch', async ({ page, request }) => {
    const { collectionId, designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs/${designs.done.id}`);
    await expect(page.getByRole('button', { name: 'Planifier la sortie' })).toBeVisible();

    expect((await request.post(`/api/design-collections/${collectionId}/release`, { data: { day: uniqueDay(), steps: [{ label: 'Impression', days: 3 }] } })).status()).toBe(201);
    await page.reload();
    await expect(page.getByRole('button', { name: 'Planifier ce design à part' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Modifier la sortie' })).toHaveCount(0);

    await page.goto(`/designs/${designs.validated.id}`);
    await expect(page.getByRole('switch', { name: "Sur l'établi" })).toHaveCount(0);
    await expect(page.getByRole('article').getByRole('link', { name: 'Voir le produit' })).toBeVisible();
});

test('a rendition shows the product it becomes and opens its form from there', async ({ page, request }) => {
    const { designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs/${designs.done.id}`);
    const card = page.getByRole('article').first();
    await expect(card).toContainText('Deviendra');
    await expect(card).toContainText('2,50');
    await expect(card.getByLabel('Nom du produit')).toHaveCount(0);
    await card.getByRole('button', { name: /Modifier le produit/ }).click();
    await card.getByLabel('Nom du produit').fill(unique('Mousse'));
    await card.getByRole('button', { name: 'Enregistrer la déclinaison' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('enregistrée');
    await expect(card.getByLabel('Nom du produit')).toHaveCount(0);
});
