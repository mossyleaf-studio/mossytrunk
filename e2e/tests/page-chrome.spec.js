import { test, expect } from './support/test.js';
import { createEvent, createProduct, placeOrder } from './support/api.js';

const heading = (page) => page.locator('.app-layout__heading');

for (const [path, summary, full] of [
    ['/discounts', /Appliquées automatiquement pendant leur période/, /plusieurs remises peuvent se cumuler/],
    ['/channels', /Chaque canal a ses prix et ses commandes\./, /Un canal de marché n'a que des commandes/],
]) {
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

test('an order header puts the red delete first and the meta line under the title', async ({ page, request }) => {
    const event = await createEvent(request);
    const product = await createProduct(request);
    await placeOrder(request, `${event.startDate}T10:00`, [{ product }]);
    const order = (await (await request.get('/api/orders')).json())[0];

    await page.goto(`/orders/${order.id}`);
    const buttons = heading(page).getByRole('button');
    await expect(buttons.first()).toHaveText('Supprimer la commande');
    await expect(buttons.first()).toHaveClass(/button--delete/);
    await expect(heading(page).getByRole('button', { name: 'Fusionner avec…' })).toBeVisible();
    await expect(heading(page).getByRole('button', { name: 'Rembourser' })).toBeVisible();
    await expect(heading(page)).toContainText('canal');

    await buttons.first().click();
    await expect(page.getByRole('alertdialog')).toBeVisible();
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

test('the products header keeps Types and the primary beside the Plus menu of exports', async ({ page }) => {
    await page.goto('/products');
    await expect(heading(page).getByRole('button', { name: 'Types' })).toBeVisible();
    await expect(heading(page).getByRole('button', { name: 'Nouveau produit' })).toBeVisible();
    await heading(page).getByRole('button', { name: 'Plus', exact: true }).click();
    await expect(page.getByRole('menuitem', { name: /^Exporter pour / }).first()).toHaveAttribute('download', '');
});

test('a success toast is a status that leaves by itself, an error toast is an alert that stays', async ({ page, request }) => {
    const product = await createProduct(request);
    const reason = 'Ce produit ne peut pas être archivé.';
    await page.clock.install();
    await page.goto('/products');
    await page.getByLabel('Rechercher un produit').fill(product.name);
    await page.route(`**/api/products/${product.id}/archive`, (route) => route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ detail: reason }) }));
    await page.getByRole('button', { name: `Archiver ${product.displayName}` }).click();

    const error = page.getByTestId('toast').filter({ hasText: reason });
    await expect(error).toHaveAttribute('role', 'alert');
    await expect(error.locator('.toast__icon')).toBeVisible();
    expect((await error.boundingBox()).width).toBeLessThanOrEqual(320);
    await page.clock.fastForward(10_000);
    await expect(error).toBeVisible();

    await error.getByRole('button', { name: 'Fermer' }).click();
    await expect(error).toHaveCount(0);

    await page.unroute(`**/api/products/${product.id}/archive`);
    await page.getByRole('button', { name: `Archiver ${product.displayName}` }).click();
    const success = page.getByTestId('toast').filter({ hasText: 'archivé' });
    await expect(success).toHaveAttribute('role', 'status');
    await page.clock.fastForward(10_000);
    await expect(success).toHaveCount(0);
});

test('an empty channel cost section carries its add action in the empty line', async ({ page, request }) => {
    const main = (await (await request.get('/api/sales-channels')).json()).find((channel) => channel.main);
    await page.goto(`/channels/${main.id}`);
    const costs = page.getByRole('region', { name: 'Frais par commande' });
    await expect(costs.getByRole('button', { name: 'Ajouter un frais' })).toHaveCount(1);
    await expect(costs.getByText('Aucun frais.')).toBeVisible();
});

test('a new event offers its first restock from the empty preparation line', async ({ page, request }) => {
    const event = await createEvent(request);
    await page.goto(`/events/${event.id}`);
    const preparation = page.getByRole('region', { name: 'Préparation' });
    await expect(preparation.getByRole('button', { name: 'Préparer un réassort' })).toHaveCount(1);
    await preparation.getByRole('button', { name: 'Préparer un réassort' }).click();
    await expect(page.getByRole('dialog', { name: 'Préparer un réassort' })).toBeVisible();
});
