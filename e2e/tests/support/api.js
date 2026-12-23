import { expect } from '@playwright/test';
import { unique, uniqueDay, uniqueCategoryCode } from './unique.js';


export async function createCategory(request, name = unique('Catégorie'), { variants = [], prefixesNames = true } = {}) {
    const response = await request.post('/api/categories', { data: { name, code: uniqueCategoryCode(), variants, prefixesNames } });
    expect(response.status()).toBe(201);
    return response.json();
}

export async function defineVariants(request, category, variants) {
    const response = await request.put(`/api/categories/${category.id}`, { data: { name: category.name, color: category.color, variants } });
    expect(response.status()).toBe(204);
    return { ...category, variants };
}

const unprefixedCategories = new WeakMap();

function categoryKeepingNames(request) {
    if (!unprefixedCategories.has(request)) {
        unprefixedCategories.set(request, createCategory(request, unique('Divers'), { prefixesNames: false }));
    }
    return unprefixedCategories.get(request);
}

export async function createProduct(request, { name = unique('Produit'), sellingPrice = 400, buyingPrice = 0, variants = [], category = null, kind = 'article' } = {}) {
    category ??= variants.length ? await createCategory(request, unique('Divers'), { prefixesNames: false }) : await categoryKeepingNames(request);
    const response = await request.post('/api/products', { data: { name, sellingPrice, variants, categoryId: category.id, kind } });
    expect(response.status()).toBe(201);
    const id = (await response.json()).id;
    if (buyingPrice > 0) {
        for (const variant of variants.length ? variants : [null]) {
            await restock(request, { id }, { variant, quantity: 100, totalPaid: buyingPrice * 100 });
        }
    }
    const displayName = category.prefixesNames ? `${category.name} ${name}` : name;
    return { id, name, displayName, sellingPrice, buyingPrice, variants, category };
}

export async function createCollectionProduct(request, collectionId, { name = unique('Clairière') } = {}) {
    const category = await createCategory(request, unique('Carte'));
    const format = await (await request.post('/api/formats', { data: { name: unique('Format'), categoryId: category.id, sellingPrice: 250, adaptations: [] } })).json();
    const design = await (await request.post('/api/designs', { data: { name, collectionId, notes: '' } })).json();
    expect((await request.post(`/api/designs/${design.id}/renditions`, { data: { formatId: format.id } })).status()).toBe(201);
    expect((await request.post(`/api/designs/${design.id}/validation`)).status()).toBe(200);
    return { name, category };
}

export async function createEvent(request, { name = unique('Convention'), startDate = uniqueDay(), endDate = null, readyDaysBefore = null } = {}) {
    const response = await request.post('/api/events', {
        data: { name, location: 'Lyon', startDate, endDate: endDate ?? startDate, readyDaysBefore },
    });
    expect(response.status()).toBe(201);
    return { id: (await response.json()).id, name, startDate, endDate: endDate ?? startDate };
}

export async function planCollectionOn(request, event, steps) {
    const name = unique('Sous-bois');
    const created = await request.post('/api/design-collections', { data: { name, description: '' } });
    expect(created.status()).toBe(201);
    const collection = { id: (await created.json()).id, name };
    const planned = await request.post(`/api/design-collections/${collection.id}/release`, { data: { eventId: event.id, steps } });
    expect(planned.status()).toBe(201);
    return collection;
}

export async function createDiscountRule(request, { name = unique('Remise'), conditions, action }) {
    const response = await request.post('/api/discount-rules', { data: { name, conditions, action } });
    expect(response.status()).toBe(201);
    return { id: (await response.json()).id, name };
}

export async function forgetService(request, service) {
    const response = await request.delete(`/api/services/${service}`);
    expect([204, 404]).toContain(response.status());
}

export async function addService(request, service, fields, options = {}) {
    await forgetService(request, service);
    const response = await request.post('/api/services', { data: { service, fields, ...options } });
    expect(response.status()).toBe(201);
}

export const addSumUp = (request) => addService(request, 'sumup', { merchant_code: 'MCODE', api_key: 'sup_sk_e2e_key' });

export async function placeOrder(request, placedAt, lines) {
    const response = await request.post('/api/orders', { data: { placedAt, lines: lines.map(({ product, quantity = 1 }) => ({ productId: product.id, variant: null, quantity })) } });
    expect(response.status()).toBe(201);
}

export async function restock(request, product, { variant = null, quantity, totalPaid }) {
    const response = await request.post('/api/stock/restock', { data: { productId: product.id, variant, quantity, totalPaid } });
    expect(response.status()).toBe(204);
}

export async function createPaidCommission(request, { title = unique('Portrait'), price, paidOn }) {
    const customer = await request.post('/api/customers', { data: { kind: 'private', name: unique('Camille') } });
    expect(customer.status()).toBe(201);
    const commission = await request.post('/api/commissions', { data: { customerId: (await customer.json()).id, title, date: paidOn, lines: [{ name: title, quantity: 1, unitPrice: price }] } });
    expect(commission.status()).toBe(201);
    const { id } = await commission.json();
    expect((await request.post(`/api/commissions/${id}/payment`, { data: { paidOn } })).status()).toBe(200);
    return { id, title };
}
