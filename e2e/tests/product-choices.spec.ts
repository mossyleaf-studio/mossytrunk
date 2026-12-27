import { hasId, listOf, present, readJson, shaped, isText, isBoolean } from './support/json.ts';
import { test, expect } from './support/test.ts';
import { createEvent, createProduct, placeOrder } from './support/api.ts';
import { unique } from './support/unique.ts';
import { withoutPreload } from './support/preload.ts';

const isChannel = shaped<{ id: string; main: boolean }>({ id: isText, main: isBoolean });

test('the pages that only choose a product read the light list, also after a save', async ({ page, request }) => {
    const product = await createProduct(request, { sellingPrice: 700 });
    const event = await createEvent(request);
    const order = await placeOrder(request, `${event.startDate}T10:00`, [{ product }]);
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), hasId);
    const supplierOrder = await readJson(await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: event.startDate, lines: [{ productId: product.id, variant: null, quantity: 5, totalPrice: 500 }] } }), hasId);
    const channel = present((await readJson(await request.get('/api/sales-channels'), listOf(isChannel))).find((candidate) => candidate.main), 'the main channel');
    const read: string[] = [];
    page.on('request', (sent) => read.push(new URL(sent.url()).pathname));
    await withoutPreload(page);

    for (const path of ['/settings', '/orders', `/orders/${order.id}`, '/supplier-orders', `/supplier-orders/${supplierOrder.id}`, '/discounts', `/channels/${channel.id}`]) {
        read.length = 0;
        const choices = page.waitForResponse('**/api/products/choices');
        await page.goto(path);
        await choices;
        expect(read, path).not.toContain('/api/products');
    }

    await page.getByRole('button', { name: `Modifier le prix de ${product.displayName}` }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Prix', { exact: true }).fill('8,50');
    const write = page.waitForRequest((sent) => sent.method() === 'PUT');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();

    const refresh = (await write).headers()['x-refresh'] ?? '';
    expect(refresh).toContain('"/api/products/choices"');
    expect(refresh).not.toContain('"/api/products"');
    await expect(page.getByRole('row').filter({ hasText: product.displayName })).toContainText('8,50');
});
