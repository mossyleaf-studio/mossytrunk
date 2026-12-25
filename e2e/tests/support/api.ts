import { expect, type APIRequestContext } from '@playwright/test';
import { unique, uniqueDay, uniqueCategoryCode } from './unique.ts';
import { hasId, isBoolean, isText, listOf, readJson, shaped, type Guard } from './json.ts';

export type Category = { id: string; name: string; color: string; code: string; prefixesNames: boolean; variants: string[] };
export type Product = { id: string; name: string; displayName: string; sellingPrice: number; buyingPrice: number; variants: string[]; category: Category };
export type ProductRef = { id: string };
export type EventRef = { id: string; name: string; startDate: string; endDate: string };
export type Named = { id: string; name: string };
type CategoryOptions = { variants?: string[]; prefixesNames?: boolean; usualPrices?: Record<string, number> };
type ProductOptions = { name?: string; sellingPrice?: number; buyingPrice?: number; variants?: string[]; category?: Category | null; kind?: string };
type EventOptions = { name?: string; startDate?: string; endDate?: string | null; readyDaysBefore?: number | null };
type Step = { label: string; days: number };
type Condition = { quantity: number; targets: { kind: string; id: string }[] };
type DiscountOptions = { name?: string; conditions: Condition[]; action: { kind: string; value: number }; manual?: boolean | undefined };
type Restock = { variant?: string | null; quantity: number; totalPaid: number };
type Line = { product: ProductRef; quantity?: number };
type CommissionOptions = { title?: string; price: number; paidOn: string };

const isCategory: Guard<Category> = shaped<Category>({ id: isText, name: isText, color: isText, code: isText, prefixesNames: isBoolean, variants: listOf(isText) });
export async function createCategory(request: APIRequestContext, name = unique('Catégorie'), { variants = [], prefixesNames = true, usualPrices = {} }: CategoryOptions = {}): Promise<Category> {
    const response = await request.post('/api/categories', { data: { name, code: uniqueCategoryCode(), variants, prefixesNames, usualPrices } });
    expect(response.status()).toBe(201);
    return readJson(response, isCategory);
}

export async function defineVariants(request: APIRequestContext, category: Category, variants: string[]): Promise<Category> {
    const response = await request.put(`/api/categories/${category.id}`, { data: { name: category.name, color: category.color, variants } });
    expect(response.status()).toBe(204);
    return { ...category, variants };
}

const unprefixedCategories = new WeakMap<APIRequestContext, Promise<Category>>();

function categoryKeepingNames(request: APIRequestContext): Promise<Category> {
    const kept = unprefixedCategories.get(request) ?? createCategory(request, unique('Divers'), { prefixesNames: false });
    unprefixedCategories.set(request, kept);
    return kept;
}

export async function createProduct(request: APIRequestContext, { name = unique('Produit'), sellingPrice = 400, buyingPrice = 0, variants = [], category = null, kind = 'article' }: ProductOptions = {}): Promise<Product> {
    category ??= variants.length ? await createCategory(request, unique('Divers'), { prefixesNames: false }) : await categoryKeepingNames(request);
    const response = await request.post('/api/products', { data: { name, sellingPrice, variants, categoryId: category.id, kind } });
    expect(response.status()).toBe(201);
    const { id } = await readJson(response, hasId);
    if (buyingPrice > 0) {
        for (const variant of variants.length ? variants : [null]) {
            await restock(request, { id }, { variant, quantity: 100, totalPaid: buyingPrice * 100 });
        }
    }
    const displayName = category.prefixesNames ? `${category.name} ${name}` : name;
    return { id, name, displayName, sellingPrice, buyingPrice, variants, category };
}

export async function createCollectionProduct(request: APIRequestContext, collectionId: string, { name = unique('Clairière') }: { name?: string } = {}) {
    const category = await createCategory(request, unique('Carte'));
    const design = await readJson(await request.post('/api/designs', { data: { name, collectionId, notes: '' } }), hasId);
    expect((await request.post(`/api/designs/${design.id}/renditions`, { data: { categoryId: category.id } })).status()).toBe(201);
    expect((await request.post(`/api/designs/${design.id}/validation`)).status()).toBe(200);
    return { name, category };
}

export async function createEvent(request: APIRequestContext, { name = unique('Convention'), startDate = uniqueDay(), endDate = null, readyDaysBefore = null }: EventOptions = {}): Promise<EventRef> {
    const response = await request.post('/api/events', {
        data: { name, location: 'Lyon', startDate, endDate: endDate ?? startDate, readyDaysBefore },
    });
    expect(response.status()).toBe(201);
    return { id: (await readJson(response, hasId)).id, name, startDate, endDate: endDate ?? startDate };
}

export async function planCollectionOn(request: APIRequestContext, event: { id: string }, steps: Step[]): Promise<Named> {
    const name = unique('Sous-bois');
    const created = await request.post('/api/design-collections', { data: { name, description: '' } });
    expect(created.status()).toBe(201);
    const collection = { id: (await readJson(created, hasId)).id, name };
    const planned = await request.post(`/api/design-collections/${collection.id}/release`, { data: { eventId: event.id, steps } });
    expect(planned.status()).toBe(201);
    return collection;
}

export async function createDiscountRule(request: APIRequestContext, { name = unique('Remise'), conditions, action, manual }: DiscountOptions): Promise<Named> {
    const response = await request.post('/api/discount-rules', { data: { name, conditions, action, manual } });
    expect(response.status()).toBe(201);
    return { id: (await readJson(response, hasId)).id, name };
}

export async function forgetService(request: APIRequestContext, service: string) {
    const response = await request.delete(`/api/services/${service}`);
    expect([204, 404]).toContain(response.status());
}

export async function addService(request: APIRequestContext, service: string, fields: Record<string, string>, options: Record<string, unknown> = {}) {
    await forgetService(request, service);
    const response = await request.post('/api/services', { data: { service, fields, ...options } });
    expect(response.status()).toBe(201);
}

export const addSumUp = (request: APIRequestContext) => addService(request, 'sumup', { merchant_code: 'MCODE', api_key: 'sup_sk_e2e_key' });

export async function placeOrder(request: APIRequestContext, placedAt: string, lines: Line[]) {
    const response = await request.post('/api/orders', { data: { placedAt, lines: lines.map(({ product, quantity = 1 }) => ({ productId: product.id, variant: null, quantity })) } });
    expect(response.status()).toBe(201);
    return readJson(response, hasId);
}

export async function restock(request: APIRequestContext, product: ProductRef, { variant = null, quantity, totalPaid }: Restock) {
    const response = await request.post('/api/stock/restock', { data: { productId: product.id, variant, quantity, totalPaid } });
    expect(response.status()).toBe(204);
}

export async function createPaidCommission(request: APIRequestContext, { title = unique('Portrait'), price, paidOn }: CommissionOptions) {
    const customer = await request.post('/api/customers', { data: { kind: 'private', name: unique('Camille') } });
    expect(customer.status()).toBe(201);
    const commission = await request.post('/api/commissions', { data: { customerId: (await readJson(customer, hasId)).id, title, date: paidOn, lines: [{ name: title, quantity: 1, unitPrice: price }] } });
    expect(commission.status()).toBe(201);
    const { id } = await readJson(commission, hasId);
    expect((await request.post(`/api/commissions/${id}/payment`, { data: { paidOn } })).status()).toBe(200);
    return { id, title };
}

export const LONG_NAME = 'Anticonstitutionnellement_autocollants_holographiques_v2_final';

async function send(request: APIRequestContext, url: string, data: Record<string, unknown>) {
    const response = await request.post(url, { data });
    expect(response.ok(), `${url}: ${await response.text()}`).toBe(true);
    return response;
}

const post = async (request: APIRequestContext, url: string, data: Record<string, unknown>) => readJson(await send(request, url, data), hasId);

const daysFromNow = (days: number) => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10);

export async function createWorstCase(request: APIRequestContext): Promise<Record<string, string>> {
    const category = await createCategory(request, LONG_NAME, { variants: [LONG_NAME, 'A5'] });
    const product = await createProduct(request, { name: LONG_NAME, category, variants: [LONG_NAME, 'A5'], buyingPrice: 150 });
    const past = await post(request, '/api/events', { name: LONG_NAME, location: LONG_NAME, startDate: daysFromNow(-30), endDate: daysFromNow(-29) });
    const upcoming = await post(request, '/api/events', { name: LONG_NAME, location: LONG_NAME, startDate: daysFromNow(30), endDate: daysFromNow(31) });
    const watercolour = await createProduct(request, { name: 'Forêt', category: await createCategory(request, 'Aquarelle originale'), sellingPrice: 2_600 });
    await createDiscountRule(request, { name: LONG_NAME, conditions: [{ quantity: 3, targets: [{ kind: 'product', id: product.id }] }], action: { kind: 'fixedPrice', value: 1_000 } });

    await createDiscountRule(request, { name: `manuelle_${LONG_NAME}`, conditions: [], action: { kind: 'percentOff', value: 10 }, manual: true });

    const channel = await post(request, '/api/sales-channels', { name: 'Boutique en ligne', kind: 'online' });
    const lines = [{ productId: product.id, variant: LONG_NAME, quantity: 1 }, { productId: product.id, variant: 'A5', quantity: 120 }];
    const order = await post(request, '/api/orders', { placedAt: `${daysFromNow(-30)}T10:00`, note: LONG_NAME, eventId: past.id, lines: [...lines, { productId: watercolour.id, variant: null, quantity: 120 }] });
    await post(request, '/api/orders', { placedAt: `${daysFromNow(-10)}T11:00`, note: LONG_NAME, channelId: channel.id, lines });
    await send(request, `/api/events/${past.id}/stock-checks`, { items: [{ productId: product.id, variant: LONG_NAME, counted: 50 }] });
    await send(request, `/api/events/${past.id}/expenses`, { label: LONG_NAME, amount: 1_200_000 });
    const earlier = await post(request, '/api/events', { name: LONG_NAME, location: LONG_NAME, startDate: daysFromNow(-60), endDate: daysFromNow(-59) });
    await send(request, `/api/events/${earlier.id}/expenses`, { label: LONG_NAME, amount: 2_800_000, sharedOverEvents: 2 });
    await post(request, '/api/orders', { placedAt: `${daysFromNow(-60)}T10:00`, eventId: earlier.id, lines: [{ productId: watercolour.id, variant: null, quantity: 1_000 }] });

    const supplier = await post(request, '/api/suppliers', { name: LONG_NAME, leadDays: 7 });
    const supplierOrder = await post(request, '/api/supplier-orders', { supplierId: supplier.id, supplierReference: LONG_NAME, orderedOn: daysFromNow(-5), lines: [{ productId: product.id, variant: 'A5', quantity: 500, totalPrice: 123_456 }] });
    await post(request, '/api/restocks', { supplierId: supplier.id, note: LONG_NAME, eventId: upcoming.id, leadDays: 7 });

    const collection = await post(request, '/api/design-collections', { name: LONG_NAME, description: LONG_NAME });
    const design = await post(request, '/api/designs', { name: LONG_NAME, collectionId: collection.id, notes: LONG_NAME, categoryIds: [category.id] });
    await send(request, `/api/design-collections/${collection.id}/release`, { eventId: upcoming.id, steps: [{ label: LONG_NAME, days: 3 }] });

    const customer = await post(request, '/api/customers', { kind: 'private', name: LONG_NAME });
    const commission = await post(request, '/api/commissions', { customerId: customer.id, title: LONG_NAME, note: LONG_NAME, date: daysFromNow(-3), lines: [{ name: LONG_NAME, quantity: 1, unitPrice: 123_456 }] });
    await send(request, `/api/commissions/${commission.id}/payment`, { paidOn: daysFromNow(-1) });
    await addSumUp(request);

    return {
        supplier: LONG_NAME,
        supplierOrderId: supplierOrder.id,
        product: `/products/${product.id}`,
        'upcoming event': `/events/${upcoming.id}`,
        'past event': `/events/${past.id}`,
        'order check': `/events/${past.id}/check`,
        'stock check': `/events/${past.id}/stock-check`,
        order: `/orders/${order.id}`,
        'supplier order': `/supplier-orders/${supplierOrder.id}`,
        design: `/designs/${design.id}`,
        commission: `/commissions/${commission.id}`,
        'sales channel': `/channels/${channel.id}`,
    };
}
