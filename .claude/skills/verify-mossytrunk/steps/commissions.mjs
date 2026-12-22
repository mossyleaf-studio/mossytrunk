export default async ({ page, shot, widths }) => {
    page.setDefaultTimeout(30000);
    const toast = async (pattern) => {
        const message = page.getByTestId('toast').filter({ hasText: pattern }).last();
        await message.waitFor();
        console.log(`toast: ${(await message.textContent()).trim()}`);
    };

    await page.goto('/commissions');
    await page.getByText('Camille Roux').waitFor();
    await widths('customers-list');

    await page.getByRole('button', { name: 'Ajouter un client' }).click();
    const dialog = page.getByRole('dialog', { name: 'Ajouter un client' });
    await dialog.getByRole('button', { name: 'Entreprise' }).click();
    await dialog.getByLabel('Raison sociale').fill('Verify Atelier');
    await dialog.getByLabel('SIRET').fill('123');
    await dialog.getByRole('button', { name: 'Ajouter le client' }).click();
    await dialog.getByText('Le SIRET doit compter 14 chiffres.').waitFor();
    await widths('customer-siret-refused');
    await dialog.getByLabel('SIRET').fill('123 456 789 00012');
    await dialog.getByRole('button', { name: 'Ajouter le client' }).click();
    await toast(/Client « Verify Atelier » ajouté\./);

    await page.getByRole('button', { name: 'Modifier Verify Atelier' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier le client' });
    await edit.getByRole('button', { name: 'Particulier' }).click();
    await widths('customer-edit');
    await edit.getByRole('button', { name: 'Enregistrer le client' }).click();
    await toast(/Client « Verify Atelier » modifié\./);

    await page.getByRole('button', { name: 'Supprimer Verify Atelier' }).click();
    await shot('customer-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le client' }).click();
    await toast(/Client « Verify Atelier » supprimé\./);
};
