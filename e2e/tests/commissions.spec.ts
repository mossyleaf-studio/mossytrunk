import { test, expect } from './support/test.ts';
import { fillDate } from './support/date.ts';
import { expectCleanLayout } from './support/layout.ts';
import { closeToast } from './support/toast.ts';
import { unique } from './support/unique.ts';

test('a private person and a business are created, edited and deleted', async ({ page }) => {
    const person = unique('Camille');
    const company = unique('Maison');
    await page.goto('/customers');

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

test('a commission goes from a new customer to paid', async ({ page }) => {
    const customer = unique('Camille');
    const title = unique('Portrait');
    const renamed = `${title} retouché`;
    await page.goto('/commissions');

    await page.getByRole('button', { name: 'Nouvelle commission' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commission' });
    await form.getByLabel('Intitulé').fill(title);
    await form.getByRole('button', { name: 'Nouveau client' }).click();
    await expect(form.getByPlaceholder('Nom complet')).toBeVisible();
    await form.getByLabel('Nom du nouveau client').fill(customer);
    await form.getByRole('button', { name: 'Créer' }).click();
    await expect(form.getByRole('combobox', { name: 'Client' })).toContainText(customer);
    await expect(form.getByLabel('Intitulé')).toHaveValue(title);

    await form.getByLabel('Désignation').fill('Portrait');
    await form.getByRole('spinbutton', { name: 'Quantité' }).fill('2');
    await form.getByRole('spinbutton', { name: 'Prix unitaire' }).pressSequentially('45');
    await expect(form.getByText('90,00 €')).toHaveCount(2);
    const quantity = form.getByRole('spinbutton', { name: 'Quantité' });
    await quantity.fill('2');
    await quantity.press('ArrowUp');
    await expect(form.getByText('135,00 €')).toHaveCount(2);
    await quantity.press('ArrowDown');
    await expect(form.getByText('90,00 €')).toHaveCount(2);
    await form.getByRole('button', { name: 'Ajouter une ligne' }).click();
    await form.getByLabel('Désignation').nth(1).fill('Cadre');
    await form.getByLabel('Détails').nth(1).fill('Chêne clair\nVerre mat');
    await form.getByRole('spinbutton', { name: 'Prix unitaire' }).nth(1).pressSequentially('10');
    await expect(form.getByText('100,00 €')).toBeVisible();
    await form.getByRole('button', { name: 'Ajouter la commission' }).click();
    await closeToast(page, `Commission « ${title} » ajoutée.`);

    const row = page.getByRole('row').filter({ hasText: title });
    await expect(row).toContainText('100,00 €');
    await expect(row).toContainText('À payer');
    await row.getByRole('link', { name: title }).click();

    await expect(page.getByRole('row').filter({ hasText: 'Cadre' })).toContainText('Verre mat');
    await page.getByRole('button', { name: 'Modifier' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la commission' });
    await expect(edit.getByLabel('Détails').nth(1)).toHaveValue('Chêne clair\nVerre mat');
    await edit.getByRole('button', { name: 'Retirer la ligne 2' }).click();
    await edit.getByLabel('Intitulé').fill(renamed);
    await edit.getByRole('button', { name: 'Enregistrer la commission' }).click();
    await closeToast(page, `Commission « ${renamed} » modifiée.`);
    await expect(page.getByRole('row').filter({ hasText: 'Cadre' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Marquer comme payée' }).click();
    const payment = page.getByRole('dialog', { name: 'Marquer comme payée' });
    await payment.getByRole('button', { name: 'Marquer comme payée' }).click();
    await closeToast(page, `Commission « ${renamed} » marquée payée.`);
    await expect(page.getByRole('button', { name: 'Supprimer', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Annuler le paiement' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler le paiement' }).click();
    await closeToast(page, `Paiement de « ${renamed} » annulé.`);

    await page.getByRole('button', { name: 'Marquer comme payée' }).click();
    await fillDate(payment.getByRole('group', { name: 'Jour du paiement' }).first(), '2025-12-31');
    await payment.getByRole('button', { name: 'Marquer comme payée' }).click();
    await closeToast(page, `Commission « ${renamed} » marquée payée.`);
    await expect(page.getByText('31 déc. 2025')).toBeVisible();
    await expectCleanLayout(page, new URL(page.url()).pathname);

    await page.goto('/customers');
    await page.getByRole('button', { name: `Supprimer ${customer}` }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le client' }).click();
    await closeToast(page, 'Ce client a des commissions : il ne peut pas être supprimé.');

    await page.goto('/commissions');
    await expect(row).toContainText('Payée');
    await row.getByRole('link', { name: title }).click();
    await page.getByRole('button', { name: 'Annuler le paiement' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler le paiement' }).click();
    await closeToast(page, `Paiement de « ${renamed} » annulé.`);
    await page.getByRole('button', { name: 'Supprimer', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer la commission' }).click();
    await closeToast(page, `Commission « ${renamed} » supprimée.`);
    await expect(page).toHaveURL(/\/commissions$/);
    await expect(row).toHaveCount(0);
});

test('a quote is attached, downloaded, replaced and removed', async ({ page }) => {
    const title = unique('Fresque');
    const pdf = (body: string) => ({ name: 'scan.pdf', mimeType: 'application/pdf', buffer: Buffer.from(`%PDF-1.7 ${body}`) });
    await page.goto('/commissions');
    await page.getByRole('button', { name: 'Nouvelle commission' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commission' });
    await form.getByRole('button', { name: 'Nouveau client' }).click();
    const customer = unique('Noa');
    await form.getByLabel('Nom du nouveau client').fill(customer);
    await form.getByRole('button', { name: 'Créer' }).click();
    await expect(form.getByRole('combobox', { name: 'Client' })).toContainText(customer);
    await form.getByLabel('Intitulé').fill(title);
    await form.getByLabel('Désignation').fill('Fresque');
    await form.getByRole('spinbutton', { name: 'Prix unitaire' }).pressSequentially('45');
    await form.getByRole('button', { name: 'Ajouter la commission' }).click();
    await closeToast(page, `Commission « ${title} » ajoutée.`);
    await page.getByRole('link', { name: title }).click();

    const picker = page.getByLabel('Fichier PDF du devis');
    await picker.setInputFiles({ name: 'scan.pdf', mimeType: 'application/pdf', buffer: Buffer.from('not a pdf') });
    await closeToast(page, 'Seul un fichier PDF peut être joint.');
    await picker.setInputFiles({ ...pdf(''), buffer: Buffer.alloc(5 * 1024 * 1024 + 1, '%PDF-') });
    await closeToast(page, 'Le fichier est trop volumineux : 5 Mo au maximum.');

    const attaching = page.waitForEvent('filechooser');
    await page.getByRole('button', { name: 'Joindre un devis' }).press('Enter');
    await (await attaching).setFiles(pdf('first'));
    await expect(page.getByRole('link', { name: 'Télécharger le devis' })).toBeFocused();
    await closeToast(page, 'Devis joint.');
    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Télécharger le devis' }).click();
    expect((await download).suggestedFilename()).toMatch(/^devis-fresque.*\.pdf$/);

    await page.getByRole('button', { name: 'Remplacer le devis' }).click();
    const chooser = page.waitForEvent('filechooser');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Remplacer le devis' }).click();
    await (await chooser).setFiles(pdf('second'));
    await closeToast(page, 'Devis remplacé.');
    await expectCleanLayout(page, new URL(page.url()).pathname);

    await page.getByRole('button', { name: 'Supprimer le devis' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le devis' }).click();
    await closeToast(page, 'Devis supprimé.');
    await expect(page.getByRole('button', { name: 'Joindre un devis' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Joindre une facture' })).toBeVisible();
});

test('the work of a commission is planned, shown on the planning, ticked and taken off', async ({ page }) => {
    const title = unique('Portrait');
    await page.goto('/commissions');
    await page.getByRole('button', { name: 'Nouvelle commission' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commission' });
    await form.getByRole('button', { name: 'Nouveau client' }).click();
    const customer = unique('Noa');
    await form.getByLabel('Nom du nouveau client').fill(customer);
    await form.getByRole('button', { name: 'Créer' }).click();
    await expect(form.getByRole('combobox', { name: 'Client' })).toContainText(customer);
    await form.getByLabel('Intitulé').fill(title);
    await form.getByLabel('Désignation').fill('Portrait');
    await form.getByRole('spinbutton', { name: 'Prix unitaire' }).pressSequentially('45');
    await form.getByRole('button', { name: 'Ajouter la commission' }).click();
    await closeToast(page, `Commission « ${title} » ajoutée.`);
    await page.getByRole('link', { name: title }).click();

    await page.getByRole('button', { name: 'Planifier le travail' }).click();
    const work = page.getByRole('dialog', { name: 'Travail de la commande' });
    await work.getByRole('spinbutton', { name: 'Jours estimés' }).fill('3');
    await work.getByRole('spinbutton', { name: 'Jours estimés' }).press('Tab');
    await expect(work.getByText('3 jours estimés, 4 jours prévus')).toBeVisible();
    await expect(work.getByRole('heading', { name: 'Ce qui va changer' })).toBeVisible();
    const { promise: held, resolve: reload } = Promise.withResolvers<void>();
    await page.route('**/api/commissions/*/work', async (route) => {
        if (route.request().method() === 'GET') await held;
        const { 'x-refresh': _, ...headers } = route.request().headers();
        await route.fallback({ headers });
    });
    await work.getByRole('button', { name: 'Enregistrer le travail' }).click();
    await expect(work).toBeHidden();
    await expect(page.getByRole('button', { name: 'Planifier le travail' })).toBeFocused();
    reload();
    await expect(page.getByRole('button', { name: "Modifier le travail" })).toBeFocused();
    await closeToast(page, `Travail de « ${title} » enregistré.`);
    await expect(page.getByRole('main').getByText('3 jours estimés, 4 jours prévus')).toBeVisible();
    await expectCleanLayout(page, new URL(page.url()).pathname);
    const commissionUrl = page.url();

    await page.goto('/planning');
    const agenda = page.getByRole('region', { name: 'À faire' });
    await expect(agenda.getByRole('link', { name: title })).toBeVisible();
    await expect(agenda.getByRole('listitem').filter({ hasText: title })).toContainText('Commande');
    await expectCleanLayout(page, '/planning');

    await page.goto(commissionUrl);
    await page.getByRole('checkbox', { name: 'Travail terminé' }).click();
    await expect(page.getByRole('checkbox', { name: 'Travail terminé' })).toBeChecked();
    const { promise: removal, resolve: remove } = Promise.withResolvers<void>();
    await page.route('**/api/commissions/*/work', async (route) => {
        if (route.request().method() === 'DELETE') await removal;
        await route.fallback();
    });
    await page.getByRole('button', { name: 'Retirer du planning' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Retirer du planning' }).click();
    await expect(page.getByRole('alertdialog')).toBeHidden();
    remove();
    await closeToast(page, `Travail de « ${title} » retiré du planning.`);
    await expect(page.getByRole('button', { name: 'Planifier le travail' })).toBeVisible();
});
