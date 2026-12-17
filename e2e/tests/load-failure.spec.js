import { test, expect } from './support/test.js';
import { choose } from './support/select.js';
import { createEvent } from './support/api.js';

async function withoutPreload(page) {
    await page.addInitScript(() => {
        new MutationObserver(() => document.getElementById('app-preload')?.remove())
            .observe(document, { childList: true, subtree: true });
    });
}

test('a failed orders load says so and offers a retry, instead of an empty list', async ({ page, request }) => {
    const event = await createEvent(request);
    await page.goto('/orders');
    await page.route('**/api/orders?*', (route) => route.fulfill({ status: 500, json: { detail: 'Base indisponible' } }));

    await choose(page, page.getByRole('combobox', { name: 'Événement' }), event.name);

    await expect(page.getByRole('alert')).toContainText('Impossible de charger la liste');
    await expect(page.getByRole('alert')).toContainText('Base indisponible');
    await expect(page.getByText('Aucune commande.')).toHaveCount(0);

    await page.unroute('**/api/orders?*');
    await page.getByRole('button', { name: 'Réessayer' }).click();

    await expect(page.getByRole('alert')).toHaveCount(0);
    await expect(page.getByText('Aucune commande.')).toBeVisible();
});

test('a failed events load says so and offers a retry, instead of an empty list', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/events', (route) => route.fulfill({ status: 500, json: { detail: 'Base indisponible' } }));

    await page.goto('/events');

    await expect(page.getByRole('alert')).toContainText('Base indisponible');
    await expect(page.getByText('Aucun événement à venir.')).toHaveCount(0);

    await page.unroute('**/api/events');
    await page.getByRole('button', { name: 'Réessayer' }).click();

    await expect(page.getByRole('alert')).toHaveCount(0);
    await expect(page.getByText('Aucun événement à venir.')).toBeVisible();
});

test('a failed discount rules load says so and offers a retry, instead of an empty list', async ({ page }) => {
    await withoutPreload(page);
    await page.route('**/api/discount-rules', (route) => route.fulfill({ status: 500, json: { detail: 'Base indisponible' } }));

    await page.goto('/discounts');

    await expect(page.getByRole('alert')).toContainText('Base indisponible');

    await page.unroute('**/api/discount-rules');
    await page.getByRole('button', { name: 'Réessayer' }).click();

    await expect(page.getByRole('alert')).toHaveCount(0);
});
