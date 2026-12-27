import { hasId, readJson } from './support/json.ts';
import type { Locator } from '@playwright/test';
import type { Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { createEvent, createProduct } from './support/api.ts';
import { unique } from './support/unique.ts';
import { withoutPreload } from './support/preload.ts';

const failure = { status: 500, json: { detail: 'Base indisponible' } };

async function failThenRetry(page: Page, scope: Locator, api: string) {
    await expect(scope.getByRole('alert')).toContainText('Une erreur est survenue.');
    await page.unroute(api);
    await scope.getByRole('button', { name: 'Réessayer' }).click();
    await expect(scope.getByRole('alert')).toHaveCount(0);
}

test('a restock form whose suppliers fail to load says so and offers a retry', async ({ page, request }) => {
    const event = await createEvent(request);
    await withoutPreload(page);
    await page.goto(`/events/${event.id}`);
    await page.route('**/api/suppliers', (route) => route.fulfill(failure));

    await page.getByRole('button', { name: 'Préparer un réassort' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/suppliers');
});

test('a release form whose default steps fail to load says so and offers a retry', async ({ page, request }) => {
    const response = await request.post('/api/designs', { data: { name: unique('Renard'), collectionId: null, notes: '' } });
    const { id } = await readJson(response, hasId);
    await withoutPreload(page);
    await page.goto(`/designs/${id}`);
    await page.route('**/api/planning-settings', (route) => route.fulfill(failure));

    await page.getByRole('button', { name: 'Planifier la sortie' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/planning-settings');
});

test('an event form whose workspace margin fails to load says so and offers a retry', async ({ page }) => {
    await withoutPreload(page);
    await page.goto('/events');
    await page.route('**/api/planning-settings', (route) => route.fulfill(failure));

    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/planning-settings');
});

test('the order drawer says so and offers a retry when its products fail to load', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/products/choices', (route) => route.fulfill(failure));
    await page.goto('/orders');

    await page.getByRole('button', { name: 'Nouvelle commande' }).click();

    const failureNotice = page.getByRole('dialog').getByRole('alert').filter({ hasText: 'Une erreur est survenue.' });
    await expect(failureNotice).toBeVisible();
    await page.unroute('**/api/products/choices');
    await failureNotice.getByRole('button', { name: 'Réessayer' }).click();
    await expect(failureNotice).toHaveCount(0);
});

test('the discount rule form says so and offers a retry when its products fail to load', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/products/choices', (route) => route.fulfill(failure));
    await page.goto('/discounts');

    await page.getByRole('button', { name: 'Nouvelle remise' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/products/choices');
});

test('a restock form whose events fail to load says so and offers a retry', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/events', (route) => route.fulfill(failure));
    await page.goto('/planning');

    await page.getByRole('button', { name: 'Préparer un réassort' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/events');
});

test('a release form whose events fail to load says so and offers a retry', async ({ page, request }) => {
    const response = await request.post('/api/designs', { data: { name: unique('Renard'), collectionId: null, notes: '' } });
    const { id } = await readJson(response, hasId);
    await withoutPreload(page);
    await page.route('**/api/events', (route) => route.fulfill(failure));
    await page.goto(`/designs/${id}`);

    await page.getByRole('button', { name: 'Planifier la sortie' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/events');
});

test('the connected services card says so and offers a retry when the products fail to load', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/products/choices', (route) => route.fulfill(failure));
    await page.goto('/settings');

    await failThenRetry(page, page.getByRole('main'), '**/api/products/choices');
});

test('a product whose stock history fails to load says so and offers a retry', async ({ page, request }) => {
    const product = await createProduct(request, { buyingPrice: 100 });
    await withoutPreload(page);
    await page.route('**/api/products/*/stock', (route) => route.fulfill(failure));
    await page.goto(`/products/${product.id}`);

    await page.getByRole('button', { name: /^Détail du stock — / }).click();

    const stock = page.getByRole('dialog', { name: `Stock de ${product.displayName}` });
    await failThenRetry(page, stock, '**/api/products/*/stock');
    await expect(stock).toContainText('100 en réserve');
});

for (const [name, path, api] of [
    ['orders', '/orders', '**/api/sales-channels'],
    ['products', '/products', '**/api/sales-channels'],
    ['supplier orders', '/supplier-orders', '**/api/suppliers'],
] satisfies [string, string, string][]) {
    test(`the ${name} page says so and offers a retry when a secondary list fails to load`, async ({ page }) => {
        await withoutPreload(page);
        await page.route(api, (route) => route.fulfill(failure));

        await page.goto(path);

        await failThenRetry(page, page.getByRole('main'), api);
    });
}
