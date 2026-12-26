export default async ({ page, shot, choose }) => {
    page.setDefaultTimeout(30000);

    const said = async (text) => {
        const toast = page.getByTestId('toast').filter({ hasText: text }).first();
        await toast.waitFor();
        console.log(`proof: toast "${(await toast.textContent()).trim()}"`);
    };
    const openList = async () => {
        await page.goto('/supplier-orders');
        await page.getByRole('heading', { name: 'Commandes fournisseurs', exact: true }).first().waitFor();
    };
    const placeOrder = async (lines, { reference = null, delivery = null } = {}) => {
        await page.getByRole('button', { name: 'Nouvelle commande' }).click();
        const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
        await form.waitFor();
        await choose(form.getByRole('combobox', { name: 'Fournisseur' }), 'Verify Papeterie');
        for (const [product, quantity, total] of lines) {
            await choose(form.getByRole('combobox', { name: 'Produit' }), product);
            await form.getByRole('spinbutton', { name: 'Quantité commandée' }).fill(String(quantity));
            await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
            await form.getByLabel(`Prix total de ${product}`, { exact: true }).getByRole('spinbutton').fill(String(total));
        }
        if (delivery) {
            await form.getByLabel('Frais de livraison').fill(String(delivery));
            await form.getByLabel('Frais de livraison').press('Tab');
        }
        if (reference) await form.getByLabel('Référence fournisseur').fill(reference);
        await shot(`new-order-${reference ?? 'plain'}-filled`);
        await form.getByRole('button', { name: 'Passer la commande' }).click();
        await said('Commande fournisseur passée.');
        await shot(`new-order-${reference ?? 'plain'}-saved`);
    };
    const openOrder = async (supplierReference) => {
        await openList();
        await page.getByRole('button', { name: 'Toutes' }).click();
        const link = page.getByRole('row').filter({ hasText: supplierReference }).getByRole('link').first();
        console.log(`order ${supplierReference}: ${await link.textContent()}`);
        await link.click();
        await page.getByRole('heading', { name: /^CMF-/ }).waitFor();
    };

    await openList();
    await shot('to-receive');
    await page.getByRole('button', { name: 'Reçues' }).click();
    await shot('filter-received');
    await page.getByRole('button', { name: 'Toutes' }).click();
    await shot('filter-all');
    await page.getByRole('button', { name: /^À réceptionner/ }).click();

    const fixtureOrder = page.getByRole('row').getByRole('link', { name: /^CMF-/ }).first();
    console.log(`unpacking ${await fixtureOrder.textContent()}`);
    await fixtureOrder.click();
    await page.getByRole('heading', { name: /^CMF-/ }).waitFor();
    await page.getByRole('button', { name: 'Déballer le colis' }).click();
    await page.getByText(/Ligne 1 sur/).waitFor();
    for (let line = 0; line < 4; line++) {
        await page.getByRole('button', { name: /^Tout est arrivé/ }).press('Enter');
    }
    await shot('unpack-review');
    await page.getByRole('button', { name: 'Valider le déballage' }).click();
    await said('déballée : la réserve est à jour.');
    await shot('unpack-saved');

    await openList();
    await page.getByRole('button', { name: 'Fournisseurs' }).click();
    const suppliers = page.getByRole('dialog', { name: 'Fournisseurs' });
    await suppliers.getByRole('textbox', { name: 'Nom', exact: true }).fill('Verify Papeterie');
    await suppliers.getByRole('textbox', { name: /^Contact/ }).fill('verify@papeterie.test');
    await suppliers.getByRole('spinbutton', { name: 'Délai de commande en jours' }).fill('7');
    await shot('supplier-filled');
    await suppliers.getByRole('button', { name: 'Ajouter le fournisseur' }).click();
    await said('Fournisseur « Verify Papeterie » enregistré.');
    await shot('supplier-saved');
    await suppliers.getByRole('button', { name: 'Fermer', exact: true }).click();

    await placeOrder([['Sticker Mousse', 20, 10]], { reference: 'VF-001', delivery: 2 });
    await placeOrder([['Sticker Fougère', 10, 5], ['Sticker Mousse', 5, 2]], { reference: 'VF-002' });

    await openOrder('VF-001');
    await shot('order-detail');
    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la commande fournisseur' });
    await edit.getByRole('spinbutton', { name: 'Quantité de Sticker Mousse' }).fill('25');
    await shot('order-edit-filled');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();
    await said('mise à jour.');
    await shot('order-edit-saved');

    await page.getByRole('button', { name: 'Fusionner', exact: true }).click();
    const merge = page.getByRole('dialog', { name: 'Fusionner avec une autre commande' });
    await merge.getByRole('radio').first().click();
    await shot('merge-filled');
    await merge.getByRole('button', { name: 'Fusionner les commandes', exact: true }).click();
    await said('fusionnée dans');
    await shot('merge-saved');

    await openList();
    await placeOrder([['Sticker Champignon', 3, '1,5']], { reference: 'VF-003' });
    await openOrder('VF-003');
    await shot('delete-before');
    await page.getByRole('button', { name: 'Supprimer', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer la commande' }).click();
    await said('supprimée.');
    await page.getByRole('heading', { name: 'Commandes fournisseurs', exact: true }).first().waitFor();
    await shot('delete-after');
};
