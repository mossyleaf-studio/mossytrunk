import { hasId, listOf, present, readJson } from './support/json.ts';
import { test, expect } from './support/test.ts';
import { withoutPreload } from './support/preload.ts';
import { unique } from './support/unique.ts';
import { createEvent, createProduct, placeOrder } from './support/api.ts';

const failure = { status: 500, json: { detail: 'Base indisponible' } };

test('a failed list of orders to merge says so, keeps the merge disabled and offers a retry', async ({ page, request }) => {
    await withoutPreload(page);
    const product = await createProduct(request, { name: unique('Sticker') });
    const event = await createEvent(request);
    await placeOrder(request, `${event.startDate}T10:00`, [{ product }]);
    const [listed] = await readJson(await request.get(`/api/orders?eventId=${event.id}`), listOf(hasId));
    const order = present(listed, 'the order of the event');
    await page.route('**/api/orders/*/merge-candidates', (route) => route.fulfill(failure));

    await page.goto(`/orders/${order.id}`);
    await page.getByRole('button', { name: 'Fusionner avec…' }).click();
    const merge = page.getByRole('dialog', { name: 'Fusionner deux commandes' });

    await expect(merge.getByRole('alert')).toContainText('Une erreur est survenue.');
    await expect(merge.getByRole('button', { name: 'Fusionner les commandes', exact: true })).toBeDisabled();

    await page.unroute('**/api/orders/*/merge-candidates');
    await merge.getByRole('button', { name: 'Réessayer' }).click();

    await expect(merge.getByRole('alert')).toHaveCount(0);
});

test('a failed list of supplier orders to merge says so, keeps the merge disabled and offers a retry', async ({ page, request }) => {
    await withoutPreload(page);
    const product = await createProduct(request, { name: unique('Pochette') });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Emballages') } }), hasId);
    const order = await readJson(await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', lines: [{ productId: product.id, variant: null, quantity: 50, totalPrice: 500 }] } }), hasId);
    await page.route('**/api/supplier-orders', (route) => (route.request().method() === 'GET' ? route.fulfill(failure) : route.continue()));

    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Fusionner' }).click();
    const merge = page.getByRole('dialog', { name: 'Fusionner avec une autre commande' });

    await expect(merge.getByRole('alert')).toContainText('Une erreur est survenue.');
    await expect(merge.getByRole('button', { name: 'Fusionner' })).toBeDisabled();

    await page.unroute('**/api/supplier-orders');
    await merge.getByRole('button', { name: 'Réessayer' }).click();

    await expect(merge.getByRole('alert')).toHaveCount(0);
});
