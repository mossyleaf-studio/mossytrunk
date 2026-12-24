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
    await page.goto('/customers');
    await page.getByRole('cell', { name: 'Camille Roux' }).first().waitFor();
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

    await page.goto('/commissions');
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

    await page.getByRole('button', { name: 'Planifier le travail' }).click();
    const work = page.getByRole('dialog', { name: 'Travail de la commande' });
    await work.getByRole('spinbutton', { name: 'Jours estimés' }).fill('3');
    await work.getByRole('spinbutton', { name: 'Jours estimés' }).press('Tab');
    await work.getByText('3 jours estimés, 4 jours prévus').waitFor();
    await work.getByRole('heading', { name: 'Ce qui va changer' }).waitFor();
    await widths('commission-work-form');
    await work.getByRole('button', { name: 'Enregistrer le travail' }).click();
    await toast(/Travail de « Verify fresque.* » enregistré\./);
    await widths('commission-work');
    const plannedCommission = page.url();
    await page.goto('/planning');
    await page.getByRole('group', { name: /^Verify fresque/ }).waitFor();
    const later = page.getByRole('button', { name: /^Plus tard/ });
    if ((await later.count()) && (await later.getAttribute('data-state')) === 'closed') await later.click();
    await page.locator('li.agenda-row').filter({ hasText: 'Verify fresque' }).waitFor();
    await widths('planning-commission');
    await page.goto(plannedCommission);
    await page.getByRole('checkbox', { name: 'Travail terminé' }).click();
    await page.getByRole('checkbox', { name: 'Travail terminé', checked: true }).waitFor();
    await page.getByRole('button', { name: 'Retirer du planning' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Retirer du planning' }).click();
    await toast(/Travail de « Verify fresque.* » retiré du planning\./);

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

    await page.goto('/customers');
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

    await page.goto('/customers');

    await page.getByRole('button', { name: 'Supprimer Verify Atelier' }).click();
    await shot('customer-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le client' }).click();
    await toast(/Client « Verify Atelier » supprimé\./);

    await page.goto('/settings');
    await page.getByRole('button', { name: 'Ajouter un modèle de devis' }).waitFor();
    for (const [field, kind] of [['Fichier Word du devis', 'devis'], ['Fichier Word de la facture', 'facture']]) {
        await page.getByLabel(field).setInputFiles('/app/src/Commission/Infrastructure/Document/example.fr.docx');
        await toast(new RegExp(`Modèle de ${kind} enregistré\\.`));
        const preview = page.getByRole('dialog', { name: 'Aperçu avec des données d’exemple' });
        await preview.getByRole('link', { name: 'Télécharger l’aperçu' }).waitFor();
        if (kind === 'facture') await widths('template-preview');
        await preview.getByRole('button', { name: 'Fermer' }).click();
    }
    await page.getByLabel('Avec « EI »').fill('Atelier Mousse, Louise Bernard-Delacroix EI');
    await page.getByLabel('Adresse', { exact: true }).fill('14 rue des Trois Couronnes, bâtiment B\n59800 Lille');
    await page.getByLabel('SIRET').fill('123 456 789 00012');
    await page.getByLabel('Mention de TVA').fill('TVA non applicable, art. L. 223 et s. du code des impositions sur les biens et services (CIBS)');
    await page.getByLabel('Conditions de paiement').fill('Virement. Escompte pour paiement anticipé : néant');
    await page.getByLabel('Taux des pénalités de retard').fill('12 %');
    await page.getByRole('button', { name: 'Enregistrer les coordonnées' }).click();
    await toast(/Coordonnées enregistrées\./);
    await widths('settings-documents');

    await page.goto('/customers');
    await page.getByRole('button', { name: 'Modifier Camille Roux' }).click();
    const camille = page.getByRole('dialog', { name: 'Modifier le client' });
    await camille.getByLabel('Rue').fill('3 place Haute');
    await camille.getByLabel('Code postal').fill('59000');
    await camille.getByLabel('Ville').fill('Lille');
    await camille.getByRole('button', { name: 'Enregistrer le client' }).click();
    await toast(/Client « Camille Roux » modifié\./);
    await page.goto('/commissions');
    await page.getByRole('link', { name: 'Portrait de famille' }).click();
    const dated = async (name, label, shotName) => {
        await page.getByRole('button', { name }).click();
        await page.getByRole('dialog', { name }).getByRole('group', { name: label }).first().waitFor();
        await widths(shotName);
        await page.getByRole('dialog', { name }).getByRole('button', { name }).click();
    };
    await dated('Générer le devis', 'Date du devis', 'quote-date');
    await toast(/Devis généré\./);
    const quoteRow = page.getByRole('listitem').filter({ hasText: 'Devis n° 0001' });
    await quoteRow.getByText(/\d{1,2}(er)? \S+ \d{4}/).waitFor();
    await quoteRow.getByRole('button', { name: 'Supprimer le devis' }).click();
    await shot('quote-delete-confirm');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le devis' }).click();
    await toast(/Devis supprimé\./);
    await dated('Générer le devis', 'Date du devis', 'quote-date-again');
    await toast(/Devis généré\./);
    await quoteRow.waitFor();
    await dated('Générer la facture', 'Date de la facture', 'invoice-date');
    await toast(/Facture générée\./);
    await widths('commission-generated');
    await dated('Régénérer la facture n° 0001', 'Date de la facture', 'invoice-regenerate-date');
    await toast(/Facture n° 0001 régénérée\./);
    await page.getByRole('button', { name: 'Annuler le paiement' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler le paiement' }).click();
    await toast(/Paiement de .* annulé\./);
    await dated('Remplacer la facture émise', 'Date de la facture', 'invoice-replace-date');
    await toast(/Facture générée\./);
    await widths('commission-replaced');
    const invoice = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Télécharger la facture n° 0001' }).click();
    console.log(`download: ${(await invoice).suggestedFilename()}`);
};
