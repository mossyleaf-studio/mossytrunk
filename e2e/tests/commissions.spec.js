import { test, expect } from './support/test.js';
import { closeToast } from './support/toast.js';
import { unique } from './support/unique.js';

test('a private person and a business are created, edited and deleted', async ({ page }) => {
    const person = unique('Camille');
    const company = unique('Maison');
    await page.goto('/commissions');

    await page.getByRole('button', { name: 'Ajouter un client' }).click();
    const create = page.getByRole('dialog', { name: 'Ajouter un client' });
    await expect(create.getByLabel('SIRET')).toHaveCount(0);
    await create.getByLabel('Nom complet').fill(person);
    await create.getByRole('button', { name: 'Ajouter le client' }).click();
    await closeToast(page, `Client « ${person} » ajouté.`);

    await page.getByRole('button', { name: 'Ajouter un client' }).click();
    await create.getByRole('button', { name: 'Entreprise' }).click();
    await create.getByLabel('Raison sociale').fill(company);
    await create.getByLabel('Nom du contact').fill('Alex Martin');
    await create.getByLabel('SIRET').fill('123 456');
    await create.getByRole('button', { name: 'Ajouter le client' }).click();
    await expect(create.getByText('Le SIRET doit compter 14 chiffres.')).toBeVisible();
    await create.getByLabel('SIRET').fill('123 456 789 00012');
    await create.getByRole('button', { name: 'Ajouter le client' }).click();
    await closeToast(page, `Client « ${company} » ajouté.`);
    await expect(page.getByRole('row').filter({ hasText: company })).toContainText('Alex Martin');

    await page.getByRole('button', { name: `Modifier ${company}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier le client' });
    await expect(edit.getByLabel('SIRET')).toHaveValue('12345678900012');
    await edit.getByRole('button', { name: 'Particulier' }).click();
    await expect(edit.getByLabel('SIRET')).toHaveCount(0);
    await edit.getByLabel('Ville').fill('Lyon');
    await edit.getByRole('button', { name: 'Enregistrer le client' }).click();
    await closeToast(page, `Client « ${company} » modifié.`);
    const row = page.getByRole('row').filter({ hasText: company });
    await expect(row).toContainText('Particulier');
    await expect(row).not.toContainText('Alex Martin');
    await page.getByRole('button', { name: `Modifier ${company}` }).click();
    await expect(edit.getByLabel('Ville')).toHaveValue('Lyon');
    await edit.getByRole('button', { name: 'Annuler' }).click();

    for (const name of [company, person]) {
        await page.getByRole('button', { name: `Supprimer ${name}` }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le client' }).click();
        await closeToast(page, `Client « ${name} » supprimé.`);
    }
    await expect(page.getByText('Aucun client.')).toBeVisible();
});
