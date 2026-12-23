import { test, expect } from './support/test.js';
import { rowAction } from './support/rowActions.js';
import { unique } from './support/unique.js';
import { createCategory, restock } from './support/api.js';

test('a design declares its variants, each format makes its own product, and the design page changes them all', async ({ page, request }) => {
    const print = await createCategory(request, unique('Print'));
    const design = unique('Clairière');
    const [large, square] = [unique('Tirage A3'), unique('Tirage 15×15')];
    for (const name of [large, square]) {
        expect((await request.post('/api/formats', { data: { name, categoryId: print.id, sellingPrice: 2_000, adaptations: [] } })).status()).toBe(201);
    }
    const productsOfDesign = async () => (await (await request.get('/api/products')).json()).filter((product) => product.name.startsWith(design));

    await page.goto('/designs');
    await page.getByRole('button', { name: 'Nouveau design' }).click();
    const designForm = page.getByRole('dialog', { name: 'Nouveau design' }).locator('form');
    await designForm.getByLabel('Nom du design').fill(design);
    await designForm.getByRole('button', { name: large }).click();
    await designForm.getByRole('button', { name: square }).click();
    for (const variant of ['Vert', 'Rouge']) {
        await designForm.getByLabel('Nouvelle variante').fill(variant);
        await designForm.getByLabel('Nouvelle variante').press('Enter');
    }
    await designForm.getByRole('button', { name: 'Commencer le design' }).click();

    await expect(page.getByRole('heading', { level: 1, name: design })).toBeVisible();
    await expect(page.getByRole('article', { name: large })).toContainText('Vert / Rouge');
    await page.getByRole('button', { name: "Sortir de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Créer 2 produits' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('2 produits créés');
    expect((await productsOfDesign()).map((product) => [product.name, product.variants]).sort()).toEqual([
        [`${design} ${square}`, ['Vert', 'Rouge']],
        [`${design} ${large}`, ['Vert', 'Rouge']],
    ]);

    const variants = page.getByRole('region', { name: 'Variantes' });
    await variants.getByLabel('Nouvelle variante').fill('Bleu');
    await variants.getByLabel('Nouvelle variante').press('Enter');
    await expect(page.getByTestId('toast').last()).toContainText('Variante « Bleu » ajoutée.');
    await variants.getByRole('button', { name: 'Renommer Vert' }).click();
    await variants.getByRole('textbox', { name: 'Nouveau nom de Vert' }).fill('Sapin');
    await variants.getByRole('textbox', { name: 'Nouveau nom de Vert' }).press('Enter');
    await expect(page.getByTestId('toast').last()).toContainText('Variante renommée en « Sapin ».');
    await variants.getByRole('button', { name: 'Archiver Rouge' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Variante « Rouge » archivée.');
    await expect(variants.getByRole('button', { name: 'Désarchiver Rouge' })).toBeVisible();
    for (const product of await productsOfDesign()) {
        expect([product.variants, product.activeVariants]).toEqual([['Sapin', 'Rouge', 'Bleu'], ['Sapin', 'Bleu']]);
    }

    const [stocked] = await productsOfDesign();
    await restock(request, stocked, { variant: 'Sapin', quantity: 3, totalPaid: 900 });
    await variants.getByRole('button', { name: 'Retirer Sapin' }).click();
    await expect(variants.getByRole('alert')).toContainText('archivez-la plutôt');
    await variants.getByRole('button', { name: 'Retirer Bleu' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Variante « Bleu » retirée.');
    await expect(variants.getByRole('button', { name: 'Retirer Bleu' })).toHaveCount(0);

    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(stocked.name);
    await rowAction(page, stocked.displayName, 'Modifier');
    const edit = page.getByRole('dialog', { name: 'Modifier le produit' });
    await expect(edit.getByText('Les variantes viennent du design')).toBeVisible();
    await expect(edit.getByRole('button', { name: 'Rouge', exact: true })).toHaveAttribute('data-state', 'on');
    await expect(edit.getByLabel('Nouvelle variante')).toHaveCount(0);
});
