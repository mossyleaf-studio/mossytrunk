export default async ({ page, shot, fillDate }) => {
    page.setDefaultTimeout(30000);
    const isoDay = (offset) => new Date(Date.now() + offset * 86_400_000).toISOString().slice(0, 10);
    const toasts = page.getByTestId('toast');
    const toast = async (pattern) => {
        const message = toasts.filter({ hasText: pattern }).last();
        await message.waitFor();
        console.log(`toast: ${(await message.textContent()).trim()}`);
    };
    const rule = (name) => page.getByTestId(`discount-rule-${name}`);
    const openForm = async () => {
        await page.getByRole('button', { name: 'Nouvelle remise' }).click();
        return page.getByRole('dialog', { name: 'Nouvelle remise' }).locator('form');
    };
    const pickCategory = async (form, name) => {
        await form.getByRole('combobox', { name: /^Catégories et produits de la condition 1/ }).fill(name);
        await page.getByRole('option', { name, exact: true }).click();
        await page.keyboard.press('Escape');
    };
    const isOn = (name) => rule(name).locator('[role="switch"][aria-checked="true"]');
    const startOn = async (form, offset) => {
        await form.getByRole('button', { name: /^Période/ }).click();
        await fillDate(form.getByRole('group', { name: /^Début/ }), isoDay(offset));
    };

    await page.goto('/discounts');
    await page.getByRole('heading', { name: 'Remises', exact: true, level: 1 }).waitFor();
    await page.getByRole('columnheader', { name: /^En cours et à venir/ }).waitFor();
    await shot('discounts-list');

    const upcoming = 'Verify 2 stickers';
    let form = await openForm();
    await form.getByLabel('Nom').fill(upcoming);
    await form.getByLabel('Quantité de la condition 1').fill('2');
    await pickCategory(form, 'Sticker');
    await form.getByRole('group', { name: "Type d'action" }).getByRole('button', { name: 'Remise en €' }).click();
    await form.getByRole('spinbutton', { name: 'Montant', exact: true }).fill('1');
    await startOn(form, 30);
    await form.getByTestId('discount-rule-pricing').waitFor();
    console.log(`proof: pricing preview "${(await form.getByTestId('discount-rule-pricing').textContent()).trim()}"`);
    await shot('discount-upcoming-filled');
    await form.getByRole('button', { name: 'Créer la remise' }).click();
    await toast(new RegExp(`Remise « ${upcoming} » créée\\.`));
    await rule(upcoming).getByText('À venir').first().waitFor();
    await shot('discount-upcoming-created');

    await rule(upcoming).getByRole('button', { name: `Modifier ${upcoming}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la remise' }).locator('form');
    await edit.getByRole('spinbutton', { name: 'Montant', exact: true }).fill('2');
    await shot('discount-upcoming-edit');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();
    await toast(new RegExp(`Remise « ${upcoming} » mise à jour\\.`));
    await rule(upcoming).getByText('2,00').first().waitFor();

    await rule(upcoming).getByRole('switch').click();
    await toast(/lancée à partir d'aujourd'hui\./);
    await page.reload();
    await isOn(upcoming).waitFor();
    await shot('discount-upcoming-started');

    await rule(upcoming).getByRole('switch').click();
    await toast(/Cette remise commence aujourd'hui/);
    await shot('discount-stop-refused');
    await toasts.filter({ hasText: /commence aujourd'hui/ }).getByRole('button', { name: 'Fermer' }).click();
    await isOn(upcoming).waitFor();

    const passed = 'Verify Passé';
    form = await openForm();
    await form.getByLabel('Nom').fill(passed);
    await pickCategory(form, 'Sticker');
    await form.getByRole('group', { name: "Type d'action" }).getByRole('button', { name: 'Remise en €' }).click();
    await form.getByRole('spinbutton', { name: 'Montant', exact: true }).fill('1');
    await startOn(form, -10);
    await shot('discount-running-filled');
    await form.getByRole('button', { name: 'Créer la remise' }).click();
    await toast(new RegExp(`Remise « ${passed} » créée\\.`));
    await isOn(passed).waitFor();
    await rule(passed).getByRole('switch').click();
    await toast(/arrêtée : elle s'est terminée hier\./);
    await page.getByRole('button', { name: /^Passées/ }).click();
    await rule(passed).getByText('Expirée').waitFor();
    console.log(`proof: switches on the expired rule: ${await rule(passed).getByRole('switch').count()}`);
    await shot('discount-running-stopped');

    const manual = 'Verify Cadeau 50 %';
    form = await openForm();
    await form.getByLabel('Nom').fill(manual);
    await form.getByRole('switch', { name: 'Remise manuelle' }).click();
    await form.getByText('Si la commande contient', { exact: true }).waitFor({ state: 'hidden' });
    await form.getByRole('group', { name: "Type d'action" }).getByRole('button', { name: 'Remise en %' }).click();
    await form.getByRole('spinbutton', { name: 'Pourcentage' }).fill('50');
    await shot('discount-manual-filled');
    await form.getByRole('button', { name: 'Créer la remise' }).click();
    await toast(new RegExp(`Remise « ${manual} » créée\\.`));
    await rule(manual).getByText('Manuelle · toute la commande').waitFor();
    await shot('discount-manual-created');

    await rule(manual).getByRole('button', { name: `Supprimer ${manual}` }).click();
    await shot('discount-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer la remise' }).click();
    await toast(new RegExp(`Remise « ${manual} » supprimée\\.`));
    await rule(manual).waitFor({ state: 'hidden' });

    await page.goto('/discounts?rule=inconnue');
    await toast(/Cette remise n'existe plus\./);
    await shot('discount-unknown-rule');
};
