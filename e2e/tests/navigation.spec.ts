import { test, expect } from './support/test.ts';

declare global {
    interface Window {
        __sameDocument?: boolean;
        __titles?: Set<string>;
    }
}

test('navigating between pages does not reload the document (Turbo Drive)', async ({ page }) => {
    await page.goto('/orders');
    await page.evaluate(() => { window.__sameDocument = true; });

    const nav = page.getByRole('navigation', { name: 'Navigation principale' });
    await nav.getByRole('link', { name: 'Produits', exact: true }).click();
    await expect(page).toHaveURL(/\/products$/);
    await expect(page.locator('.progress-bar--visible')).toHaveCount(0);
    await expect(page.getByRole('heading', { level: 1, name: 'Produits' })).toBeVisible();
    await expect(nav.getByRole('link', { name: 'Produits', exact: true })).toHaveAttribute('aria-current', 'page');

    await page.goBack();
    await expect(page.getByRole('heading', { level: 1, name: 'Commandes' })).toBeVisible();
    expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});

test('the page stays on screen until the code of the next one has arrived', async ({ page }) => {
    await page.route('**/*.js', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 400));
        await route.continue();
    });
    await page.goto('/orders');
    await expect(page.getByRole('heading', { level: 1, name: 'Commandes' })).toBeVisible();
    await page.evaluate(() => {
        window.__titles = new Set();
        const look = () => {
            window.__titles?.add(document.querySelector('h1')?.textContent?.trim() ?? 'blank page');
            requestAnimationFrame(look);
        };
        look();
    });

    await page.getByRole('navigation', { name: 'Navigation principale' }).getByRole('link', { name: 'Produits', exact: true }).click();
    await expect(page.locator('.progress-bar--visible')).toHaveCount(1);
    await expect(page.getByRole('heading', { level: 1, name: 'Produits' })).toBeVisible();

    expect(await page.evaluate(() => [...(window.__titles ?? [])])).toEqual(['Commandes', 'Produits']);
});

test('custom work has its own menu group', async ({ page }) => {
    await page.goto('/customers');

    const nav = page.getByRole('navigation', { name: 'Navigation principale' });
    await expect(nav.getByRole('list', { name: 'Sur mesure' }).getByRole('link')).toHaveText(['Commissions', 'Clients']);
    await expect(nav.getByRole('list', { name: 'Ventes' }).getByRole('link')).toHaveText(['Commandes', 'Marchés & salons', 'Remises', 'Canaux de vente']);
    await expect(nav.getByRole('link', { name: 'Clients', exact: true })).toHaveAttribute('aria-current', 'page');
});
