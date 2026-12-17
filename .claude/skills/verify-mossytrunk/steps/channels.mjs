export default async ({ page, shot, choose }) => {
    page.setDefaultTimeout(30000);
    const toasts = page.getByTestId('toast');
    const toast = async (pattern) => {
        const message = toasts.filter({ hasText: pattern }).last();
        await message.waitFor();
        console.log(`toast: ${(await message.textContent()).trim()}`);
    };
    const addChannel = async (name, kind) => {
        await page.getByRole('button', { name: 'Ajouter un canal' }).click();
        const dialog = page.getByRole('dialog', { name: 'Ajouter un canal' });
        await dialog.getByLabel('Nom').fill(name);
        await dialog.getByRole('radio', { name: kind }).click();
        await shot(`channel-${name.replace(/\W+/g, '-')}-filled`);
        await dialog.getByRole('button', { name: 'Ajouter le canal' }).click();
        await toast(new RegExp(`Canal « ${name} » ajouté\\.`));
        await page.getByRole('link', { name, exact: true }).waitFor();
    };

    await page.goto('/channels');
    await page.getByRole('heading', { name: 'Canaux de vente', exact: true, level: 1 }).waitFor();
    await page.getByRole('link', { name: 'Marchés', exact: true }).waitFor();
    await shot('channels-list');

    await page.getByRole('button', { name: 'Modifier Marchés' }).click();
    const main = page.getByRole('dialog', { name: 'Modifier Marchés' });
    await main.getByText('Le canal principal reste un marché.').waitFor();
    console.log(`proof: main channel kind radios disabled: ${await main.getByRole('radio', { name: /^En ligne/ }).isDisabled()}`);
    await shot('channel-main-edit');
    await page.keyboard.press('Escape');
    await main.waitFor({ state: 'hidden' });
    console.log(`proof: delete buttons on the main channel: ${await page.getByRole('button', { name: 'Supprimer Marchés' }).count()}`);

    await addChannel('Verify Boutique', /^En ligne/);
    await addChannel('Verify éphémère', /^Vente directe/);
    await shot('channels-added');

    await page.getByRole('button', { name: 'Supprimer Verify éphémère' }).click();
    await shot('channel-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirmer ?' }).click();
    await toast(/Canal « Verify éphémère » supprimé\./);
    await page.getByRole('link', { name: 'Verify éphémère', exact: true }).waitFor({ state: 'hidden' });

    await page.getByRole('link', { name: 'Verify Boutique', exact: true }).click();
    await page.getByRole('heading', { name: 'Verify Boutique', level: 1 }).waitFor();
    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier Verify Boutique' });
    await edit.getByLabel('Nom').fill('Verify Comptoir');
    await edit.getByRole('radio', { name: /^Vente directe/ }).click();
    await shot('channel-edit-filled');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();
    await toast(/Canal « Verify Comptoir » modifié\./);
    await page.getByRole('heading', { name: 'Verify Comptoir', level: 1 }).waitFor();
    await shot('channel-edited');

    const costs = page.getByRole('region', { name: 'Frais par commande' });
    await costs.getByRole('button', { name: 'Ajouter un frais' }).click();
    let cost = page.getByRole('dialog', { name: 'Ajouter un frais' });
    await cost.getByLabel('Nom').fill('Commission Verify');
    await cost.getByRole('spinbutton').fill('10');
    await shot('channel-cost-filled');
    await cost.getByRole('button', { name: 'Ajouter un frais' }).click();
    await toast(/Frais « Commission Verify » ajouté\./);
    await costs.getByText('10 %').waitFor();

    await costs.getByRole('button', { name: 'Modifier Commission Verify' }).click();
    cost = page.getByRole('dialog', { name: 'Modifier le frais' });
    await cost.getByRole('spinbutton').fill('12');
    await cost.getByRole('button', { name: 'Enregistrer' }).click();
    await toast(/Frais « Commission Verify » modifié\./);
    await costs.getByText('12 %').waitFor();

    await costs.getByRole('button', { name: 'Ajouter un frais' }).click();
    cost = page.getByRole('dialog', { name: 'Ajouter un frais' });
    await cost.getByLabel('Nom').fill('Frais fixe Verify');
    await cost.getByRole('radio', { name: '€ par commande' }).or(cost.getByRole('button', { name: '€ par commande' })).first().click();
    await cost.getByRole('spinbutton').fill('0,30');
    await cost.getByRole('button', { name: 'Ajouter un frais' }).click();
    await toast(/Frais « Frais fixe Verify » ajouté\./);
    await costs.getByText('Frais fixe Verify').waitFor();
    await shot('channel-costs');
    await costs.getByRole('button', { name: 'Supprimer Frais fixe Verify' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirmer ?' }).click();
    await toast(/Frais « Frais fixe Verify » supprimé\./);
    await costs.getByText('Frais fixe Verify').waitFor({ state: 'hidden' });

    const supplies = page.getByRole('group', { name: 'Fournitures' });
    const toggleSupply = async (name) => {
        const chip = supplies.getByRole('button', { name, exact: true });
        const next = (await chip.getAttribute('data-state')) === 'on' ? 'off' : 'on';
        await Promise.all([
            page.waitForResponse((response) => /\/api\/sales-channels\/[^/]+\/supplies$/.test(response.url()) && response.request().method() === 'PUT', { timeout: 60000 }),
            chip.click(),
        ]);
        await toast(/Fournitures du canal enregistrées\./);
        await page.waitForLoadState('networkidle');
        await supplies.locator(`[data-state="${next}"]`, { hasText: name }).waitFor();
    };
    await toggleSupply('Enveloppe kraft');
    await toggleSupply('Pochette');
    await shot('channel-supplies-two');
    await toggleSupply('Pochette');
    await shot('channel-supplies-one');

    await page.getByRole('searchbox', { name: 'Rechercher un produit' }).fill('Sticker');
    await page.getByRole('button', { name: 'Modifier les prix affichés' }).click();
    const batch = page.getByRole('dialog', { name: 'Modifier les prix de Verify Comptoir' });
    await choose(batch.getByRole('combobox', { name: 'Nouveau prix' }), "D'après un autre prix");
    await choose(batch.getByRole('combobox', { name: 'À partir de' }), 'Marchés');
    const adjustment = batch.getByRole('spinbutton', { name: 'Ajustement' });
    await adjustment.fill('10');
    await adjustment.press('Tab');
    await batch.getByRole('list', { name: 'Aperçu' }).waitFor();
    const apply = batch.getByRole('button', { name: /^Appliquer à \d+ produit/ });
    console.log(`proof: batch button "${(await apply.textContent()).trim()}"`);
    await shot('channel-batch-filled');
    await apply.click();
    await toast(/\d+ produits? mis à jour\./);
    await shot('channel-batch-applied');

    await page.getByRole('searchbox', { name: 'Rechercher un produit' }).fill('Sticker Brume');
    await page.getByRole('button', { name: 'Modifier le prix de Sticker Brume' }).click();
    const price = page.getByRole('dialog', { name: 'Prix de Sticker Brume sur Verify Comptoir' });
    await price.getByLabel('Prix', { exact: true }).fill('10');
    await shot('channel-price-filled');
    await price.getByRole('button', { name: 'Enregistrer' }).click();
    await toast(/Prix de Sticker Brume enregistré\./);
    await page.getByRole('row').filter({ hasText: 'Sticker Brume' }).getByText('10,00').waitFor();
    await shot('channel-price-saved');

    await page.reload();
    await page.getByRole('heading', { name: 'Verify Comptoir', level: 1 }).waitFor();
    await page.getByRole('region', { name: 'Frais par commande' }).getByText('12 %').waitFor();
    await shot('channel-reloaded');
};
