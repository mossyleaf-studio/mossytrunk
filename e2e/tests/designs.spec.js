import { test, expect } from './support/test.js';
import { unique, uniqueDay } from './support/unique.js';
import { createType } from './support/api.js';
import { SIZES } from './support/layout.js';

const SEARCH = 'Rechercher un design, une collection, un gabarit';

test('create a gabarit, decline a design on it, tick its adaptations and validate it into a product', async ({ page, request }) => {
    const gabarit = unique('Carte');
    const design = unique('Clairière');
    const type = await createType(request, unique('Carte'));
    const response = await request.post('/api/gabarits', { data: { name: gabarit, typeId: type.id, sellingPrice: 250, adaptations: ['Marges 5 mm', 'Texte au dos'] } });
    expect(response.status()).toBe(201);

    await page.goto('/designs');
    await page.getByRole('button', { name: 'Nouveau design' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau design' }).locator('form');
    await form.getByLabel('Nom du design').fill(design);
    await form.getByRole('button', { name: gabarit }).click();
    await form.getByRole('button', { name: 'Commencer le design' }).click();

    await expect(page.getByRole('heading', { level: 1, name: design })).toBeVisible();
    const card = page.getByRole('article', { name: gabarit });
    await expect(card).toContainText('2 à adapter');
    await card.getByRole('checkbox').first().click();
    await expect(card).toContainText('1 à adapter');
    await card.getByRole('checkbox').nth(1).click();
    await expect(card).toContainText('Prête');

    await page.getByRole('button', { name: "Sortir de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Créer 1 produit' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('1 produit créé');
    await expect(card.getByRole('link', { name: 'Voir le produit' })).toBeVisible();

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(design);
    await expect(page.getByRole('row').filter({ hasText: design })).toContainText('2,50');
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

test('a gabarit needs a type', async ({ page }) => {
    await page.goto('/designs');
    await page.getByRole('button', { name: 'Gabarits' }).click();
    const dialog = page.getByRole('dialog', { name: 'Gabarits' });
    await dialog.getByLabel('Nom du gabarit').fill(unique('Carte'));
    await dialog.getByLabel('Prix de vente').fill('2');
    await dialog.getByRole('button', { name: 'Ajouter le gabarit' }).click();

    await expect(dialog.getByRole('group', { name: 'Type', exact: true }).getByRole('alert')).toBeVisible();
    await expect(page.getByTestId('toast')).toHaveCount(0);
});

test('one Escape closes the gabarits modal while a pencil has keyboard focus', async ({ page, request }) => {
    const type = await createType(request, unique('Carte'));
    const gabarit = unique('Carte');
    await request.post('/api/gabarits', { data: { name: gabarit, typeId: type.id, sellingPrice: 250, adaptations: [] } });

    await page.goto('/designs');
    await page.getByRole('button', { name: 'Gabarits' }).click();
    const dialog = page.getByRole('dialog', { name: 'Gabarits' });
    await dialog.getByRole('button', { name: /Modifier/ }).first().focus();
    await page.keyboard.press('Escape');

    await expect(dialog).toBeHidden();
});

test('find a design by searching, then open its collection alone', async ({ page, request }) => {
    const collection = unique('Sous-bois');
    const design = unique('Mycelium');
    const { id } = await (await request.post('/api/design-collections', { data: { name: collection, description: '' } })).json();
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
});

test('clear the filters when a search matches no design', async ({ page, request }) => {
    const design = unique('Lichen');
    await request.post('/api/designs', { data: { name: design, collectionId: null, notes: '' } });

    await page.goto('/designs');
    const search = page.getByRole('searchbox', { name: SEARCH });
    await search.fill(unique('Introuvable'));
    await expect(page.getByText('Aucun motif ne correspond aux filtres.')).toBeVisible();

    await page.getByRole('button', { name: 'Effacer les filtres' }).click();
    await expect(search).toHaveValue('');
    await expect(page.getByRole('table').getByRole('link', { name: design })).toBeVisible();
});

test('a release step keeps its checkbox and label on one row, its dates and pill under them, in the side column', async ({ page, request }) => {
    const design = unique('Renard');
    const { id } = await (await request.post('/api/designs', { data: { name: design, collectionId: null, notes: '' } })).json();
    const planned = await request.post(`/api/designs/${id}/release`, { data: { day: uniqueDay(), steps: [{ label: 'Impression', days: 5 }] } });
    expect(planned.status()).toBe(201);

    await page.goto(`/designs/${id}`);
    const step = page.getByRole('listitem').filter({ hasText: 'Impression' });
    const [box, label, pill] = await Promise.all([
        step.getByRole('checkbox').boundingBox(),
        step.getByText('Impression', { exact: true }).boundingBox(),
        step.locator('.status-badge').boundingBox(),
    ]);
    expect(Math.abs(box.y - label.y)).toBeLessThan(label.height);
    expect(pill.y).toBeGreaterThan(label.y + label.height - 1);
    expect(pill.x).toBeGreaterThan(box.x);
});

async function arrangeDesignsInEveryState(request) {
    const collection = unique('Sous-bois');
    const gabarit = unique('Carte');
    const type = await createType(request, unique('Carte'));
    const adaptations = ['Marges 5 mm', 'Texte au dos'];
    const { id: gabaritId } = await (await request.post('/api/gabarits', { data: { name: gabarit, typeId: type.id, sellingPrice: 250, adaptations } })).json();
    const { id: collectionId } = await (await request.post('/api/design-collections', { data: { name: collection, description: 'Palette de mousses' } })).json();
    const make = async (label, { declined = true, ticks = 0, aside = false, validate = false } = {}) => {
        const name = unique(label);
        const { id } = await (await request.post('/api/designs', { data: { name, collectionId, notes: '', gabaritIds: declined ? [gabaritId] : [] } })).json();
        const { declinations } = await (await request.get(`/api/designs/${id}`)).json();
        for (const adaptation of adaptations.slice(0, ticks)) {
            await request.put(`/api/designs/${id}/declinations/${declinations[0].id}/adaptations`, { data: { adaptation, done: true } });
        }
        if (validate) expect((await request.post(`/api/designs/${id}/validation`)).ok()).toBe(true);
        if (aside) expect((await request.put(`/api/designs/${id}/current`, { data: { current: false } })).ok()).toBe(true);
        return { id, name };
    };
    const designs = {
        aside: await make('Mis de côté', { aside: true }),
        validated: await make('Validé', { ticks: 2, validate: true }),
        bare: await make('Nu', { declined: false }),
        left: await make('Reste', { ticks: 1 }),
        done: await make('Fini', { ticks: 2 }),
    };
    return { collection, collectionId, gabarit, designs };
}

test('the list says each design once with its progress and state, the ones on the bench first', async ({ page, request }) => {
    const { collection, gabarit, designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs?status=all&q=${encodeURIComponent(collection)}`);
    const rows = page.getByRole('table').locator('tbody tr');
    await expect(rows).toHaveCount(6);
    await expect(page.getByRole('table')).toHaveCount(1);
    await expect(rows.first()).toContainText(collection);

    const row = (design) => rows.filter({ hasText: design.name });
    await expect(row(designs.bare)).toHaveCount(1);
    await expect(row(designs.bare)).toContainText('Pas encore décliné');
    await expect(row(designs.bare)).toContainText("Sur l'établi");
    await expect(row(designs.bare).getByRole('cell').nth(1)).toHaveText('');
    await expect(row(designs.left)).toContainText(gabarit);
    await expect(row(designs.left)).toContainText('1 adaptation à faire');
    await expect(row(designs.left)).toContainText("Sur l'établi");
    await expect(row(designs.done)).toContainText('Prêt à valider');
    await expect(row(designs.done).getByText('Prêt', { exact: true })).toBeVisible();
    await expect(row(designs.aside)).toContainText('Mis de côté');
    await expect(row(designs.validated)).toContainText("Sorti de l'atelier le");
    await expect(row(designs.validated).getByRole('progressbar')).toHaveCount(0);

    const order = (await rows.allTextContents()).map((text) => Object.values(designs).findIndex((design) => text.includes(design.name)));
    const position = (design) => order.indexOf(Object.values(designs).indexOf(design));
    for (const onBench of [designs.bare, designs.left, designs.done]) {
        for (const other of [designs.aside, designs.validated]) expect(position(onBench)).toBeLessThan(position(other));
    }
});

test('the status filter, the search and the collection scope still narrow the list', async ({ page, request }) => {
    const { collection, collectionId, designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs?q=${encodeURIComponent(collection)}`);
    const rows = page.getByRole('table').locator('tbody tr');
    await expect(rows).toHaveCount(5);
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
    await expect(page.getByRole('link', { name: designs.left.name })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    const gabaritsCell = page.getByRole('row').filter({ hasText: designs.left.name }).getByRole('cell').nth(1);
    expect((await gabaritsCell.boundingBox()).width).toBeGreaterThanOrEqual(150);
    await page.setViewportSize({ width: 1280, height: 800 });
    expect((await gabaritsCell.boundingBox()).width).toBeGreaterThanOrEqual(150);
    await page.setViewportSize(SIZES.phone);
    await page.getByRole('link', { name: designs.left.name }).click();
    await expect(page.getByRole('heading', { level: 1, name: designs.left.name })).toBeVisible();
});

test('the design page puts the declinations first, with the release beside them and below them on a phone', async ({ page, request }) => {
    const { collection, collectionId, designs } = await arrangeDesignsInEveryState(request);
    const steps = ['Finaliser', 'Imprimer', 'Contrôler', 'Annoncer'].map((label) => ({ label, days: 2 }));
    expect((await request.post(`/api/designs/${designs.left.id}/release`, { data: { day: uniqueDay(), steps } })).status()).toBe(201);

    await page.setViewportSize(SIZES.desktop);
    await page.goto(`/designs/${designs.left.id}`);
    const card = page.getByRole('article').first();
    const release = page.getByRole('region', { name: 'Planning de sortie' });
    await expect(page.getByRole('link', { name: collection })).toHaveAttribute('href', `/designs?collection=${collectionId}`);
    await expect(page.getByRole('heading', { level: 2, name: 'Déclinaisons' })).toBeVisible();
    await expect(page.getByText('1 adaptation à faire').first()).toBeVisible();
    await expect(release.getByRole('listitem')).toHaveCount(4);
    await expect(page.getByRole('switch', { name: "Sur l'établi" })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Planifier ce design à part' })).toHaveCount(0);
    await expect(card).toBeInViewport({ ratio: 1 });
    const [cardBox, releaseBox] = await Promise.all([card.boundingBox(), release.boundingBox()]);
    expect(releaseBox.x).toBeGreaterThan(cardBox.x + cardBox.width);

    await page.setViewportSize(SIZES.phone);
    await expect.poll(async () => (await release.boundingBox()).y).toBeGreaterThan((await card.boundingBox()).y);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
});

test('a design without release or with an inherited one offers its own plan, a validated one no bench switch', async ({ page, request }) => {
    const { collectionId, designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs/${designs.left.id}`);
    await expect(page.getByRole('button', { name: 'Planifier la sortie' })).toBeVisible();

    expect((await request.post(`/api/design-collections/${collectionId}/release`, { data: { day: uniqueDay(), steps: [{ label: 'Impression', days: 3 }] } })).status()).toBe(201);
    await page.reload();
    await expect(page.getByRole('button', { name: 'Planifier ce design à part' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Modifier la sortie' })).toHaveCount(0);

    await page.goto(`/designs/${designs.validated.id}`);
    await expect(page.getByRole('switch', { name: "Sur l'établi" })).toHaveCount(0);
    await expect(page.getByRole('article').getByRole('link', { name: 'Voir le produit' })).toBeVisible();
    await expect(page.getByRole('checkbox').first()).toBeDisabled();
});

test('a declination shows the product it becomes and opens its form from there', async ({ page, request }) => {
    const { designs } = await arrangeDesignsInEveryState(request);

    await page.goto(`/designs/${designs.left.id}`);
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
