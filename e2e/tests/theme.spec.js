import { test, expect } from './support/test.js';

test('the user picks a theme or their own colours, and keeps them', async ({ page }) => {
    await page.goto('/settings');
    const html = page.locator('html');

    await page.getByRole('radio', { name: 'Nuit' }).click();
    await expect(page.getByTestId('toast').getByText('Apparence enregistrée.')).toBeVisible();
    await page.reload();
    await expect(html).toHaveAttribute('style', /--theme-background: #1d201b; --theme-accent: #93bb6c; color-scheme: dark/);
    await expect(page.getByRole('radio', { name: 'Nuit' })).toHaveAttribute('aria-checked', 'true');

    await page.getByRole('button', { name: 'Accent' }).click();
    const hex = page.getByLabel('Code hexadécimal');
    await hex.fill('#b0532c');
    await hex.press('Enter');
    const saved = page.waitForResponse((response) => response.url().endsWith('/api/me/theme') && response.request().method() === 'PUT');
    await page.keyboard.press('Escape');
    await saved;
    await expect(page.getByRole('radio', { name: 'Nuit' })).toHaveAttribute('aria-checked', 'false');
    await page.reload();
    await expect(html).toHaveAttribute('style', /--theme-background: #1d201b; --theme-accent: #b0532c/);

    await page.getByRole('radio', { name: 'Mousse' }).click();
    await expect(page.getByTestId('toast').getByText('Apparence enregistrée.')).toBeVisible();
    await page.reload();
    await expect(html).toHaveAttribute('style', /--theme-background: #f5f5f3; --theme-accent: #5b7f3a; color-scheme: light/);
});

test('a saved theme holds after Back, and a preview left behind does not', async ({ page }) => {
    const html = page.locator('html');
    const saved = /--theme-background: #1d201b; --theme-accent: #93bb6c; color-scheme: dark/;
    await page.goto('/products');
    await page.getByRole('link', { name: 'Paramètres' }).click();

    await page.getByRole('radio', { name: 'Nuit' }).click();
    await expect(page.getByTestId('toast').getByText('Apparence enregistrée.')).toBeVisible();
    await page.goBack();
    await expect(page.getByRole('heading', { level: 1, name: 'Produits' })).toBeVisible();
    await expect(html).toHaveAttribute('style', saved);

    await page.goForward();
    await page.getByRole('button', { name: 'Accent' }).click();
    const hex = page.getByLabel('Code hexadécimal');
    await hex.fill('#b0532c');
    await hex.press('Enter');
    await expect(html).toHaveAttribute('style', /--theme-accent: #b0532c/);
    await page.goBack();
    await expect(page.getByRole('heading', { level: 1, name: 'Produits' })).toBeVisible();
    await expect(html).toHaveAttribute('style', saved);

    await page.goForward();
    await expect(page.getByRole('button', { name: 'Accent' })).toContainText('#93BB6C');
});
