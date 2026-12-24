export default async ({ page, shot, fillDate, choose }) => {
    page.setDefaultTimeout(30000);
    const day = new Date(Date.now() + 21 * 86_400_000).toISOString().slice(0, 10);
    const toasts = page.getByTestId('toast');
    const seen = new Set();

    const nextReference = async () => {
        for (let attempt = 0; attempt < 50; attempt++) {
            const texts = await toasts.allTextContents();
            const fresh = texts.map((text) => text.match(/CMD-\d{8}-\w{6}/)?.[0]).find((reference) => reference && !seen.has(reference));
            if (fresh) {
                seen.add(fresh);
                return fresh;
            }
            await page.waitForTimeout(200);
        }
        throw new Error('no "Commande … enregistrée." toast');
    };
    const toast = async (pattern) => {
        const message = toasts.filter({ hasText: pattern }).last();
        await message.waitFor();
        console.log(`toast: ${(await message.textContent()).trim()}`);
    };
    const total = (pattern) => page.getByTestId('order-total').filter({ hasText: pattern }).waitFor();

    await page.goto('/orders');
    await page.getByRole('heading', { name: 'Commandes', exact: true, level: 1 }).waitFor();
    await page.getByRole('combobox', { name: 'Événement' }).first().waitFor();
    await shot('orders-list');

    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const modal = page.getByRole('dialog', { name: 'Nouvelle commande' });
    const form = modal.locator('form');
    await page.keyboard.press('Escape');
    await modal.waitFor({ state: 'hidden' });
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    await choose(form.getByRole('combobox', { name: 'Produit' }), /^Sticker Mousse/);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await page.keyboard.press('Escape');
    const guard = page.getByRole('alertdialog', { name: 'Abandonner la saisie ?' });
    await guard.waitFor();
    await shot('discard-guard');
    await guard.getByRole('button', { name: 'Continuer la saisie' }).click();
    await form.getByRole('listitem').filter({ hasText: 'Sticker Mousse' }).waitFor();

    const place = async ({ time, product, quantity = 1, note = '', gift = false }) => {
        await fillDate(form.getByRole('group', { name: 'Date', exact: true }), `${day}T${time}`);
        await form.getByRole('group', { name: 'Événement' }).getByText('Salon fantastique').waitFor();
        await choose(form.getByRole('combobox', { name: 'Produit' }), product);
        await form.getByLabel('Quantité', { exact: true }).fill(String(quantity));
        await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
        if (note) await form.getByLabel('Commentaire').fill(note);
        if (gift) await form.getByRole('button', { name: 'Cadeau', exact: true }).click();
        await form.getByTestId('order-form-total').waitFor();
        await shot(`order-${time.replace(':', 'h')}-filled`);
        await form.getByRole('button', { name: 'Enregistrer la commande' }).click();
        const reference = await nextReference();
        await shot(`order-${time.replace(':', 'h')}-saved`);
        return reference;
    };

    await form.getByRole('button', { name: /^Supprimer Sticker Mousse/ }).click();
    const refA = await place({ time: '10:00', product: /^Sticker Brume/, quantity: 2 });
    const refB = await place({ time: '10:30', product: /Escargot/, note: 'Verify fusion', gift: true });
    const refC = await place({ time: '11:00', product: /^Sticker Fougère/, note: 'Verify remboursée' });
    const refD = await place({ time: '11:30', product: /^Sticker Champignon/, note: 'Verify supprimée' });
    console.log(`proof: placed A=${refA} (2 x Sticker Brume), B=${refB} (Escargot, Cadeau), C=${refC}, D=${refD}`);
    await modal.getByRole('button', { name: 'Fermer' }).click();
    await modal.waitFor({ state: 'hidden' });

    const hrefs = {};
    for (const reference of [refA, refB, refC, refD]) {
        const link = page.getByRole('row').filter({ hasText: reference }).getByRole('link', { name: reference });
        hrefs[reference] = await link.getAttribute('href');
    }
    await shot('orders-after-placing');

    await choose(page.getByRole('combobox', { name: 'Événement' }).first(), 'Salon fantastique');
    await page.getByRole('row').filter({ hasText: refD }).waitFor();
    await shot('filter-event');
    const search = page.getByLabel('Rechercher une commande');
    await search.fill(refA);
    await page.getByRole('row').filter({ hasText: refD }).waitFor({ state: 'hidden' });
    await shot('filter-search');
    await search.fill('');
    await page.getByRole('button', { name: 'Canal', exact: true }).click();
    await page.getByRole('option', { name: /Boutique Etsy/ }).click();
    await page.keyboard.press('Escape');
    await page.getByText('Canal : Boutique Etsy').waitFor();
    await page.getByRole('row').filter({ hasText: refA }).waitFor({ state: 'hidden' });
    await shot('filter-channel');
    await page.getByRole('button', { name: 'Tout effacer' }).click();
    await page.getByRole('row').filter({ hasText: refA }).waitFor();

    await page.getByRole('checkbox', { name: `Sélectionner la commande ${refA}` }).check();
    await page.getByRole('region', { name: 'Sélection' }).getByText(/1 commande sélectionnée · .+ · bénéfice /).waitFor();
    await shot('selection');
    await page.getByRole('button', { name: 'Recalculer les frais du canal' }).click();
    await toast(/Frais recalculés pour 1 commande\./);

    await page.goto(hrefs[refB]);
    await page.getByRole('heading', { level: 1, name: `Commande ${refB}` }).waitFor();
    await total(/^\s*0,00/);
    await shot('order-B-gift');
    await page.getByRole('button', { name: 'Retirer Cadeau' }).click();
    await toast(/Remise « Cadeau » retirée\./);
    await total(/^\s*8,00/);
    await page.getByRole('button', { name: 'Ajouter une remise' }).click();
    const grant = page.getByRole('dialog', { name: 'Ajouter une remise' });
    await shot('order-B-add-discount');
    await grant.getByRole('button', { name: 'Appliquer la remise' }).click();
    await toast(/Remise « Cadeau » appliquée\./);
    await total(/^\s*0,00/);
    await page.getByRole('button', { name: 'Retirer Cadeau' }).click();
    await total(/^\s*8,00/);
    await shot('order-B-gift-withdrawn');

    await page.goto(hrefs[refA]);
    await page.getByRole('heading', { level: 1, name: `Commande ${refA}` }).waitFor();
    await total(/^\s*24,00/);
    await page.getByRole('button', { name: 'Fusionner avec…' }).click();
    const merge = page.getByRole('dialog', { name: 'Fusionner deux commandes' });
    await merge.getByRole('radiogroup', { name: 'Commande à fusionner' }).waitFor();
    await shot('order-A-merge-dialog');
    await merge.getByRole('button', { name: 'Fusionner les commandes', exact: true }).click();
    await toast(new RegExp(`Commande ${refB} fusionnée dans celle-ci\\.`));
    await page.getByRole('cell', { name: /Escargot/ }).first().waitFor();
    await total(/^\s*32,00/);
    await shot('order-A-merged');

    await page.getByRole('button', { name: 'Ajouter un commentaire' }).click();
    const note = page.getByRole('dialog', { name: 'Commentaire' });
    await note.getByLabel('Commentaire').fill('Verify commentaire');
    await shot('order-A-comment-filled');
    await note.getByRole('button', { name: 'Enregistrer' }).click();
    await toast(/Commentaire enregistré\./);
    await page.getByRole('region', { name: 'Commentaire' }).getByText('Verify commentaire').waitFor();

    await page.getByRole('button', { name: /^Modifier l.affranchissement$/ }).click();
    const postage = page.getByRole('dialog', { name: 'Affranchissement' });
    await postage.getByLabel('Affranchissement').fill('1,50');
    await shot('order-A-postage-filled');
    await postage.getByRole('button', { name: 'Enregistrer' }).click();
    await toast(/Affranchissement enregistré\./);
    await page.getByRole('region', { name: 'Récapitulatif' }).getByText('1,50').waitFor();

    const supplies = page.getByRole('region', { name: 'Fournitures' });
    const addSupply = async (quantity) => {
        await supplies.getByRole('button', { name: 'Ajouter une fourniture' }).click();
        const dialog = page.getByRole('dialog', { name: 'Ajouter une fourniture' });
        await dialog.getByRole('spinbutton', { name: 'Quantité' }).fill(String(quantity));
        await shot(`order-A-supply-${quantity}-filled`);
        await dialog.getByRole('button', { name: 'Ajouter la fourniture', exact: true }).click();
        await toast(/Fourniture ajoutée\./);
        await supplies.getByRole('row').filter({ hasText: 'Pochette' }).getByRole('cell', { name: String(quantity), exact: true }).waitFor();
    };
    await addSupply(2);
    await shot('order-A-supply-added');
    await supplies.getByRole('button', { name: /^Retirer Pochette/ }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Retirer la fourniture' }).click();
    await toast(/retirée\.$/);
    await supplies.getByText('Aucune fourniture.').waitFor();
    await addSupply(1);
    await shot('order-A-final');
    console.log(`proof: A total ${(await page.getByTestId('order-total').textContent()).trim()}`);

    await page.goto(hrefs[refC]);
    await page.getByRole('heading', { level: 1, name: `Commande ${refC}` }).waitFor();
    await page.getByRole('button', { name: 'Rembourser' }).click();
    await page.getByRole('alertdialog').waitFor();
    await shot('order-C-refund-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: /^Rembourser \d/ }).click();
    await toast(/Commande remboursée\./);
    await page.getByText(/Remboursée le/).first().waitFor();
    await shot('order-C-refunded');

    await page.goto(hrefs[refD]);
    await page.getByRole('heading', { level: 1, name: `Commande ${refD}` }).waitFor();
    await page.getByRole('button', { name: 'Supprimer la commande' }).click();
    await shot('order-D-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer la commande' }).click();
    await page.waitForURL(/\/orders(\?.*)?$/);
    await page.getByRole('row').filter({ hasText: refA }).waitFor();
    console.log(`proof: "Remboursée" badges ${await page.getByText('Remboursée', { exact: true }).count()}, "Annulée" badges ${await page.getByText('Annulée', { exact: true }).count()}`);
    console.log(`proof: D listed after delete: ${await page.getByRole('row').filter({ hasText: refD }).count()}`);
    await shot('orders-final');
    const fillCosts = page.getByRole('button', { name: "Compléter les coûts d'achat" });
    console.log(`proof: "Compléter les coûts d'achat" buttons ${await fillCosts.count()}`);
    if (await fillCosts.count()) {
        await fillCosts.click();
        await toast(/coût d'achat/);
        await shot('orders-costs-filled');
    }
};
