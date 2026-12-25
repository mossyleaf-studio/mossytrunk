import { hasId, readJson } from './support/json.ts';
import { test, expect } from './support/test.ts';
import { fillDate } from './support/date.ts';
import { closeToast } from './support/toast.ts';
import { unique } from './support/unique.ts';

const template = '../src/Commission/Infrastructure/Document/example.fr.docx';

test('a commission gets its invoice from the template, then a replacement', async ({ page }) => {
    const customer = unique('Camille');
    const title = unique('Portrait');
    const json = async (url: string, data: Record<string, unknown>) => readJson(await page.request.post(url, { data }), hasId);
    await page.goto('/commissions');
    const { id: customerId } = await json('/api/customers', { kind: 'private', name: customer, address: { street: '3 place Haute', postcode: '59000', city: 'Lille' } });
    const { id } = await json('/api/commissions', { customerId, title, date: '2026-03-02', lines: [{ name: 'Portrait', quantity: 1, unitPrice: 4500 }] });

    await page.goto(`/commissions/${id}`);
    await page.getByRole('button', { name: 'Générer la facture' }).click();
    const invoice = page.getByRole('dialog', { name: 'Générer la facture' });
    await invoice.getByRole('button', { name: 'Générer la facture' }).click();
    await expect(invoice.getByText('Votre nom manque : renseignez-le dans Paramètres › Devis et factures.')).toBeVisible();

    await page.goto('/settings');
    await page.getByLabel('Fichier Word de la facture').setInputFiles(template);
    const preview = page.getByRole('dialog', { name: 'Aperçu avec des données d’exemple' });
    await expect(preview.getByRole('link', { name: 'Télécharger l’aperçu' })).toBeVisible();
    await preview.getByRole('button', { name: 'Fermer' }).click();
    await closeToast(page, 'Modèle de facture enregistré.');
    await page.getByLabel('Avec « EI »').fill('Lou Martin EI');
    await page.getByLabel('Adresse', { exact: true }).fill('1 rue des Arts, 59000 Lille');
    await page.getByLabel('SIRET').fill('123 456 789 00012');
    await page.getByLabel('Mention de TVA').fill('TVA non applicable');
    await page.getByLabel('Conditions de paiement').fill('Virement');
    await page.getByLabel('Premier numéro de facture').fill('7');
    await page.getByRole('button', { name: 'Enregistrer les coordonnées' }).click();
    await closeToast(page, 'Coordonnées enregistrées.');

    await page.goto(`/commissions/${id}`);
    await page.getByRole('button', { name: 'Générer la facture' }).click();
    await fillDate(invoice.getByRole('group', { name: 'Date de la facture' }).first(), '2026-03-13');
    await invoice.getByRole('button', { name: 'Générer la facture' }).click();
    await closeToast(page, 'Facture générée.');
    const row = page.getByRole('listitem').filter({ hasText: 'Facture n° 0007' });
    await expect(row.getByText('13 mars 2026')).toBeVisible();
    await expect(row.getByRole('button', { name: 'Remplacer la facture émise' })).toBeVisible();
    await expect(row.getByRole('link', { name: 'Télécharger la facture n° 0007' })).toBeVisible();
    await expect(row.getByRole('button', { name: 'Joindre une facture' })).toHaveCount(0);

    await row.getByRole('button', { name: 'Régénérer la facture n° 0007' }).click();
    const regeneration = page.getByRole('dialog', { name: 'Régénérer la facture n° 0007' });
    await expect(regeneration.getByRole('group', { name: 'Date de la facture' }).first()).toContainText('13');
    await fillDate(regeneration.getByRole('group', { name: 'Date de la facture' }).first(), '2026-03-14');
    await regeneration.getByRole('button', { name: 'Régénérer la facture n° 0007' }).click();
    await closeToast(page, 'Facture n° 0007 régénérée.');
    await expect(row.getByText('14 mars 2026')).toBeVisible();

    await page.getByRole('button', { name: 'Générer le devis' }).click();
    const quote = page.getByRole('dialog', { name: 'Générer le devis' });
    await fillDate(quote.getByRole('group', { name: 'Date du devis' }).first(), '2026-03-12');
    await quote.getByRole('button', { name: 'Générer le devis' }).click();
    await expect(quote.getByText('Aucun modèle de devis : ajoutez-en un dans Paramètres › Devis et factures.')).toBeVisible();
    await quote.getByRole('button', { name: 'Annuler' }).click();
    await page.getByRole('button', { name: 'Remplacer la facture émise' }).click();
    await page.getByRole('dialog', { name: 'Remplacer la facture émise' }).getByRole('button', { name: 'Remplacer la facture émise' }).click();
    await closeToast(page, 'Facture générée.');

    await expect(page.getByText('remplace la n° 0007')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Supprimer', exact: true })).toHaveCount(0);
    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Télécharger la facture n° 0007' }).click();
    expect((await download).suggestedFilename()).toMatch(/^facture-0007-/);

    await page.goto('/settings');
    await page.getByLabel('Fichier Word du devis').setInputFiles(template);
    await expect(preview.getByRole('link', { name: 'Télécharger l’aperçu' })).toBeVisible();
    await preview.getByRole('button', { name: 'Fermer' }).click();
    await closeToast(page, 'Modèle de devis enregistré.');
    await page.goto(`/commissions/${id}`);
    await page.getByRole('button', { name: 'Générer le devis' }).click();
    await fillDate(quote.getByRole('group', { name: 'Date du devis' }).first(), '2026-03-12');
    await quote.getByRole('button', { name: 'Générer le devis' }).click();
    await closeToast(page, 'Devis généré.');
    const quoteRow = page.getByRole('listitem').filter({ hasText: 'Devis n° 0001' });
    await expect(quoteRow.getByText('12 mars 2026')).toBeVisible();
    await expect(quoteRow.getByText('PDF joint')).toHaveCount(0);
    await page.reload();
    await expect(quoteRow.getByText('12 mars 2026')).toBeVisible();
    await quoteRow.getByRole('button', { name: 'Supprimer le devis' }).click();
    await expect(page.getByRole('alertdialog').getByText('son numéro pourra être donné à un autre devis')).toBeVisible();
});
