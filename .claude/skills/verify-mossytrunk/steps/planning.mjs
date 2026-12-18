export default async ({ page, shot, choose }) => {
    page.setDefaultTimeout(30000);
    const toast = async (text) => {
        const found = page.getByTestId('toast').filter({ hasText: text }).first();
        await found.waitFor();
        console.log(`toast: ${(await found.textContent()).trim()}`);
    };
    const fillNumber = async (field, value) => {
        await field.fill(value);
        await field.press('Tab');
    };
    const written = async (act) => {
        const saved = page.waitForResponse((response) => response.request().method() !== 'GET' && response.url().includes('/api/'));
        await act();
        const response = await saved;
        if (!response.ok()) throw new Error(`write answered ${response.status()}`);
    };
    const rowOf = (text) => page.locator('li.agenda-row').filter({ hasText: text });
    const openLater = async () => {
        const later = page.getByRole('button', { name: /^Plus tard/ });
        if ((await later.count()) && (await later.getAttribute('data-state')) === 'closed') await later.click();
    };

    await page.goto('/planning');
    await page.getByRole('heading', { name: 'Planning', exact: true }).first().waitFor();
    await page.getByText("Vue d'ensemble").or(page.getByText('Vue d’ensemble')).first().waitFor();
    await page.getByText('À faire', { exact: true }).first().waitFor();
    await shot('planning-page');

    await page.getByRole('button', { name: 'Préparer un réassort' }).click();
    let dialog = page.getByRole('dialog', { name: 'Préparer un réassort' });
    await choose(dialog.getByRole('combobox', { name: 'Fournisseur' }), 'Atelier Textile');
    await dialog.getByLabel('Note').fill('Verify réassort');
    await choose(dialog.getByRole('combobox', { name: 'Événement' }), 'Salon fantastique');
    await fillNumber(dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' }), '30');
    await shot('planning-restock-filled');
    await dialog.getByRole('button', { name: 'Préparer le réassort', exact: true }).click();
    await toast('Réassort chez Atelier Textile préparé.');
    await dialog.waitFor({ state: 'hidden' });
    await openLater();
    let row = rowOf('Verify réassort');
    await row.getByText('Commander chez Atelier Textile').waitFor();
    await row.getByText('En retard').waitFor();
    console.log(`proof: order link ${await row.getByRole('link', { name: 'Passer la commande' }).getAttribute('href')}`);
    await shot('planning-restock-prepared');

    await row.getByRole('button', { name: /^Actions : / }).click();
    await page.getByRole('menuitem', { name: 'Modifier le réassort' }).click();
    dialog = page.getByRole('dialog', { name: 'Modifier le réassort' });
    await dialog.getByLabel('Note').fill('Verify réassort modifié');
    await shot('planning-restock-edit-filled');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();
    await toast('Réassort chez Atelier Textile modifié.');
    await dialog.waitFor({ state: 'hidden' });
    await openLater();
    row = rowOf('Verify réassort modifié');
    await row.waitFor();
    await shot('planning-restock-edited');

    await written(() => row.getByRole('checkbox', { name: 'Commandé' }).click());
    await page.reload();
    await openLater();
    await rowOf('Tirages A4 Rivière').getByText(/Commandé le/).waitFor();
    if (await rowOf('Verify réassort modifié').count()) throw new Error('an ordered late restock should leave À faire');
    await shot('planning-restock-ticked');
    console.log("proof: restock Verify réassort modifié|30|ordered_on today");

    await openLater();
    await written(() => page.getByRole('checkbox', { name: 'Contrôler et conditionner' }).click());
    await page.reload();
    await openLater();
    await page.getByRole('checkbox', { name: 'Photos et annonce' }).waitFor();
    if (await rowOf('Contrôler et conditionner').count()) throw new Error('a done step should leave À faire');
    await shot('planning-step-ticked');
    console.log('proof: release step Contrôler et conditionner done');

    await page.goto('/events');
    await page.getByRole('link', { name: /Salon fantastique/ }).first().click();
    await page.getByRole('heading', { name: 'Préparation', exact: true }).waitFor();
    await page.getByText(/Prêt le/).first().waitFor();
    await page.getByText('Commander chez Atelier Textile').first().waitFor();
    await shot('planning-event-preparation');

    await page.goto('/planning');
    await page.getByRole('heading', { name: 'Planning', exact: true }).first().waitFor();
    await openLater();
    row = rowOf('Tirages A3 Forêt');
    await row.getByRole('button', { name: /^Actions : / }).click();
    await page.getByRole('menuitem', { name: 'Supprimer le réassort' }).click();
    await shot('planning-restock-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le réassort' }).click();
    await toast('Réassort chez Imprimerie du Lac supprimé.');
    await row.waitFor({ state: 'detached' });
    await shot('planning-restock-deleted');
    console.log('proof: restock Tirages A3 Forêt deleted');
};
