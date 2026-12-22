export default async ({ page, shot, widths }) => {
    page.setDefaultTimeout(30000);
    const toast = async (pattern) => {
        const message = page.getByTestId('toast').filter({ hasText: pattern }).last();
        await message.waitFor();
        console.log(`toast: ${(await message.textContent()).trim()}`);
    };

    await page.goto('/commissions');
    await page.getByRole('cell', { name: 'Camille Roux' }).first().waitFor();
    await widths('commissions-list');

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

    await page.getByRole('button', { name: 'Nouvelle commission' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commission' });
    await form.getByRole('combobox', { name: 'Client' }).click();
    await page.getByRole('option', { name: 'Verify Atelier', exact: true }).click();
    await form.getByLabel('Intitulé').fill('Verify fresque pour la devanture de la boutique du centre ville');
    await form.getByLabel('Désignation').fill('Fresque peinte à la main sur la devanture, deux couches et vernis');
    await form.getByRole('spinbutton', { name: 'Prix unitaire' }).pressSequentially('1250');
    await form.getByRole('button', { name: 'Ajouter une ligne' }).click();
    await form.getByLabel('Désignation').nth(1).fill('Croquis');
    await widths('commission-new');
    await form.getByRole('spinbutton', { name: 'Prix unitaire' }).nth(1).pressSequentially('0');
    await form.getByRole('button', { name: 'Ajouter la commission' }).click();
    await toast(/Commission « Verify fresque.* » ajoutée\./);

    await page.getByRole('link', { name: /^Verify fresque/ }).click();
    await page.getByRole('button', { name: 'Marquer comme payée' }).waitFor();
    await widths('commission-detail');

    const pdf = (body) => ({ name: 'scan.pdf', mimeType: 'application/pdf', buffer: Buffer.from(`%PDF-1.7 ${body}`) });
    const quote = page.getByLabel('Fichier PDF du devis');
    await quote.setInputFiles({ name: 'scan.pdf', mimeType: 'application/pdf', buffer: Buffer.from('not a pdf') });
    await toast(/Seul un fichier PDF peut être joint\./);
    await quote.setInputFiles(pdf('first'));
    await toast(/Devis joint\./);
    await page.getByLabel('Fichier PDF de la facture').setInputFiles(pdf('invoice'));
    await toast(/Facture jointe\./);
    await widths('commission-documents');
    await page.getByRole('button', { name: 'Remplacer le devis' }).click();
    await shot('commission-document-replace');
    const chooser = page.waitForEvent('filechooser');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Remplacer le devis' }).click();
    await (await chooser).setFiles(pdf('second'));
    await toast(/Devis remplacé\./);
    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Télécharger le devis' }).click();
    console.log(`download: ${(await download).suggestedFilename()}`);
    await page.getByRole('button', { name: 'Supprimer le devis' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le devis' }).click();
    await toast(/Devis supprimé\./);
    await page.getByRole('button', { name: 'Marquer comme payée' }).click();
    const payment = page.getByRole('dialog', { name: 'Marquer comme payée' });
    await widths('commission-payment');
    const segments = payment.getByRole('group', { name: 'Jour du paiement' }).first().getByRole('spinbutton');
    for (const [index, value] of [[2, '2025'], [1, '12'], [0, '31']]) {
        await segments.nth(index).click();
        await segments.nth(index).pressSequentially(value);
    }
    await payment.getByRole('button', { name: 'Marquer comme payée' }).click();
    await toast(/marquée payée\./);
    await widths('commission-paid');
    const commissionUrl = page.url();

    await page.goto('/commissions');
    await page.getByRole('button', { name: 'Supprimer Verify Atelier' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le client' }).click();
    await toast(/Ce client a des commissions/);

    await page.goto(commissionUrl);
    await page.getByRole('button', { name: 'Annuler le paiement' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler le paiement' }).click();
    await toast(/Paiement de .* annulé\./);
    await page.getByRole('button', { name: 'Supprimer', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer la commission' }).click();
    await toast(/Commission « Verify fresque.* » supprimée\./);

    await page.getByRole('button', { name: 'Supprimer Verify Atelier' }).click();
    await shot('customer-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le client' }).click();
    await toast(/Client « Verify Atelier » supprimé\./);
};
