export default async ({ page, shot, fillDate, choose }) => {
    page.setDefaultTimeout(30000);
    const inDays = (days) => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10);

    const said = async (text) => {
        const toast = page.getByTestId('toast').filter({ hasText: text }).first();
        await toast.waitFor();
        console.log(`proof: toast "${(await toast.textContent()).trim()}"`);
    };
    const openDesigns = async () => {
        await page.goto('/designs');
        await page.getByRole('heading', { name: 'Créations', exact: true }).first().waitFor();
    };
    const openShelf = async () => {
        await openDesigns();
        await page.getByRole('navigation', { name: 'Collections' }).getByRole('button', { name: /Verify collection/ }).click();
        const shelf = page.getByRole('region', { name: 'Verify collection' });
        await shelf.waitFor();
        return shelf;
    };
    const addVariant = async (scope, variant) => {
        await scope.getByRole('textbox', { name: 'Nouvelle variante' }).fill(variant);
        await scope.getByRole('textbox', { name: 'Nouvelle variante' }).press('Enter');
    };
    const startDesign = async (shelf, name, category, variants = []) => {
        await shelf.getByRole('button', { name: 'Ajouter un design' }).click();
        const form = page.getByRole('dialog', { name: 'Nouveau design' }).locator('form');
        await form.getByLabel('Nom du design').fill(name);
        await form.getByRole('button', { name: category, exact: true }).click();
        for (const variant of variants) await addVariant(form, variant);
        await form.getByLabel('Notes').fill(`Verifie ${name}`);
        await shot(`new-design-${name}-filled`);
        await form.getByRole('button', { name: 'Commencer le design' }).click();
        await page.waitForURL(/\/designs\/[0-9A-Z]{26}/);
        await page.getByRole('heading', { level: 1, name }).waitFor();
        await said(`Design « ${name} » commencé.`);
        await shot(`new-design-${name}-saved`);
    };

    await openDesigns();
    await shot('designs-page');

    await page.getByRole('button', { name: 'Nouvelle collection' }).click();
    const collection = page.getByRole('dialog', { name: 'Nouvelle collection' });
    await collection.getByRole('textbox', { name: 'Nom', exact: true }).fill('Verify collection');
    await collection.getByRole('textbox', { name: /^Description/ }).fill('Collection de vérification');
    await shot('collection-filled');
    await collection.getByRole('button', { name: 'Créer la collection' }).click();
    await said('Collection « Verify collection » créée.');
    await shot('collection-saved');

    let shelf = await openShelf();
    const collectionDay = inDays(60);
    await shelf.getByRole('button', { name: 'Planifier la sortie' }).click();
    let release = page.getByRole('dialog', { name: 'Planifier la sortie' });
    await fillDate(release.getByRole('group', { name: 'Date de sortie' }), collectionDay);
    await shot('collection-release-filled');
    await release.getByRole('button', { name: 'Planifier la sortie', exact: true }).click();
    await said('Sortie de « Verify collection » planifiée.');
    await shot('collection-release-saved');

    await startDesign(shelf, 'Verify Alpha', 'Print', ['vert']);
    await page.getByText('Sortie de la collection Verify collection').waitFor();
    const designDay = inDays(50);
    await page.getByRole('button', { name: 'Planifier ce design à part' }).click();
    release = page.getByRole('dialog', { name: 'Planifier la sortie' });
    await fillDate(release.getByRole('group', { name: 'Date de sortie' }), designDay);
    await shot('design-release-filled');
    await release.getByRole('button', { name: 'Planifier la sortie', exact: true }).click();
    await said('Sortie de « Verify Alpha » planifiée.');
    await shot('design-release-saved');
    console.log(`proof: release days expected ${collectionDay} (collection) and ${designDay} (design)`);

    await page.getByRole('button', { name: 'Sticker', exact: true }).click();
    await said('Décliné en « Sticker ».');
    const sticker = page.getByRole('article', { name: 'Sticker' });
    await sticker.getByRole('button', { name: /Modifier le produit/ }).click();
    await sticker.getByLabel('Nom du produit').fill('Verify Alpha sticker');
    await shot('rendition-filled');
    await sticker.getByRole('button', { name: 'Enregistrer la déclinaison' }).click();
    await said('Déclinaison « Sticker » enregistrée.');
    await shot('rendition-saved');

    await addVariant(page, 'rouge');
    await said('Variante « rouge » ajoutée.');
    await shot('variant-added');
    await page.getByRole('button', { name: "Sortir de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: /^Créer \d+ produits?$/ }).click();
    await said('2 produits créés');
    await page.getByRole('link', { name: 'Voir le produit' }).first().waitFor();
    await shot('design-validated');

    await addVariant(page, 'bleu');
    await said('Variante « bleu » ajoutée.');
    await page.getByRole('button', { name: 'Archiver bleu' }).click();
    await said('Variante « bleu » archivée.');
    await shot('variant-archived');
    await page.getByRole('button', { name: 'Retirer bleu' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Retirer bleu' }).click();
    await said('Variante « bleu » retirée.');
    await shot('variant-removed');

    shelf = await openShelf();
    await startDesign(shelf, 'Verify Beta', 'Sticker');

    shelf = await openShelf();
    await shot('collection-ready');
    await shelf.getByRole('button', { name: "Sortir la collection de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: /^Sortir \d+ designs?$/ }).click();
    await said("Collection « Verify collection » sortie de l'atelier : 1 produit créé.");
    await shot('collection-validated');
};
