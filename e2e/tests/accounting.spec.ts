import { present } from './support/json.ts';
import { test, expect } from './support/test.ts';
import { createEvent, createPaidCommission, createProduct, placeOrder } from './support/api.ts';
import { expectCleanLayout } from './support/layout.ts';
import { closeToast } from './support/toast.ts';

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

    const response = await page.request.get(present(href, 'the link of the export'), { headers: { 'Accept-Language': 'fr-FR' } });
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

test('choosing a pending period with the keyboard keeps the focus in the URSSAF section', async ({ page, request }) => {
    const year = new Date().getFullYear() - 1;
    const product = await createProduct(request);
    await createEvent(request, { startDate: `${year}-02-10` });
    await placeOrder(request, `${year}-02-10T10:00`, [{ product }]);
    await page.goto('/accounting');
    const urssaf = page.getByRole('region', { name: 'Déclarations URSSAF' });

    await urssaf.getByRole('status').getByRole('button').nth(1).press('Enter');

    await expect(urssaf.getByRole('status').locator(':focus')).toBeVisible();
});
