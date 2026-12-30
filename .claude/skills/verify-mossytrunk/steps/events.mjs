export default async ({ page, shot }) => {
    page.setDefaultTimeout(30000);
    const iso = (days) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);
    const [start, end] = [iso(60), iso(61)];
    const toast = async (text) => {
        const found = page.getByTestId('toast').filter({ hasText: text }).first();
        await found.waitFor();
        console.log(`toast: ${(await found.textContent()).trim()}`);
    };
    const fillAmount = async (field, value) => {
        await field.fill(value);
        await field.press('Tab');
    };
    const fillRange = async (group, from, to) => {
        const segments = group.getByRole('spinbutton');
        for (const [offset, iso] of [[0, from], [3, to]]) {
            const [year, month, day] = iso.split('-');
            for (const [index, value] of [[2, year], [1, month], [0, day]]) {
                await segments.nth(offset + index).click();
                await segments.nth(offset + index).pressSequentially(value);
            }
        }
    };

    await page.goto('/events');
    await page.getByRole('heading', { name: 'Marchés & salons', exact: true }).first().waitFor();
    await shot('events-list');

    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    let dialog = page.getByRole('dialog', { name: 'Nouveau marché ou salon' });
    await dialog.getByLabel('Nom').fill('Verify Market');
    await dialog.getByLabel('Lieu').fill('Lille');
    await fillRange(dialog.getByRole('group', { name: 'Dates' }), start, end);
    await shot('event-new-filled');
    await dialog.getByRole('button', { name: "Créer l'événement" }).click();
    await toast('Événement « Verify Market » créé.');
    await dialog.waitFor({ state: 'hidden' });
    await shot('event-created');
    console.log(`proof: event Verify Market|Lille|${start}|${end}`);

    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    dialog = page.getByRole('dialog', { name: 'Nouveau marché ou salon' });
    await dialog.getByLabel('Nom').fill('Verify Application');
    await dialog.getByLabel('Lieu').fill('Paris');
    await dialog.getByRole('radio', { name: /^Pas encore confirmée/ }).click();
    await dialog.getByRole('radio', { name: 'Un mois, jours à préciser' }).click();
    await dialog.getByRole('combobox', { name: 'Mois' }).click();
    await page.getByRole('option').last().click();
    await dialog.locator('input[aria-label="Priorité"]').fill('2');
    await dialog.locator('input[aria-label="Fréquentation"]').fill('4000');
    await dialog.getByRole('textbox', { name: /^Notes/ }).fill('Beaucoup de monde le samedi.');
    await dialog.getByRole('button', { name: "Créer l'événement" }).click();
    await toast('Événement « Verify Application » créé.');
    await shot('event-unconfirmed-listed');
    await page.getByRole('link', { name: 'Calendrier', exact: true }).click();
    await page.getByRole('link', { name: 'Verify Application' }).waitFor();
    await shot('events-calendar');
    await page.getByRole('button', { name: 'Avancer de 3 mois' }).click();
    await page.waitForURL(/from=/);
    await shot('events-calendar-next');
    await page.getByRole('button', { name: 'Reculer de 3 mois' }).click();
    await page.getByRole('link', { name: 'Verify Application' }).waitFor();
    await page.getByRole('button', { name: 'Avancer de 3 mois' }).click();
    await page.getByRole('button', { name: "Aujourd'hui" }).click();
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    dialog = page.getByRole('dialog', { name: 'Nouveau marché ou salon' });
    await dialog.getByLabel('Nom').fill('Verify Calendar');
    await dialog.getByLabel('Lieu').fill('Arras');
    await fillRange(dialog.getByRole('group', { name: 'Dates' }), iso(120), iso(121));
    await dialog.getByRole('button', { name: "Créer l'événement" }).click();
    await toast('Événement « Verify Calendar » créé.');
    await page.getByRole('link', { name: 'Verify Calendar' }).waitFor();
    await shot('events-calendar-created');
    await page.getByRole('link', { name: 'Liste', exact: true }).click();
    await page.goto('/events');
    await page.getByRole('link', { name: 'Verify Application' }).click();
    await page.getByRole('button', { name: "J'ai candidaté" }).click();
    await page.getByRole('button', { name: 'Accepté' }).waitFor();
    await shot('event-applied');
    await page.getByRole('button', { name: 'Accepté' }).click();
    await fillRange(page.getByRole('group', { name: 'Dates', exact: true }), iso(400), iso(401));
    await shot('event-exact-days');
    await page.getByRole('button', { name: "Confirmer l'événement" }).click();
    await page.getByRole('link', { name: "Faire l'inventaire" }).waitFor();
    await shot('event-confirmed');
    console.log(`proof: event Verify Application|Paris|${iso(400)}|${iso(401)}`);

    await page.goto('/events?new');
    await page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).waitFor();
    await shot('event-new-from-link');
    await page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).getByRole('button', { name: 'Annuler' }).click();

    await page.goto('/events');
    await page.getByRole('link', { name: /Verify Market/ }).first().click();
    await page.getByRole('heading', { name: /Verify Market/ }).first().waitFor();
    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    dialog = page.getByRole('dialog', { name: "Modifier l'événement" });
    await dialog.getByLabel('Nom').fill('Verify Market 2');
    await fillAmount(dialog.getByRole('spinbutton', { name: /Jours de marge/ }), '2');
    await shot('event-edit-filled');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();
    await toast('Événement « Verify Market 2 » mis à jour.');
    await page.getByRole('heading', { name: /Verify Market 2/ }).first().waitFor();
    await shot('event-edited');
    console.log(`proof: event Verify Market 2|Lille|${start}|${end}|2`);

    await page.getByRole('button', { name: 'Ajouter une dépense', exact: true }).click();
    dialog = page.getByRole('dialog', { name: 'Nouvelle dépense' });
    await dialog.getByLabel('Libellé').fill('Stand verify');
    await fillAmount(dialog.getByRole('spinbutton', { name: 'Montant' }), '120');
    await dialog.getByRole('switch', { name: 'Répartir sur plusieurs événements' }).click();
    await fillAmount(dialog.getByRole('spinbutton', { name: "Nombre d'événements" }), '2');
    await shot('event-expense-filled');
    await dialog.getByRole('button', { name: 'Ajouter la dépense' }).click();
    await toast('Dépense « Stand verify » ajoutée.');
    await page.getByRole('cell', { name: /^Stand verify/ }).first().waitFor();
    await shot('event-expense-added');

    await page.getByRole('button', { name: 'Modifier Stand verify' }).click();
    dialog = page.getByRole('dialog', { name: 'Modifier la dépense' });
    await fillAmount(dialog.getByRole('spinbutton', { name: 'Montant' }), '150');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();
    await toast('Dépense « Stand verify » modifiée.');
    await shot('event-expense-edited');
    console.log('proof: expense Stand verify|15000|2');

    await page.getByRole('button', { name: 'Plus', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Ajouter un don' }).click();
    dialog = page.getByRole('dialog', { name: 'Nouveau don' });
    await fillAmount(dialog.getByRole('spinbutton', { name: 'Montant' }), '25');
    await dialog.getByLabel('Libellé').fill('Boîte à dons verify');
    await shot('event-donation-filled');
    await dialog.getByRole('button', { name: 'Ajouter le don' }).click();
    await toast(/Don de .* ajouté/);
    await page.getByRole('cell', { name: 'Boîte à dons verify', exact: true }).waitFor();
    await shot('event-donation-added');
    console.log('proof: donation Boîte à dons verify|2500');

    await page.goto('/events');
    await page.getByRole('link', { name: /Marché des créateurs/ }).first().click();
    await page.getByRole('heading', { name: /Marché des créateurs/ }).first().waitFor();
    const eventUrl = page.url();
    await page.getByRole('button', { name: 'Plus', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Vérifier les commandes' }).click();
    await page.getByRole('heading', { name: 'Vérification des commandes', exact: true }).waitFor();
    await page.waitForLoadState('networkidle');
    const tick = page.getByRole('checkbox', { name: /^Commande .* vérifiée$/, checked: false }).first();
    const tickName = await tick.getAttribute('aria-label');
    await shot('event-order-check-before');
    const ticked = page.waitForResponse((response) => response.url().endsWith('/check') && response.request().method() === 'PUT');
    await tick.click();
    await ticked;
    await page.reload();
    await page.getByRole('checkbox', { name: tickName, checked: true }).waitFor();
    await shot('event-order-check-after');
    console.log(`proof: order checked ${tickName}`);

    await page.goto(eventUrl);
    await page.getByRole('link', { name: "Faire l'inventaire" }).click();
    await page.getByRole('heading', { name: 'Inventaire', exact: true }).waitFor();
    await page.locator('tbody tr').first().waitFor();
    const rows = page.locator('tbody tr');
    let counted = null;
    for (let index = 0; index < (await rows.count()) && counted === null; index++) {
        const row = rows.nth(index);
        const expected = Number((await row.locator('td').nth(2).textContent()).trim());
        if (expected >= 1) {
            counted = { label: (await row.locator('td').first().textContent()).trim(), expected };
            await row.getByRole('spinbutton').fill(String(expected - 1));
            await row.getByRole('spinbutton').press('Tab');
        }
    }
    if (counted === null) throw new Error('no stock check row with an expected stock of at least 1');
    await shot('event-stock-check-before');
    await page.getByRole('button', { name: "Enregistrer l'inventaire" }).click();
    await toast('Inventaire enregistré');
    await page.getByRole('heading', { name: /Marché des créateurs/ }).first().waitFor();
    await shot('event-stock-check-after');
    console.log(`proof: stock check ${counted.label}|${counted.expected}|${counted.expected - 1}|1`);

    const banner = page.getByRole('alert').getByRole('row').filter({ has: page.getByRole('button', { name: /Classer l.écart/ }) }).first();
    await banner.waitFor();
    console.log(`proof: dismissing ${(await banner.textContent()).trim()}`);
    await shot('event-discrepancy-before');
    await banner.getByRole('button', { name: /Classer l.écart/ }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: "Classer l'écart", exact: true }).click();
    await toast(/Écart de .* classé/);
    await shot('event-discrepancy-after');
    console.log('proof: stock_check_line dismissed_units>0|unexplained=0 for the dismissed line');
};
