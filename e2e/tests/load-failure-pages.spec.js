import { test, expect } from './support/test.js';
import { withoutPreload } from './support/preload.js';

const failure = { status: 500, json: { detail: 'Base indisponible' } };
const missing = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

const pages = [
    ['products', '/products', '**/api/products'],
    ['supplier orders', '/supplier-orders', '**/api/supplier-orders'],
    ['dashboard', '/dashboard', '**/api/dashboard*'],
    ['planning', '/planning', '**/api/planning'],
    ['accounting', '/accounting', '**/api/accounting/urssaf*'],
    ['designs', '/designs', '**/api/designs'],
    ['channels', '/channels', '**/api/sales-channels'],
    ['product reports', '/reports/products', '**/api/reports/products?*'],
    ['settings', '/settings', '**/api/references/formats'],
    ['changelog', '/settings/changelog', '**/api/changelog'],
];

const details = [
    ['order', `/orders/${missing}`, `**/api/orders/${missing}`, 'Commandes', '/orders'],
    ['product', `/products/${missing}`, `**/api/products/${missing}`, 'Produits', '/products'],
    ['event', `/events/${missing}`, `**/api/events/${missing}`, 'Marchés & salons', '/events'],
    ['supplier order', `/supplier-orders/${missing}`, `**/api/supplier-orders/${missing}`, 'Commandes fournisseurs', '/supplier-orders'],
    ['design', `/designs/${missing}`, `**/api/designs/${missing}`, 'Créations', '/designs'],
    ['channel', `/channels/${missing}`, `**/api/sales-channels/${missing}`, 'Canaux de vente', '/channels'],
];

const checks = [
    ['order check', `/events/${missing}/check`, `**/api/events/${missing}/orders-to-check`],
    ['stock check', `/events/${missing}/stock-check`, `**/api/events/${missing}/stock-sheet`],
];

for (const [name, path, api] of pages) {
    test(`a failed ${name} load says so and offers a retry`, async ({ page }) => {
        await withoutPreload(page);
        await page.route(api, (route) => route.fulfill(failure));

        await page.goto(path);

        await expect(page.getByRole('alert')).toContainText('Base indisponible');

        await page.unroute(api);
        await page.getByRole('button', { name: 'Réessayer' }).click();

        await expect(page.getByRole('alert')).toHaveCount(0);
    });
}

for (const [name, path, api] of [...details.map(([n, p, a]) => [n, p, a]), ...checks]) {
    test(`a failed ${name} load says so and offers a retry`, async ({ page }) => {
        await withoutPreload(page);
        await page.route(api, (route) => route.fulfill(failure));

        await page.goto(path);

        await expect(page.getByRole('alert')).toContainText('Base indisponible');

        await page.unroute(api);
        await page.getByRole('button', { name: 'Réessayer' }).click();

        await expect(page.getByRole('alert')).toContainText('introuvable');
    });
}

for (const [name, path, , back, list] of details) {
    test(`an unknown ${name} says it is not found, with a link back to the list`, async ({ page }) => {
        await withoutPreload(page);

        await page.goto(path);

        const notice = page.getByRole('alert');
        await expect(notice).toContainText('introuvable');
        await expect(notice.getByRole('button', { name: 'Réessayer' })).toHaveCount(0);
        await expect(notice.getByRole('link')).toHaveCount(0);

        await page.getByRole('main').getByRole('link', { name: back }).click();

        await expect(page).toHaveURL(new RegExp(`${list}$`));
    });
}
