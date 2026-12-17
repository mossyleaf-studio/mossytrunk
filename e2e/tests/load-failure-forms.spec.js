import { test, expect } from './support/test.js';
import { createEvent, createProduct } from './support/api.js';
import { unique } from './support/unique.js';
import { withoutPreload } from './support/preload.js';

const failure = { status: 500, json: { detail: 'Base indisponible' } };

async function failThenRetry(page, scope, api) {
    await expect(scope.getByRole('alert')).toContainText('Base indisponible');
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
    const { id } = await response.json();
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
    await page.route('**/api/products', (route) => route.fulfill(failure));
    await page.goto('/orders');

    await page.getByRole('button', { name: 'Nouvelle commande' }).click();

    const failureNotice = page.getByRole('dialog').getByRole('alert').filter({ hasText: 'Base indisponible' });
    await expect(failureNotice).toBeVisible();
    await page.unroute('**/api/products');
    await failureNotice.getByRole('button', { name: 'Réessayer' }).click();
    await expect(failureNotice).toHaveCount(0);
});

test('the discount rule form says so and offers a retry when its products fail to load', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/products', (route) => route.fulfill(failure));
    await page.goto('/discounts');

    await page.getByRole('button', { name: 'Nouvelle remise' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/products');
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
    const { id } = await response.json();
    await withoutPreload(page);
    await page.route('**/api/events', (route) => route.fulfill(failure));
    await page.goto(`/designs/${id}`);

    await page.getByRole('button', { name: 'Planifier la sortie' }).click();

    await failThenRetry(page, page.getByRole('dialog'), '**/api/events');
});

test('the connected services card says so and offers a retry when the products fail to load', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/products', (route) => route.fulfill(failure));
    await page.goto('/settings');

    await failThenRetry(page, page.getByRole('main'), '**/api/products');
});

test('a product whose stock history fails to load says so and offers a retry', async ({ page, request }) => {
    const product = await createProduct(request);
    await withoutPreload(page);
    await page.route('**/api/products/*/stock', (route) => route.fulfill(failure));

    await page.goto(`/products/${product.id}`);

    await failThenRetry(page, page.getByRole('main'), '**/api/products/*/stock');
});

for (const [name, path, api] of [
    ['orders', '/orders', '**/api/sales-channels'],
    ['products', '/products', '**/api/sales-channels'],
    ['supplier orders', '/supplier-orders', '**/api/suppliers'],
]) {
    test(`the ${name} page says so and offers a retry when a secondary list fails to load`, async ({ page }) => {
        await withoutPreload(page);
        await page.route(api, (route) => route.fulfill(failure));

        await page.goto(path);

        await failThenRetry(page, page.getByRole('main'), api);
    });
}

test('a secondary list that is not found still offers a retry', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/suppliers', (route) => route.fulfill({ status: 404, json: { detail: 'Introuvable' } }));

    await page.goto('/supplier-orders');

    await expect(page.getByRole('alert')).toContainText('introuvable');
    await expect(page.getByRole('alert').getByRole('button', { name: 'Réessayer' })).toBeVisible();
});

test('a failed channels load does not claim there is no channel', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/sales-channels', (route) => route.fulfill(failure));

    await page.goto('/channels');

    await expect(page.getByRole('alert')).toContainText('Base indisponible');
    await expect(page.getByText('Aucun canal.')).toHaveCount(0);
});

test('a failed order check load does not claim there is no order', async ({ page, request }) => {
    const event = await createEvent(request);
    await withoutPreload(page);
    await page.route('**/api/events/*/orders-to-check', (route) => route.fulfill(failure));

    await page.goto(`/events/${event.id}/check`);

    await expect(page.getByRole('alert')).toContainText('Base indisponible');
    await expect(page.getByText('Aucune commande pour cet événement.')).toHaveCount(0);
    await expect(page.getByRole('link', { name: "Arrêter pour l'instant" })).toHaveCount(0);
});

test('a failed stock sheet load does not show an empty count table', async ({ page, request }) => {
    const event = await createEvent(request);
    await withoutPreload(page);
    await page.route('**/api/events/*/stock-sheet', (route) => route.fulfill(failure));

    await page.goto(`/events/${event.id}/stock-check`);

    await expect(page.getByRole('alert')).toContainText('Base indisponible');
    await expect(page.getByRole('searchbox')).toHaveCount(0);
});

test('a failed reference formats load does not show an empty formats card', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/references/formats', (route) => route.fulfill(failure));

    await page.goto('/settings');

    await expect(page.getByRole('alert')).toContainText('Base indisponible');
    await expect(page.getByRole('heading', { name: 'Références' })).toHaveCount(0);
});
