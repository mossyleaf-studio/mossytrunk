import { test, expect } from './support/test.js';
import { createPaidCommission } from './support/api.js';
import { expectCleanLayout } from './support/layout.js';
import { closeToast } from './support/toast.js';

test('switch URSSAF periodicity and download the orders of a period as CSV', async ({ page }) => {
    await page.goto('/accounting');
    await expect(page.getByRole('heading', { name: 'Déclarations URSSAF' })).toBeVisible();

    await page.getByRole('button', { name: 'Chaque trimestre' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Vous déclarez désormais chaque trimestre.');
    await expect(page.getByRole('list', { name: "Périodes de l'année" }).getByRole('button')).toHaveCount(4);

    await page.getByRole('button', { name: 'Chaque mois' }).click();
    await expect(page.getByRole('list', { name: "Périodes de l'année" }).getByRole('button')).toHaveCount(12);

    await page.getByRole('button', { name: 'Trimestre dernier' }).click();
    const download = page.getByRole('link', { name: 'Télécharger le CSV' });
    const href = await download.getAttribute('href');
    expect(href).toMatch(/^\/api\/accounting\/orders\.csv\?from=\d{4}-\d{2}-01&to=\d{4}-\d{2}-\d{2}$/);

    const response = await page.request.get(href, { headers: { 'Accept-Language': 'fr-FR' } });
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('text/csv');
    expect(await response.text()).toContain('Référence;Réf. externes;Date;Heure;Source;Événement');
});

test('declare last year’s commissions apart from the sales of goods, then withdraw', async ({ page }) => {
    const year = new Date().getFullYear() - 1;
    await page.goto('/accounting');
    await expect(page.getByRole('heading', { name: 'Déclarations URSSAF' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Artiste-auteur' })).toHaveCount(0);

    const commission = await createPaidCommission(page.request, { price: 45000, paidOn: `${year}-12-31` });
    await page.goto('/accounting');

    const slip = page.getByRole('region', { name: `Déclaration artiste-auteur ${year}` });
    await expect(slip).toContainText('Recettes encaissées');
    await expect(slip).toContainText('450,00 €');
    await expect(slip.getByRole('link', { name: commission.title })).toHaveAttribute('href', `/commissions/${commission.id}`);
    await expectCleanLayout(page, '/accounting');

    await slip.getByRole('button', { name: "Marquer l'année comme déclarée" }).click();
    await closeToast(page, `Déclaration artiste-auteur ${year} marquée comme déclarée.`);
    await expect(slip).toContainText('Déclarée le');

    await slip.getByRole('button', { name: 'Annuler la déclaration' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler la déclaration' }).click();
    await closeToast(page, `Déclaration artiste-auteur ${year} annulée.`);
    await expect(slip.getByRole('button', { name: "Marquer l'année comme déclarée" })).toBeVisible();
});
