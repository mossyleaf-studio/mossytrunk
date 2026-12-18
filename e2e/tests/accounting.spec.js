import { test, expect } from './support/test.js';

test('switch URSSAF periodicity and download the orders of a period as CSV', async ({ page }) => {
    await page.goto('/accounting');
    await expect(page.getByRole('heading', { name: 'Déclarations URSSAF' })).toBeVisible();

    await page.getByRole('button', { name: 'Chaque trimestre' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Vous déclarez désormais chaque trimestre.');
    const periods = page.getByRole('list', { name: "Périodes de l'année" });
    await expect.poll(() => periods.getByRole('button').count()).toBeLessThanOrEqual(4);

    await page.getByRole('button', { name: 'Chaque mois' }).click();
    await expect(periods.getByRole('button', { name: /^T\d/ })).toHaveCount(0);
    expect(await periods.getByRole('button').count()).toBeLessThanOrEqual(12);

    await page.getByRole('button', { name: 'Trimestre dernier' }).click();
    const download = page.getByRole('link', { name: 'Télécharger le CSV' });
    const href = await download.getAttribute('href');
    expect(href).toMatch(/^\/api\/accounting\/orders\.csv\?from=\d{4}-\d{2}-01&to=\d{4}-\d{2}-\d{2}$/);

    const response = await page.request.get(href, { headers: { 'Accept-Language': 'fr-FR' } });
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('text/csv');
    expect(await response.text()).toContain('Référence;Réf. externes;Date;Heure;Source;Événement');
});

test('the periods sit on top of the declaration they select', async ({ page }) => {
    await page.goto('/accounting');
    const periods = page.getByRole('list', { name: "Périodes de l'année" });
    const slip = page.getByRole('region', { name: /^Déclaration / });
    await expect(slip).toBeVisible();

    const strip = await periods.boundingBox();
    const declaration = await slip.boundingBox();
    expect(strip.y + strip.height).toBeLessThanOrEqual(declaration.y);
    await expect(periods.locator('xpath=ancestor::section[1]').getByRole('region', { name: /^Déclaration / })).toBeVisible();
    await expect(periods.getByRole('listitem').filter({ hasText: '→' }).getByRole('button')).toHaveCount(0);

    const cell = periods.getByRole('button').first();
    const label = (await cell.getAttribute('aria-label')).split(' : ')[0];
    await cell.click();
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await expect(slip.getByRole('heading', { name: label })).toBeVisible();
});

test('the accounting page keeps every action reachable on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/accounting');
    await expect(page.getByRole('region', { name: /^Déclaration / })).toBeVisible();

    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.getByRole('link', { name: 'Télécharger le CSV' }).scrollIntoViewIfNeeded();
    await expect(page.getByRole('link', { name: 'Télécharger le CSV' })).toBeVisible();
});
