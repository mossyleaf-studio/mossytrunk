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
    const startDesign = async (shelf, name, gabarit) => {
        await shelf.getByRole('button', { name: 'Ajouter un design' }).click();
        const form = page.getByRole('dialog', { name: 'Nouveau design' }).locator('form');
        await form.getByLabel('Nom du design').fill(name);
        await form.getByRole('button', { name: gabarit, exact: true }).click();
        await form.getByLabel('Notes').fill(`Verifie ${name}`);
        await shot(`new-design-${name}-filled`);
        await form.getByRole('button', { name: 'Commencer le design' }).click();
        await page.waitForURL(/\/designs\/[0-9A-Z]{26}/);
        await page.getByRole('heading', { level: 1, name }).waitFor();
        await said(`Design « ${name} » commencé.`);
        await shot(`new-design-${name}-saved`);
    };
    const tick = async (declination, adaptations) => {
        const card = page.getByRole('article', { name: declination });
        for (const adaptation of adaptations) {
            await card.getByRole('checkbox', { name: adaptation }).click();
        }
        await card.getByText('Prête').waitFor();
    };

    await openDesigns();
    await shot('designs-page');

    await page.getByRole('button', { name: 'Gabarits', exact: true }).click();
    const gabarits = page.getByRole('dialog', { name: 'Gabarits' });
    await gabarits.getByLabel('Nom du gabarit').fill('Verify carte');
    await choose(gabarits.getByRole('combobox', { name: 'Type' }), 'Sticker');
    await gabarits.getByLabel('Prix de vente').fill('3');
    await gabarits.getByRole('textbox', { name: 'Nouvelle adaptation' }).fill('Marges 5 mm');
    await gabarits.getByRole('textbox', { name: 'Nouvelle adaptation' }).press('Enter');
    await shot('gabarit-filled');
    await gabarits.getByRole('button', { name: 'Ajouter le gabarit' }).click();
    await said('Gabarit « Verify carte » enregistré.');
    await shot('gabarit-saved');
    await gabarits.getByRole('button', { name: 'Fermer', exact: true }).click();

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

    await startDesign(shelf, 'Verify Alpha', 'Sticker brillant');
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

    await page.getByRole('button', { name: 'Verify carte', exact: true }).click();
    await said('Décliné en « Verify carte ».');
    const carte = page.getByRole('article', { name: 'Verify carte' });
    await carte.getByRole('button', { name: /Modifier le produit/ }).click();
    await carte.getByLabel('Nom du produit').fill('Verify Alpha carte');
    await shot('declination-filled');
    await carte.getByRole('button', { name: 'Enregistrer la déclinaison' }).click();
    await said('Déclinaison « Verify carte » enregistrée.');
    await shot('declination-saved');

    await tick('Sticker brillant', ['Détourage', 'Contour de découpe']);
    await tick('Verify carte', ['Marges 5 mm']);
    await shot('adaptations-ticked');
    await page.getByRole('button', { name: "Sortir de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: /^Créer \d+ produits?$/ }).click();
    await said('2 produits créés');
    await page.getByRole('link', { name: 'Voir le produit' }).first().waitFor();
    await shot('design-validated');

    shelf = await openShelf();
    await startDesign(shelf, 'Verify Beta', 'Sticker mat');
    await tick('Sticker mat', ['Détourage', 'Contour de découpe', 'Contraste renforcé']);
    await shot('beta-ticked');

    shelf = await openShelf();
    await shot('collection-ready');
    await shelf.getByRole('button', { name: "Sortir la collection de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: /^Sortir \d+ designs?$/ }).click();
    await said("Collection « Verify collection » sortie de l'atelier : 1 produit créé.");
    await shot('collection-validated');
};
