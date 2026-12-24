export default async ({ page, shot, choose, widths }) => {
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

    const day = new Date(Date.now() - 20 * 86_400_000).toISOString().slice(0, 10);
    await page.evaluate(async (releaseDay) => {
        const post = async (url, data) => {
            const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) });
            if (!response.ok) throw new Error(`${url} answered ${response.status}`);
            return response.json();
        };
        const { id } = await post('/api/design-collections', { name: 'Verify retard' });
        await post(`/api/design-collections/${id}/release`, { day: releaseDay, steps: [{ label: 'Verify croquis', days: 2 }, { label: 'Verify encrage', days: 1 }] });
    }, day);
    await page.goto('/dashboard');
    await page.getByText(/en retard de plus de 3 jours/).first().waitFor();
    await widths('dashboard-overdue');
    await page.goto('/planning');
    const overdue = page.getByRole('region', { name: 'Plus de 3 jours de retard' });
    await overdue.getByRole('link', { name: 'Verify retard' }).waitFor();
    await widths('planning-overdue');
    await overdue.getByRole('button', { name: 'Replanifier : Verify retard' }).click();
    const replan = page.getByRole('dialog', { name: 'Replanifier le travail en retard' });
    await replan.getByText(/Sortie :/).waitFor();
    await widths('planning-overdue-replan');
    await replan.getByRole('button', { name: 'Enregistrer le nouveau planning' }).click();
    await toast('Planning mis à jour.');
    await overdue.waitFor({ state: 'detached' });
    await widths('planning-overdue-replanned');
    console.log('proof: late release Verify retard planned again');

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
