export default async ({ page, shot, widths, fillDate, choose }) => {
    page.setDefaultTimeout(30000);
    const rowAction = async (name, action) => {
        await page.getByRole('button', { name: `Actions : ${name}`, exact: true }).click();
        await page.getByRole('menuitem', { name: action, exact: true }).click();
    };
    const mainPrice = /^Prix .+ principal$/;
    const mainPriceRegion = /^Prix .+ \(canal principal\) — A4$/;
    const dayAgo = (days) => new Date(Date.now() - days * 86_400_000).toISOString().slice(0, 10);

    const said = async (text) => {
        const toast = page.getByTestId('toast').filter({ hasText: text }).first();
        await toast.waitFor();
        console.log(`proof: toast "${(await toast.textContent()).trim()}"`);
    };
    const search = async (text) => {
        await page.goto(`/products?search=${encodeURIComponent(text)}`);
        await page.getByRole('heading', { name: 'Produits', exact: true }).first().waitFor();
    };
    const newProductForm = async () => {
        await page.getByRole('button', { name: 'Nouveau produit' }).click();
        const form = page.getByRole('dialog', { name: 'Nouveau produit' }).locator('form');
        await form.waitFor();
        return form;
    };

    await page.goto('/products');
    await page.getByRole('heading', { name: 'Produits', exact: true }).first().waitFor();
    await shot('list');
    await page.goto('/products?stock=low');
    await page.getByRole('link', { name: /^Sticker / }).first().waitFor();
    console.log(`proof: low-stock filter shows ${(await page.getByRole('row').count()) - 1} rows`);
    await shot('filter-low-stock');

    await page.goto('/products');
    let form = await newProductForm();
    await choose(form.getByRole('combobox', { name: 'Catégorie' }), 'Print');
    await form.getByRole('textbox', { name: 'Nom', exact: true }).fill('Lierre');
    await form.getByLabel(mainPrice).fill('15');
    await form.getByRole('button', { name: 'A4', exact: true }).click();
    await form.getByRole('spinbutton', { name: /^Prix .+ — A4 principal$/ }).fill('15');
    await form.getByRole('button', { name: 'Référence et stock' }).click();
    await form.getByLabel('Référence').fill('VERIFY-LIERRE');
    await form.getByRole('spinbutton', { name: 'Alerte stock bas' }).fill('3');
    await shot('create-lierre-filled');
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();
    await said('Produit « Print Lierre » ajouté.');
    await shot('create-lierre-saved');

    form = await newProductForm();
    await form.getByRole('button', { name: 'Nouvelle catégorie' }).click();
    await form.getByRole('textbox', { name: 'Nom de la nouvelle catégorie' }).fill('Verify');
    await form.getByRole('button', { name: 'Créer', exact: true }).click();
    await form.getByRole('combobox', { name: 'Catégorie' }).filter({ hasText: 'Verify' }).waitFor();
    await form.getByRole('textbox', { name: 'Nom', exact: true }).fill('Ortie');
    await form.getByLabel(mainPrice).fill('4');
    await form.getByRole('button', { name: 'Référence et stock' }).click();
    await form.getByLabel('Référence').fill('VERIFY-ORTIE');
    await shot('create-ortie-filled');
    await form.getByRole('button', { name: 'Ajouter le produit' }).click();
    await said('Produit « Verify Ortie » ajouté.');
    await shot('create-ortie-saved');

    await search('Lierre');
    await rowAction('Print Lierre', 'Modifier');
    let dialog = page.getByRole('dialog', { name: 'Modifier le produit' });
    for (const format of ['A5', 'A4']) {
        await dialog.getByRole('spinbutton', { name: new RegExp(`^Prix .+ — ${format} principal$`) }).fill('18');
    }
    await shot('edit-lierre-filled');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();
    await said('Produit « Print Lierre » mis à jour.');
    await shot('edit-lierre-saved');

    await search('Brume');
    await rowAction('Sticker Brume', 'Réapprovisionner');
    dialog = page.getByRole('dialog', { name: 'Réapprovisionner' });
    await dialog.getByRole('spinbutton', { name: 'Quantité reçue' }).fill('5');
    await dialog.getByRole('spinbutton', { name: 'Total payé' }).fill('15');
    await shot('restock-filled');
    await dialog.getByRole('button', { name: 'Ajouter au stock' }).click();
    await said('5 unités ajoutées au stock de « Sticker Brume ».');
    await shot('restock-saved');
    await page.getByRole('button', { name: 'Historique de la réserve de Sticker Brume' }).click();
    dialog = page.getByRole('dialog', { name: 'Réserve' });
    await dialog.waitFor();
    await shot('stock-history');
    await dialog.getByRole('button', { name: 'Fermer', exact: true }).click();

    await search('VERIFY-');
    await page.getByRole('checkbox', { name: 'Sélectionner Print Lierre' }).check();
    await page.getByRole('checkbox', { name: 'Sélectionner Verify Ortie' }).check();
    await page.getByRole('region', { name: 'Sélection' }).getByText('2 produits sélectionnés').waitFor();
    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    dialog = page.getByRole('dialog', { name: 'Modifier la sélection' });
    await dialog.waitFor();
    await shot('batch-opened');
    await dialog.getByRole('button', { name: 'Annuler' }).click();
    await dialog.waitFor({ state: 'hidden' });
    await page.getByRole('button', { name: 'Modifier les produits' }).click();
    await choose(dialog.getByRole('combobox', { name: 'Format des prix' }), 'A4');
    await dialog.getByLabel(mainPrice).fill('6');
    await dialog.getByRole('spinbutton', { name: 'Alerte stock bas' }).fill('4');
    await shot('batch-filled');
    await dialog.getByRole('button', { name: 'Appliquer à 2 produits' }).click();
    await said('2 produits mis à jour.');
    await shot('batch-saved');

    await search('Lierre');
    await page.getByRole('link', { name: 'Print Lierre' }).first().click();
    await page.getByRole('heading', { level: 1, name: 'Print Lierre' }).waitFor();
    const prices = page.getByRole('region', { name: mainPriceRegion });
    await prices.getByRole('button', { name: 'Ajouter un prix passé' }).click();
    await prices.getByLabel('Prix', { exact: true }).fill('2');
    await fillDate(prices.getByRole('group', { name: 'Depuis le' }), dayAgo(120));
    await shot('price-past-filled');
    await prices.getByRole('button', { name: 'Ajouter le prix' }).click();
    await said('Historique des prix mis à jour.');
    await shot('price-past-saved');
    await prices.getByRole('button', { name: /^Supprimer le prix du / }).last().click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le prix' }).click();
    await said("Prix supprimé de l'historique.");
    await shot('price-past-deleted');

    const design = page.getByRole('region', { name: 'Design', exact: true });
    await design.getByRole('button', { name: 'Créer son design' }).click();
    await shot('design-form');
    await design.getByRole('button', { name: 'Créer le design' }).click();
    await said('Design enregistré.');
    await page.waitForURL(/\/designs\/[0-9A-Z]{26}$/);
    await page.getByRole('link', { name: 'Voir le produit' }).first().waitFor();
    await shot('design-created');
    await page.getByRole('link', { name: 'Voir le produit' }).first().click();
    await page.waitForURL(/\/products\/[0-9A-Z]{26}$/);
    await design.getByText('Ouvrir le design').waitFor();
    await shot('design-linked');

    await search('Ortie');
    await rowAction('Verify Ortie', 'Archiver');
    await said('Produit « Verify Ortie » archivé');
    await shot('archived');
    await page.reload();
    await page.getByRole('heading', { name: 'Produits', exact: true }).first().waitFor();
    console.log(`proof: after reload, active list holds ${await page.getByRole('row').filter({ hasText: 'Verify Ortie' }).count()} Ortie rows`);
    await page.getByRole('button', { name: /archivé/ }).click();
    await rowAction('Verify Ortie', 'Désarchiver');
    await said('Produit « Verify Ortie » désarchivé.');
    await shot('restored');

    await search('Ortie');
    await rowAction('Verify Ortie', 'Supprimer');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le produit' }).click();
    await said('Produit « Verify Ortie » supprimé.');
    await shot('deleted');

    await search('Forêt');
    await rowAction('Print Forêt', 'Déplacer une variante');
    dialog = page.getByRole('dialog', { name: 'Déplacer une variante' });
    await dialog.getByRole('group', { name: 'Variante', exact: true }).getByRole('button', { name: 'A3', exact: true }).click();
    await dialog.getByLabel('Nom du produit').fill('Forêt A3');
    await shot('move-variant-filled');
    await dialog.getByRole('button', { name: 'Déplacer la variante', exact: true }).click();
    await said('Déplacé vers « Forêt A3 — A3 ».');
    await shot('move-variant-saved');

    const switchProductPage = async () => {
        await page.goto('/settings');
        await page.getByRole('switch', { name: 'Nouvelle page produit' }).click();
        await said('Affichage enregistré.');
    };
    await switchProductPage();
    await search('Lierre');
    await page.getByRole('link', { name: 'Print Lierre' }).first().click();
    const sold = page.getByRole('region', { name: 'Ce qui est vendu', exact: true });
    await sold.waitFor();
    await page.getByRole('region', { name: 'Prix', exact: true }).getByRole('button', { name: /^Modifier le prix .+ — A4 / }).first().waitFor();
    await shot('concepts-page');
    await widths('concepts-page');
    await sold.getByRole('button', { name: 'Détail du stock — A4' }).click();
    const stock = page.getByRole('dialog', { name: 'Stock de A4' });
    await stock.waitFor();
    await widths('concepts-stock');
    await stock.getByRole('button', { name: 'Réapprovisionner' }).click();
    const restocking = page.getByRole('dialog', { name: 'Réapprovisionner' });
    await restocking.waitFor();
    await shot('concepts-restock-over-stock');
    await restocking.getByRole('button', { name: 'Annuler', exact: true }).click();
    await restocking.waitFor({ state: 'hidden' });
    await stock.getByRole('button', { name: 'Fermer', exact: true }).click();
    await stock.waitFor({ state: 'hidden' });
    await page.getByRole('button', { name: 'Historique des prix — A4' }).click();
    const history = page.getByRole('dialog', { name: 'Historique des prix' });
    await history.getByRole('listitem').first().waitFor();
    console.log(`proof: the A4 price history of the new page holds ${await history.getByRole('listitem').count()} prices`);
    await shot('concepts-price-history');
    await history.getByRole('button', { name: 'Fermer', exact: true }).click();
    await switchProductPage();
    console.log('proof: the new product page was switched on, driven and switched off');
};
