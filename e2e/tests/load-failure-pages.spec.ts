import type { Locator } from '@playwright/test';
import type { Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { withoutPreload } from './support/preload.ts';

const failure = { status: 500, json: { detail: 'Base indisponible' } };
const missing = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

type Absent = (page: Page) => Locator[];

const pages: [string, string, string, Absent?][] = [
    ['products', '/products', '**/api/products'],
    ['supplier orders', '/supplier-orders', '**/api/supplier-orders'],
    ['dashboard', '/dashboard', '**/api/dashboard*'],
    ['event calendar', '/events/calendar', '**/api/events/calendar', (page: Page) => [page.getByText('Aucun événement à afficher.'), page.getByText('Rien sur cette période.')]],
    ['planning', '/planning', '**/api/planning'],
    ['accounting', '/accounting', '**/api/accounting/urssaf*'],
    ['designs', '/designs', '**/api/designs'],
    ['channels', '/channels', '**/api/sales-channels', (page: Page) => [page.getByText('Aucun canal.')]],
    ['commissions', '/commissions', '**/api/commissions', (page: Page) => [page.getByText('Aucune commission.')]],
    ['customers', '/customers', '**/api/customers', (page: Page) => [page.getByText('Aucun client.')]],
    ['commission customers', '/commissions', '**/api/customers'],
    ['product reports', '/reports/products', '**/api/reports/products?*'],
    ['settings', '/settings', '**/api/references/formats', (page: Page) => [page.getByRole('heading', { name: 'Références' })]],
    ['changelog', '/settings/changelog', '**/api/changelog'],
];

const details: [string, string, string, string, string][] = [
    ['order', `/orders/${missing}`, `**/api/orders/${missing}`, 'Commandes', '/orders'],
    ['product', `/products/${missing}`, `**/api/products/${missing}`, 'Produits', '/products'],
    ['event', `/events/${missing}`, `**/api/events/${missing}`, 'Marchés & salons', '/events'],
    ['supplier order', `/supplier-orders/${missing}`, `**/api/supplier-orders/${missing}`, 'Commandes fournisseurs', '/supplier-orders'],
    ['design', `/designs/${missing}`, `**/api/designs/${missing}`, 'Créations', '/designs'],
    ['commission', `/commissions/${missing}`, `**/api/commissions/${missing}`, 'Commissions', '/commissions'],
    ['channel', `/channels/${missing}`, `**/api/sales-channels/${missing}`, 'Canaux de vente', '/channels'],
];

const checks: [string, string, string, Absent?][] = [
    ['order check', `/events/${missing}/check`, `**/api/events/${missing}/orders-to-check`, (page: Page) => [page.getByText('Aucune commande pour cet événement.'), page.getByRole('link', { name: "Arrêter pour l'instant" })]],
    ['stock check', `/events/${missing}/stock-check`, `**/api/events/${missing}/stock-sheet`, (page: Page) => [page.getByRole('searchbox')]],
];

async function failThenRetry(page: Page, path: string, api: string, absent: Absent) {
    await withoutPreload(page);
    await page.route(api, (route) => route.fulfill(failure));

    await page.goto(path);

    await expect(page.getByRole('alert')).toContainText('Une erreur est survenue.');
    for (const claim of absent(page)) await expect(claim).toHaveCount(0);

    await page.unroute(api);
    await page.getByRole('button', { name: 'Réessayer' }).click();
}

for (const [name, path, api, absent = () => []] of pages) {
    test(`a failed ${name} load says so and offers a retry`, async ({ page }) => {
        await failThenRetry(page, path, api, absent);

        await expect(page.getByRole('alert')).toHaveCount(0);
    });
}

for (const [name, path, api, absent = () => []] of checks) {
    test(`a failed ${name} load says so and offers a retry`, async ({ page }) => {
        await failThenRetry(page, path, api, absent);

        await expect(page.getByRole('alert')).toContainText('introuvable');
    });
}

for (const [name, path, api, back, list] of details) {
    test(`a failed ${name} load says so and offers a retry, then an unknown one links back to the list`, async ({ page }) => {
        await failThenRetry(page, path, api, () => []);

        const notice = page.getByRole('alert');
        await expect(notice).toContainText('introuvable');
        await expect(notice.getByRole('button', { name: 'Réessayer' })).toHaveCount(0);
        await expect(notice.getByRole('link')).toHaveCount(0);

        await page.getByRole('main').getByRole('link', { name: back }).click();

        await expect(page).toHaveURL(new RegExp(`${list}$`));
    });
}
