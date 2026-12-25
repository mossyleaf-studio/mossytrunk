import { present } from './support/json.ts';
import type { Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { rowAction } from './support/rowActions.ts';
import { createEvent, createProduct } from './support/api.ts';

const heading = (page: Page) => page.locator('.app-layout__heading');

for (const [path, summary, full] of [
    ['/discounts', /Appliquées automatiquement pendant leur période/, /plusieurs remises peuvent se cumuler/],
    ['/channels', /Chaque canal a ses prix et ses commandes\./, /Un canal de marché n'a que des commandes/],
] satisfies [string, RegExp, RegExp][]) {
    test(`${path} keeps a one-line subtitle and reveals its explanation on demand`, async ({ page }) => {
        await page.goto(path);
        const toggle = heading(page).getByRole('button', { name: 'Comment ça marche ?' });
        await expect(heading(page)).toContainText(summary);
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(heading(page).getByText(full)).toHaveCount(0);

        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(heading(page).getByText(full)).toBeVisible();
    });
}

test('the order check page has its subtitle and a keyboard-operable help toggle', async ({ page, request }) => {
    const event = await createEvent(request);
    await page.goto(`/events/${event.id}/check`);
    const toggle = heading(page).getByRole('button', { name: 'Comment ça marche ?' });
    await expect(heading(page)).toContainText('Cochez chaque commande quand elle est bonne');
    await toggle.focus();
    await page.keyboard.press('Enter');
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(heading(page).getByText(/Vous pouvez vous arrêter quand vous voulez/)).toBeVisible();
});

test('an event header holds one primary, a Plus menu used with the keyboard and the meta line', async ({ page, request }) => {
    const event = await createEvent(request);
    await page.goto(`/events/${event.id}`);

    const header = heading(page);
    await expect(header.getByRole('button', { name: 'Ajouter une dépense' })).toBeVisible();
    await expect(header.getByRole('button', { name: 'Modifier' })).toBeVisible();
    await expect(header.getByRole('link', { name: "Faire l'inventaire" })).toBeVisible();

    const more = header.getByRole('button', { name: 'Plus', exact: true });
    await more.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('menuitem', { name: 'Vérifier les commandes' })).toHaveAttribute('href', `/events/${event.id}/check`);
    await expect(page.getByRole('menuitem', { name: 'Ajouter un don' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('menu')).toHaveCount(0);
    await expect(more).toBeFocused();
});

test('a success toast leaves by itself, an error toast stays', async ({ page, request }) => {
    const product = await createProduct(request);
    const reason = 'Ce produit ne peut pas être archivé.';
    await page.clock.install();
    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await page.route(`**/api/products/${product.id}/archive`, (route) => route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ detail: reason }) }));
    await rowAction(page, product.displayName, 'Archiver');

    const error = page.getByTestId('toast').filter({ hasText: reason });
    await expect(error.locator('.toast__icon')).toBeVisible();
    expect(present(await error.boundingBox(), 'the box of the error').width).toBeLessThanOrEqual(320);
    await page.clock.fastForward(10_000);
    await expect(error).toBeVisible();

    await error.getByRole('button', { name: 'Fermer' }).click();
    await expect(error).toHaveCount(0);

    await page.unroute(`**/api/products/${product.id}/archive`);
    await rowAction(page, product.displayName, 'Archiver');
    const success = page.getByTestId('toast').filter({ hasText: 'archivé' });
    await expect(success).toBeVisible();
    await page.clock.fastForward(10_000);
    await expect(success).toHaveCount(0);
});
