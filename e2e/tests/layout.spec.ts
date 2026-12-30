import type { Locator } from '@playwright/test';
import { isNamed, isSupplierOrder } from './support/views.ts';
import { hasId, listOf, present, readJson } from './support/json.ts';
import { boxOf } from './support/box.ts';
import type { Page, APIRequestContext } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { expectCleanLayout, expectCleanWidths, load, ready, SIZES } from './support/layout.ts';
import { addSumUp, createDiscountRule, createEvent, createProduct, createCategory, createWorstCase, placeOrder, restock, LONG_NAME, type Product } from './support/api.ts';
import { unique } from './support/unique.ts';
import { choose } from './support/select.ts';
import { measureLayout } from './support/measure.ts';
import { expectAccessible } from './support/accessibility.ts';
import { rowAction } from './support/rowActions.ts';
import { arrangeSeason, YEAR } from './support/season.ts';

const PAGES = ['/dashboard', '/events', '/events/calendar', '/planning', '/products', '/designs', '/orders', '/supplier-orders', '/channels', '/commissions', '/customers', '/discounts', '/reports/products', '/accounting', '/settings'];

const LOADED_AT = { width: 1280, height: 720 };

const inGroupsOf = (size: number, all: string[]) => Array.from({ length: Math.ceil(all.length / size) }, (_, group) => all.slice(group * size, (group + 1) * size));

const scrollsVertically = () => [...document.querySelectorAll('body *')]
    .filter((element) => !element.closest('.app-layout__sidebar, [role="dialog"], [role="alertdialog"], textarea, select') && ['auto', 'scroll'].includes(getComputedStyle(element).overflowY) && element.scrollHeight > element.clientHeight + 1)
    .map((element) => `${element.tagName.toLowerCase()}.${[...element.classList].join('.')}`);

for (const paths of inGroupsOf(3, PAGES)) {
    test(`nothing is cut off, nothing scrolls inside and nothing serious for axe on ${paths.join(', ')}`, async ({ page, request }) => {
        await createWorstCase(request);
        if (paths.includes('/events/calendar') || paths.includes('/events')) {
            const applied = await request.post('/api/events', { data: { name: LONG_NAME, location: 'Salon fantastique international', startDate: '2027-07-01', endDate: '2027-07-31', approximate: true, status: 'applied', closing: 'day', closesOn: '2026-12-20', priority: 1_000_000 } });
            expect(applied.status()).toBe(201);
        }
        for (const path of paths) {
            await page.setViewportSize(LOADED_AT);
            await expectCleanLayout(page, path);
            await expectAccessible(page, path);
            await page.setViewportSize(LOADED_AT);
            await ready(page);
            expect(await page.evaluate(scrollsVertically), `elements that scroll vertically on ${path}`).toEqual([]);
        }
    });
}

const DETAIL_PAGES = ['product', 'upcoming event', 'past event', 'order check', 'stock check', 'order', 'supplier order', 'design', 'commission', 'sales channel'];

for (const names of inGroupsOf(4, DETAIL_PAGES)) {
    test(`nothing is cut off on the ${names.join(', ')} pages`, async ({ page, request }) => {
        const paths = await createWorstCase(request);
        for (const name of names) {
            await page.setViewportSize(LOADED_AT);
            await expectCleanLayout(page, present(paths[name], `the path of the ${name} page`));
        }
    });
}

test('nothing is cut off in the new order pop-in', async ({ page, request }) => {
    await createWorstCase(request);
    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).first().click();
    const dialog = page.getByRole('dialog');
    await page.setViewportSize(SIZES.phone);
    await dialog.getByRole('combobox', { name: 'Produit' }).fill(LONG_NAME);
    await expect(page.getByRole('option', { name: new RegExp(LONG_NAME) }).first()).toBeVisible();
    await ready(page);
    expect(await page.getByRole('listbox').locator('.combobox__viewport').evaluate((list) => list.scrollWidth - list.clientWidth)).toBeLessThanOrEqual(0);
    await page.getByRole('option', { name: new RegExp(LONG_NAME) }).first().click();
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(dialog.getByRole('alert').filter({ hasText: 'Choisissez une variante' })).toBeVisible();
    await dialog.getByRole('radio', { name: LONG_NAME }).or(dialog.getByRole('button', { name: LONG_NAME, exact: true })).click();
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(dialog.getByRole('listitem')).toHaveCount(1);
    await dialog.getByRole('combobox', { name: 'Produit' }).fill(LONG_NAME);
    await page.getByRole('option', { name: new RegExp(LONG_NAME) }).first().click();
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(dialog.getByRole('alert').filter({ hasText: 'Choisissez une variante' })).toBeVisible();
    await expectCleanWidths(page, '/orders');
});

test('the time of an order holds on one line', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Carte'), sellingPrice: 300 });
    const event = await createEvent(request);
    await placeOrder(request, `${event.startDate}T19:30`, [{ product }]);
    await page.setViewportSize({ width: 1280, height: 900 });
    await load(page, '/orders');
    const time = page.getByRole('cell', { name: '19:30' });
    expect(await time.evaluate((cell) => {
        const text = document.createRange();
        text.selectNodeContents(cell);
        return text.getClientRects().length;
    })).toBe(1);
});

test('nothing is cut off in the discount pop-in', async ({ page, request }) => {
    await createWorstCase(request);
    await page.goto('/discounts');
    await page.getByRole('button', { name: `Modifier ${LONG_NAME}` }).click();
    await expect(page.getByRole('dialog')).toContainText(LONG_NAME);
    await ready(page);
    await expectCleanWidths(page, '/discounts');
});

test('a long supplier name reads in full in the supplier order pop-in', async ({ page, request }) => {
    const { supplier, supplierOrderId } = await createWorstCase(request);
    await page.setViewportSize(SIZES.phone);
    await page.goto(`/supplier-orders/${supplierOrderId}`);
    await page.getByRole('button', { name: 'Modifier', exact: true }).first().click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText(LONG_NAME);
    await expectCleanWidths(page, '/supplier-orders/:id', []);
    await page.setViewportSize(SIZES.phone);
    await ready(page);
    await dialog.getByRole('combobox', { name: 'Fournisseur' }).click();
    const named = present(supplier, 'the supplier of the worst case');
    const option = page.getByRole('option', { name: named }).getByText(named);
    expect(await option.evaluate((text) => text.scrollWidth - text.clientWidth)).toBeLessThanOrEqual(0);
});

test('the receipt of the dashboard holds its hints in English on a phone', async ({ page, request }) => {
    await createWorstCase(request);
    await request.put('/api/me/language', { data: { language: 'en' } });
    await page.setViewportSize(SIZES.phone);
    await load(page, '/dashboard');
    await expect(page.getByText('12.17%').first()).toBeVisible();
    expect((await page.evaluate(measureLayout)).filter((fault) => /receipt/.test(fault.element))).toEqual([]);
});

const sized = (width: number) => ({ width, height: 900 });
const COMPUTER = sized(1280);
const WIDE = sized(1440);
const AT_EACH_WIDTH = [sized(390), sized(1024), COMPUTER, WIDE];

const splitWords = (element: Element) => {
    const texts = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    const range = document.createRange();
    const broken = [];
    while (texts.nextNode()) {
        for (const word of (texts.currentNode.textContent ?? '').matchAll(/\S+/g)) {
            range.setStart(texts.currentNode, word.index);
            range.setEnd(texts.currentNode, word.index + word[0].length);
            if (range.getClientRects().length > 1) broken.push(word[0]);
        }
    }
    return broken;
};

test('a product name on the stock check keeps its words whole on a phone', async ({ page, request }) => {
    const product = await createProduct(request, { name: 'Aquarelle Champignon Holographique', buyingPrice: 150 });
    const event = await createEvent(request);
    await page.setViewportSize(SIZES.phone);
    await load(page, `/events/${event.id}/stock-check`);
    expect(await page.getByRole('cell', { name: product.displayName }).evaluate(splitWords)).toEqual([]);
});

test('a supplier order movement of a product keeps its words whole on a phone', async ({ page, request }) => {
    const category = await createCategory(request, unique('Affiche'), { variants: ['Naturel (manquant)'] });
    const product = await createProduct(request, { name: unique('Affiche'), category, variants: ['Naturel (manquant)'] });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie Coopérative') } }), isNamed);
    const order = await readJson(await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', lines: [{ productId: product.id, variant: 'Naturel (manquant)', quantity: 500, totalPrice: 123_456 }] } }), hasId);
    const { lines } = await readJson(await request.get(`/api/supplier-orders/${order.id}`), isSupplierOrder);
    expect((await request.post(`/api/supplier-orders/${order.id}/reception`, { data: { lines: [{ lineId: lines[0]?.id, received: 500 }] } })).ok()).toBe(true);
    const row = page.locator('.product-movements').getByRole('row').filter({ hasText: 'Commande fournisseur' });
    await load(page, `/products/${product.id}`);
    for (const viewport of AT_EACH_WIDTH) {
        await page.setViewportSize(viewport);
        await ready(page);
        expect(await row.evaluate(splitWords), `${viewport.width} px`).toEqual([]);
    }
});

test('ordinary expense labels of a past event keep their words whole on a computer', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: '2026-03-07' });
    const labels = ['Emplacement du stand des bénévoles', 'Hébergement et restauration'];
    for (const [index, label] of labels.entries()) {
        await request.post(`/api/events/${event.id}/expenses`, { data: { label, amount: [2_500, 1_200_000][index] } });
    }
    await load(page, `/events/${event.id}`);
    for (const viewport of AT_EACH_WIDTH.slice(2)) {
        await page.setViewportSize(viewport);
        await ready(page);
        for (const label of labels) {
            expect(await page.getByRole('cell', { name: label, exact: true }).evaluate(splitWords), `${viewport.width} px`).toEqual([]);
        }
        await expect(page.locator('.expense-list thead'), `${viewport.width} px`).toHaveCSS('display', 'table-header-group');
        expect(await page.locator('.expense-list table').evaluate((table) => (table.parentElement?.scrollWidth ?? NaN) - (table.parentElement?.clientWidth ?? NaN)), `${viewport.width} px`).toBeLessThanOrEqual(0);
    }
});

test('an ordinary supplier name keeps its words whole in the list of supplier orders', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Badge') });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: 'Imprimerie Typographique Flamande' } }), isNamed);
    await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', lines: [{ productId: product.id, variant: null, quantity: 5, totalPrice: 500 }] } });
    await load(page, '/supplier-orders');
    for (const viewport of AT_EACH_WIDTH) {
        await page.setViewportSize(viewport);
        await ready(page);
        expect(await page.getByRole('cell', { name: supplier.name }).evaluate(splitWords), `${viewport.width} px`).toEqual([]);
    }
});

test('ordinary figures keep their full size on a computer', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Badge'), sellingPrice: 650_000 });
    const event = await createEvent(request, { startDate: '2026-03-07' });
    await placeOrder(request, `${event.startDate}T10:00`, [{ product }]);
    await page.setViewportSize(COMPUTER);
    await page.goto('/dashboard');
    await expect(page.locator('.receipt__result')).toHaveCSS('font-size', '52px');
    await page.goto('/accounting');
    await expect(page.locator('.period-ledger__amount').filter({ hasText: '6 500' })).toHaveCSS('font-size', '15px');
});

test('a table that scrolls sideways scrolls with the keyboard', async ({ page, request }) => {
    await createWorstCase(request);
    await page.setViewportSize(SIZES.phone);
    await load(page, '/reports/products');
    const area = page.getByRole('group', { name: 'Tableau à faire défiler' }).first();
    await area.focus();
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => area.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
});

const LONG_LISTS = ['/products', '/orders', '/supplier-orders'];

test('long lists scroll with the page and not inside it at desktop and phone size', async ({ page, request }) => {
    const category = await createCategory(request);
    const products = await Promise.all(Array.from({ length: 25 }, () => createProduct(request, { name: unique('Badge'), category })));
    const event = await createEvent(request);
    for (const [index, product] of products.entries()) {
        await placeOrder(request, `${event.startDate}T10:${String(index).padStart(2, '0')}`, [{ product }]);
    }
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), hasId);
    for (let day = 1; day <= 25; day += 1) {
        await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: `2026-09-${String(day).padStart(2, '0')}`, lines: [{ productId: products[0]?.id, variant: null, quantity: 5, totalPrice: 500 }] } });
    }

    for (const path of LONG_LISTS) {
        await page.setViewportSize(SIZES.desktop);
        await load(page, path === '/orders' ? `/orders?event=${event.id}` : path);
        for (const [size, viewport] of Object.entries({ desktop: SIZES.desktop, phone: SIZES.phone })) {
            await page.setViewportSize(viewport);
            await ready(page);
            const at = `${path} at ${size} size`;
            await expect(page.getByRole('table').first(), at).toBeVisible();
            expect(await page.evaluate(() => document.documentElement.scrollHeight > window.innerHeight), `${at} overflows the window`).toBe(true);
            expect(await page.evaluate(scrollsVertically), at).toEqual([]);
        }
    }
});

const UNBROKEN = 'Autocollants_holographiques_'.repeat(4).slice(0, 100);

const sideways = () => [...document.querySelectorAll('.data-table__scroll, .modal__body')]
    .filter((element) => element.checkVisibility() && element.scrollWidth > element.clientWidth + 1)
    .map((element) => `${element.closest('[class]:not(.data-table__scroll):not(.data-table)')?.classList[0]} needs ${element.scrollWidth}px, has ${element.clientWidth}px`);

async function expectNoSideScroll(page: Page, widths = AT_EACH_WIDTH) {
    for (const viewport of widths) {
        await page.setViewportSize(viewport);
        await expect.poll(() => page.evaluate(sideways), { message: `${viewport.width} px` }).toEqual([]);
        await expect.poll(async () => (await page.evaluate(measureLayout)).map((fault) => `${fault.kind} ${fault.element} ${fault.text} ${fault.detail}`), { message: `${viewport.width} px` }).toEqual([]);
    }
}

const offHeader = (table: Element) => {
    const rights = (row: Element | null) => [...row?.querySelectorAll('.data-table__cell--number') ?? []].map((cell) => cell.getBoundingClientRect().right);
    const headers = rights(table.querySelector('thead tr'));
    return [...table.querySelectorAll('tbody tr')].flatMap((row) => rights(row).map((right, column) => Math.round(Math.abs(right - (headers[column] ?? NaN))))).filter((gap) => gap > 1);
};

async function send(request: APIRequestContext, method: 'post' | 'put', url: string, data?: Record<string, unknown>) {
    const response = await request[method](url, data ? { data } : {});
    expect(response.ok(), `${url}: ${await response.text()}`).toBe(true);
    return response;
}

const create = async (request: APIRequestContext, url: string, data: Record<string, unknown>) => readJson(await send(request, 'post', url, data), hasId);

async function orderWithSupplies(request: APIRequestContext, name: string, supplyName: string) {
    const packaging = await createCategory(request, unique('Emballage'), { prefixesNames: false });
    const supplies = [];
    for (const label of [supplyName, unique('Pochette kraft')]) {
        const supply = await create(request, '/api/products', { name: label, categoryId: packaging.id, kind: 'supply' });
        await restock(request, supply, { quantity: 500, totalPaid: 5_000_000 });
        supplies.push(supply);
    }
    const channel = await create(request, '/api/sales-channels', { name: unique('Boutique'), kind: 'online' });
    await send(request, 'put', `/api/sales-channels/${channel.id}/supplies`, { supplyIds: supplies.map((supply) => supply.id) });
    const product = await createProduct(request, { name, sellingPrice: 123_456 });
    const order = await create(request, '/api/orders', { placedAt: '2026-03-07T10:00', channelId: channel.id, lines: [{ productId: product.id, variant: null, quantity: 120 }] });
    await send(request, 'post', '/api/orders/supplies', { orderIds: [order.id], supplies: supplies.map((supply) => ({ supplyId: supply.id, variant: null, quantity: 120 })) });
    return order;
}

for (const [names, name, supplyName] of [['ordinary', 'Autocollants holographiques', 'Enveloppe cartonnée'], ['long', UNBROKEN, `${UNBROKEN.slice(0, 99)}s`]] satisfies [string, string, string][]) {
    test(`an order with supplies and ${names} names keeps its totals and buttons in sight`, async ({ page, request }) => {
        const order = await orderWithSupplies(request, name, supplyName);
        await page.goto(`/orders/${order.id}`);
        await expect(page.getByRole('button', { name: `Retirer ${supplyName}` })).toBeAttached();
        await expectNoSideScroll(page);
        await page.setViewportSize(SIZES.phone);
        await ready(page);
        expect(await page.locator('.order-supplies').evaluate(offHeader)).toEqual([]);
    });
}

async function importUnidentified(request: APIRequestContext) {
    await addSumUp(request);
    await createEvent(request, { startDate: '2030-03-14', endDate: '2030-03-15' });
    await send(request, 'post', '/api/services/sumup/import');
    const orders = await readJson(await request.get('/api/orders'), listOf(hasId));
    return present(orders.find((order) => JSON.stringify(order).includes('TFAKE0002')), 'the imported order');
}

test('an order with an unidentified line and a long imported name keeps its row actions in sight', async ({ page, request }) => {
    const order = await importUnidentified(request);
    await page.addInitScript((long) => {
        const parse = JSON.parse;
        JSON.parse = (text, reviver): unknown => {
            const input: unknown = text;
            return parse(String(input).replaceAll('Produit inconnu', long), reviver);
        };
    }, UNBROKEN);
    await page.route('**/api/**', async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()).replaceAll('Produit inconnu', UNBROKEN) });
    });
    await page.goto(`/orders/${order.id}`);
    await expect(page.getByRole('button', { name: `Identifier ${UNBROKEN}` })).toHaveCount(1);
    await expectNoSideScroll(page);
    await page.getByRole('button', { name: `Marquer ${UNBROKEN} hors catalogue` }).click();
    await expect(page.getByRole('button', { name: `Marquer ${UNBROKEN} hors catalogue` })).toHaveCount(0);
    await expectNoSideScroll(page);
});

test('the orders list keeps its count and total in its card beside the chip', async ({ page, request }) => {
    await importUnidentified(request);
    const product = await createProduct(request, { name: unique('Tirage'), sellingPrice: 12_345_600 });
    await placeOrder(request, '2030-03-14T18:00', [{ product }]);
    for (const path of ['/orders', '/orders?source=sumup']) {
        await page.goto(path);
        await expect(page.getByRole('button', { name: /sans produit/ })).toBeVisible();
        for (const viewport of AT_EACH_WIDTH) {
            await page.setViewportSize(viewport);
            await ready(page);
            expect(await page.locator('.list-toolbar__count').evaluate((count) => (count.closest('.list-toolbar')?.getBoundingClientRect().right ?? NaN) - count.getBoundingClientRect().right), `${viewport.width} px`).toBeGreaterThanOrEqual(-0.5);
            expect(await page.locator('.list-toolbar').evaluate((toolbar) => toolbar.scrollWidth - toolbar.clientWidth), `${viewport.width} px`).toBeLessThanOrEqual(0);
        }
    }
});

test('a sales channel with a long name and long costs keeps its row buttons clear', async ({ page, request }) => {
    const channel = await create(request, '/api/sales-channels', { name: UNBROKEN, kind: 'online' });
    await send(request, 'post', `/api/sales-channels/${channel.id}/costs`, { label: UNBROKEN, kind: 'fixed', amount: 12_345_600 });
    await send(request, 'post', `/api/sales-channels/${channel.id}/costs`, { label: 'Commission de la plateforme', kind: 'fixed', amount: 1_200 });
    await page.goto('/channels');
    await expectNoSideScroll(page);
    const ordinary = await create(request, '/api/sales-channels', { name: 'Boutique en ligne', kind: 'online' });
    await send(request, 'post', `/api/sales-channels/${ordinary.id}/costs`, { label: UNBROKEN, kind: 'fixed', amount: 12_345_600 });
    await page.goto(`/channels/${ordinary.id}`);
    await expectNoSideScroll(page);
    await page.setViewportSize(SIZES.phone);
    await ready(page);
    expect(await page.locator('.channel-costs').evaluate(offHeader)).toEqual([]);
});

const marginFaults = (margin: Element) => {
    const card = margin.getBoundingClientRect();
    const range = document.createRange();
    const rectsOf = (element: Element) => {
        range.selectNodeContents(element);
        return [...range.getClientRects()];
    };
    const rows = [...margin.querySelectorAll('.order-margin__row')];
    return rows.flatMap((row, index) => {
        const label = row.querySelector('dt');
        const amount = row.querySelector('dd');
        if (!label || !amount) return ['a row without its label or its amount'];
        const faults = [];
        if (new Set(rectsOf(amount).map((rect) => Math.round(rect.top))).size !== 1) faults.push('amount on two lines');
        if (rectsOf(amount).some((rect) => rect.right > card.right + 1)) faults.push('amount out of the card');
        const beside = amount.getBoundingClientRect();
        if (rectsOf(label).some((rect) => rect.right > beside.left + 1 && rect.bottom > beside.top + 1)) faults.push('label under its amount');
        if (row.getBoundingClientRect().top < (rows[index - 1]?.getBoundingClientRect().bottom ?? 0) - 1) faults.push('row over the one above');
        return faults.map((fault) => `${fault}: ${label.textContent}`);
    });
};

test('the margin of an order wraps a long cost label and keeps each amount beside its minus sign', async ({ page, request }) => {
    const channel = await create(request, '/api/sales-channels', { name: 'Boutique en ligne', kind: 'online' });
    await send(request, 'post', `/api/sales-channels/${channel.id}/costs`, { label: UNBROKEN, kind: 'fixed', amount: 2_400_000 });
    await send(request, 'post', `/api/sales-channels/${channel.id}/costs`, { label: 'Commission de la plateforme', kind: 'fixed', amount: 1_200 });
    const product = await createProduct(request, { buyingPrice: 2_400_000 });
    const order = await create(request, '/api/orders', { placedAt: '2026-03-07T10:00', channelId: channel.id, lines: [{ productId: product.id, variant: null, quantity: 1 }] });
    await send(request, 'put', `/api/orders/${order.id}/postage`, { postage: 2_400_000 });
    await page.goto(`/orders/${order.id}`);
    const margin = page.locator('.order-margin');
    await expect(margin.getByRole('term')).toHaveCount(6);
    for (const viewport of AT_EACH_WIDTH) {
        await page.setViewportSize(viewport);
        await ready(page);
        expect(await margin.evaluate(marginFaults), `${viewport.width} px`).toEqual([]);
        await expectNoSideScroll(page, [viewport]);
        expect((await margin.locator('dl').evaluate(splitWords)).filter((word) => word !== UNBROKEN && /\p{L}/u.test(word)), `${viewport.width} px`).toEqual([]);
    }
    await margin.getByRole('button', { name: "Modifier l'affranchissement" }).press('Enter');
    await expect(page.getByRole('dialog', { name: 'Affranchissement' })).toBeVisible();
});

const linesOf = (element: Element) => {
    const range = document.createRange();
    if (!element.firstChild) return NaN;
    range.selectNodeContents(element.firstChild);
    return new Set([...range.getClientRects()].map((rect) => Math.round(rect.top))).size;
};

test('a past event keeps its result and its article detail readable, a 900 px window included', async ({ page, request }) => {
    const category = await createCategory(request, 'Autocollants holographiques');
    const product = await createProduct(request, { name: 'Autocollants holographiques', category, sellingPrice: 1_234 });
    const long = await createProduct(request, { name: UNBROKEN, sellingPrice: 500 });
    const event = await createEvent(request, { startDate: '2026-03-07' });
    await placeOrder(request, `${event.startDate}T10:00`, [{ product, quantity: 120 }, { product: long }]);
    await load(page, `/events/${event.id}`);
    for (const toggle of await page.locator('.order-recap__row--group').all()) await toggle.click();
    const widths = [390, 900, 1024, 1280, 1440].map((width) => ({ width, height: 900 }));
    await expectNoSideScroll(page, widths);
    for (const viewport of widths) {
        await page.setViewportSize(viewport);
        await ready(page);
        expect(await page.getByTestId('order-recap').evaluate(splitWords), `${viewport.width} px`).not.toContain('holographiques');
        for (const label of await page.locator('.receipt__label').all()) {
            expect(await label.evaluate(linesOf), `${viewport.width} px ${await label.innerText()}`).toBeLessThanOrEqual(2);
        }
    }
});

test('the figures of a parcel being unpacked stay inside their panel on a phone', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Affiche') });
    const supplier = await create(request, '/api/suppliers', { name: unique('Atelier') });
    const order = await create(request, '/api/supplier-orders', { supplierId: supplier.id, orderedOn: '2026-09-01', lines: [{ productId: product.id, variant: null, quantity: 1, totalPrice: 12_345_678 }] });
    await page.setViewportSize(SIZES.phone);
    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Déballer le colis' }).click();
    await expect(page.locator('.reception__panel--current .reception-line__figures')).toBeVisible();
    await expectNoSideScroll(page, AT_EACH_WIDTH.slice(0, 1));
});

const reviewRows = (page: Page) => page.getByRole('region', { name: 'Vérifier et valider' }).locator('tbody tr');

test('the review of a parcel shows every figure with its name at each width', async ({ page, request }) => {
    const shirt = await createProduct(request, { name: 'T-shirt Lichen', variants: ['XL'] });
    const long = await createProduct(request, { name: 'Affiche A3 Forêt enchantée sous la neige' });
    const bag = await createProduct(request, { name: 'Sac brodé Fougères' });
    const supplier = await create(request, '/api/suppliers', { name: unique('Atelier') });
    const lines = ([[shirt, 'XL'], [long, null], [bag, null]] satisfies [Product, string | null][]).map(([product, variant]) => ({ productId: product.id, variant, quantity: 300, totalPrice: 9_000_000 }));
    const order = await create(request, '/api/supplier-orders', { supplierId: supplier.id, orderedOn: '2026-09-01', lines });
    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Déballer le colis' }).click();
    for (const count of ['450', '120', '0']) {
        await page.getByRole('spinbutton', { name: 'Quantité reçue' }).fill(count);
        await page.getByRole('spinbutton', { name: 'Quantité reçue' }).press('Tab');
        await page.getByRole('button', { name: /^(Suivant|Vérifier)$/ }).press('Enter');
    }
    await expect(reviewRows(page)).toHaveCount(3);
    await expectNoSideScroll(page);
    for (const viewport of AT_EACH_WIDTH) {
        await page.setViewportSize(viewport);
        await ready(page);
        for (const [index, badge] of ['+150', '-180', 'Rien reçu'].entries()) {
            const row = reviewRows(page).nth(index);
            await expect(row.getByText(badge)).toBeInViewport();
            const named = await page.locator('.reception__panel table').evaluate((table, at) => {
                const cells = [...table.querySelectorAll('tbody tr')[at]?.children ?? []].slice(1);
                const headers = [...table.querySelectorAll('thead th')].slice(1);
                const head = table.querySelector('thead');
                if (!head) throw new Error('The table has no head');
                const stacked = getComputedStyle(head).position === 'absolute';
                return cells.map((cell, column) => (stacked ? cell instanceof HTMLElement && cell.innerText.includes(headers[column]?.textContent ?? '\0') : (headers[column]?.getBoundingClientRect().width ?? 0) > 1));
            }, index);
            expect(named, `${viewport.width} px line ${index + 1}`).toEqual([true, true, true]);
        }
    }
    await page.getByRole('button', { name: 'Précédent' }).click();
    await page.getByRole('spinbutton', { name: 'Quantité reçue' }).fill('2000000');
    await page.getByRole('spinbutton', { name: 'Quantité reçue' }).press('Tab');
    await page.getByRole('button', { name: 'Vérifier', exact: true }).click();
    await page.getByRole('button', { name: 'Valider le déballage' }).click();
    await expect(reviewRows(page).nth(2).getByRole('alert')).toBeVisible();
    await expectNoSideScroll(page);
});

const chartFaults = (figure: Element) => {
    const textBox = (element: Element) => {
        const range = document.createRange();
        range.selectNodeContents(element);
        return range.getBoundingClientRect();
    };
    const chart = figure.getBoundingClientRect();
    const slots = [...figure.querySelectorAll('[role=listitem]')];
    const names = [...figure.querySelectorAll('.monthly-chart__axis > span')];
    const texts = [
        ...slots.flatMap((slot, month) => [...slot.querySelectorAll('.monthly-chart__value')].map((value) => ({ month, text: value.textContent.trim(), box: textBox(value), name: false }))),
        ...names.map((name, month) => ({ month, text: name.textContent.trim(), box: textBox(name), name: true })),
    ];
    const faults: string[] = [];
    texts.forEach((one, index) => {
        const slot = slots[one.month]?.getBoundingClientRect();
        if (!slot) throw new Error(`${one.text} has no month slot`);
        if (Math.abs((one.box.left + one.box.right) / 2 - (slot.left + slot.right) / 2) > 2) faults.push(`${one.text} is off its month`);
        if (one.box.left < chart.left - 1 || one.box.right > chart.right + 1) faults.push(`${one.text} leaves the chart`);
        if (!one.name && (one.box.top < slot.top - 1 || one.box.bottom > slot.bottom + 1)) faults.push(`${one.text} leaves its month slot`);
        for (const other of texts.slice(index + 1)) {
            const space = one.name && other.name ? 2 : 0;
            if (one.box.left < other.box.right + space && other.box.left < one.box.right + space && one.box.top < other.box.bottom && other.box.top < one.box.bottom) faults.push(`${one.text} prints over ${other.text}`);
        }
    });
    return { faults, amounts: texts.filter((text) => !text.name).length, months: names.length };
};

async function tooltipsOffScreen(page: Page, figure: Locator) {
    const off: string[] = [];
    for (const slot of await figure.getByRole('listitem').all()) {
        await slot.focus();
        const box = await boxOf(figure.getByRole('tooltip'));
        if (box.x < 0 || box.x + box.width > present(page.viewportSize(), 'the viewport').width) off.push(`${Math.round(box.x)}-${Math.round(box.x + box.width)}`);
        await slot.blur();
    }
    return off;
}

const MONTHS = Array.from({ length: 12 }, (_, index) => String(index + 1).padStart(2, '0'));

const CHART_YEARS = [
    {
        year: '2024',
        amounts: 12,
        seed: async (request: APIRequestContext, productId: string) => {
            for (const [index, month] of MONTHS.entries()) {
                const event = await createEvent(request, { startDate: `2024-${month}-10` });
                if (index % 3 === 2) await send(request, 'post', `/api/events/${event.id}/expenses`, { label: 'Stand', amount: 1_234_500 + index * 100_000 });
                else await send(request, 'post', '/api/orders', { placedAt: `2024-${month}-10T10:00`, lines: [{ productId, variant: null, quantity: index % 3 ? 5 : 23 }] });
            }
        },
    },
    {
        year: '2023',
        amounts: 3,
        seed: async (request: APIRequestContext, productId: string) => {
            for (const month of MONTHS.slice(0, 3)) await createEvent(request, { startDate: `2023-${month}-10` });
            for (const month of MONTHS.slice(0, 3)) await send(request, 'post', '/api/orders', { placedAt: `2023-${month}-10T10:00`, lines: [{ productId, variant: null, quantity: 23 }] });
        },
    },
];

for (const { year, amounts, seed } of CHART_YEARS) {
    test(`the months of the dashboard chart of ${year} read apart, with their amounts, at each width`, async ({ page, request }) => {
        const costly = await createProduct(request, { name: unique('Fresque'), sellingPrice: 100_000 });
        await seed(request, costly.id);
        await page.goto('/dashboard');
        const figure = page.getByRole('figure', { name: 'Résultat par mois' });

        await page.setViewportSize(WIDE);
        await choose(page, page.getByRole('combobox', { name: 'Année' }), year);
        await expect(figure.getByRole('listitem')).toHaveCount(12);
        for (const viewport of AT_EACH_WIDTH) {
            await page.setViewportSize(viewport);
            await expect.poll(() => figure.evaluate(chartFaults), { message: `${year} at ${viewport.width} px` }).toEqual({ faults: [], amounts, months: 12 });
            await ready(page);
            expect(await tooltipsOffScreen(page, figure), `${year} at ${viewport.width} px`).toEqual([]);
        }
    });
}

test('the header that stays over the inventory gaps is opaque', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Badge'), buyingPrice: 150 });
    const event = await createEvent(request, { startDate: '2026-03-07' });
    await placeOrder(request, `${event.startDate}T10:00`, [{ product }]);
    await restock(request, product, { quantity: 10, totalPaid: 1_000 });
    await send(request, 'post', `/api/events/${event.id}/stock-checks`, { items: [{ productId: product.id, variant: null, counted: 1 }] });
    await page.goto(`/events/${event.id}`);
    await expect(page.locator('.stock-discrepancies__table th').first()).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
});

test('the discounts keep their buttons in sight, the past ones too, and the empty list reads whole', async ({ page, request }) => {
    const widths = [390, 1024, 1280, 1360, 1440].map((width) => ({ width, height: 900 }));
    await page.goto('/discounts');
    await expect(page.getByText(/Aucune remise|Aucune règle/).first()).toBeVisible();
    await expectNoSideScroll(page, widths);
    const product = await createProduct(request, { name: UNBROKEN, sellingPrice: 600 });
    const conditions = [{ quantity: 3, targets: [{ kind: 'product', id: product.id }] }];
    await createDiscountRule(request, { name: UNBROKEN, conditions, action: { kind: 'fixedPrice', value: 1_000 } });
    await send(request, 'post', '/api/discount-rules', { name: `ancienne_${UNBROKEN.slice(0, 80)}`, startsOn: '2026-01-01', endsOn: '2026-01-31', conditions, action: { kind: 'fixedPrice', value: 1_000 } });
    await page.goto('/discounts');
    await page.getByRole('button', { name: /^Passées/ }).click();
    await expect(page.getByRole('button', { name: /^Supprimer ancienne_/ })).toBeVisible();
    await expectNoSideScroll(page, widths);
});

test('an ordinary target of a current discount reads whole', async ({ page, request }) => {
    const product = await createProduct(request, { name: 'Affiche A3 Forêt enchantée', sellingPrice: 600 });
    await createDiscountRule(request, { name: '3 affiches pour 10 €', conditions: [{ quantity: 3, targets: [{ kind: 'product', id: product.id }] }], action: { kind: 'fixedPrice', value: 1_000 } });
    await load(page, '/discounts');
    for (const width of [1280, 1360, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await ready(page);
        expect(await page.locator('.discount-rule-list__label').evaluate((label) => label.scrollWidth - label.clientWidth), `${width} px`).toBeLessThanOrEqual(0);
    }
});

test('the categories pop-in and the category form hold long names', async ({ page, request }) => {
    await createCategory(request, UNBROKEN, { variants: [UNBROKEN.slice(0, 40), 'A5'] });
    await createCategory(request, 'Aquarelles originales encadrées sur papier épais de montagne, grand format', { variants: ['Format carré avec passe-partout', 'Format panoramique sans cadre'] });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('button', { name: `Modifier la catégorie ${UNBROKEN}` })).toBeAttached();
    await expectNoSideScroll(page);
    await page.setViewportSize(COMPUTER);
    await dialog.getByRole('button', { name: `Modifier la catégorie ${UNBROKEN}` }).click();
    await expect(dialog.getByRole('button', { name: 'Enregistrer' })).toBeAttached();
    await expectNoSideScroll(page, [390, 1280, 1360].map((width) => ({ width, height: 900 })));
});

test('the decisions of a whole season fit their card, a long name and large figures included', async ({ page, request }) => {
    test.slow();
    const { category, expo, star, cheap, pricey, rare, unsold } = await arrangeSeason(request);
    await send(request, 'post', `/api/events/${expo.id}/stock-checks`, { items: [star, cheap, pricey, rare, unsold].map((item) => ({ productId: item.id, variant: null, counted: 1 })) });
    const product = await createProduct(request, { name: UNBROKEN, sellingPrice: 59_750, category });
    await placeOrder(request, `${expo.startDate}T10:00`, [{ product, quantity: 20 }]);
    await load(page, `/reports/products?period=${YEAR}&view=decisions`);
    await expect(page.locator('.product-decisions__product').first()).toBeAttached();
    for (const viewport of AT_EACH_WIDTH) {
        await page.setViewportSize(viewport);
        await expect.poll(async () => (await page.evaluate(measureLayout)).map((fault) => `${fault.kind} ${fault.element} ${fault.text} ${fault.detail}`), { message: `${viewport.width} px` }).toEqual([]);
        if (viewport.width >= 1280) {
            await expect.poll(() => page.evaluate(sideways), { message: `${viewport.width} px` }).toEqual([]);
        }
    }
});

test('a message never covers the selection bar of the products', async ({ page, request }) => {
    const [kept, archived] = [await createProduct(request, { name: unique('Badge') }), await createProduct(request, { name: unique('Carte') })];
    await page.goto('/products');
    await page.getByRole('checkbox', { name: `Sélectionner ${kept.displayName}` }).check();
    await page.getByLabel('Rechercher un produit').fill(archived.name);
    for (const viewport of [390, 1024, 1360, 1440].map((width) => ({ width, height: 900 }))) {
        await page.setViewportSize(viewport);
        await rowAction(page, archived.displayName, 'Archiver');
        const toast = page.getByTestId('toast').last();
        await expect(toast).toContainText('» archivé');
        const bar = page.getByRole('region', { name: 'Sélection' });
        await expect.poll(async () => (await boxOf(bar)).y - ((await boxOf(toast)).y + (await boxOf(toast)).height), { message: `${viewport.width} px` }).toBeGreaterThanOrEqual(0);
        await toast.getByRole('button', { name: 'Annuler' }).click();
        await expect(page.getByRole('link', { name: archived.displayName })).toBeVisible();
    }
});

test('the events tables stack on a phone and show every figure', async ({ page, request }) => {
    const name = `${UNBROKEN.slice(0, 60)} salon du jeu et de l imaginaire`;
    const product = await createProduct(request, { name: unique('Print'), sellingPrice: 123_456 });
    const eventOn = async (startDate: string, expenses: number, quantity: number) => {
        const event = await create(request, '/api/events', { name, location: UNBROKEN, startDate, endDate: startDate });
        await send(request, 'post', `/api/events/${event.id}/expenses`, { label: 'Stand', amount: expenses });
        if (quantity > 0) await placeOrder(request, `${startDate}T11:00`, [{ product, quantity }]);
    };
    await eventOn('2030-05-04', 98_765_432, 1);
    await eventOn('2030-06-04', 98_765_432, 0);
    await eventOn('2019-05-04', 12_345_678, 900);
    await eventOn('2019-06-04', 98_765_432, 1);
    for (let day = 1; day <= 20; day += 1) {
        await createEvent(request, { startDate: `2018-03-${String(day).padStart(2, '0')}` });
    }

    await page.setViewportSize(SIZES.phone);
    await load(page, '/events');
    const upcoming = page.getByRole('region', { name: 'À venir' });
    const past = page.getByRole('region', { name: 'Passés' });
    await expectNoSideScroll(page, [SIZES.phone, { width: 320, height: 640 }]);

    for (const label of ['Dépenses engagées', 'Résultat']) {
        await expect(upcoming.getByRole('cell').getByText(label, { exact: true }).first()).toBeVisible();
    }
    await expect(upcoming.getByRole('cell').getByText('Résultat', { exact: true })).toHaveCount(1);
    for (const label of ['Jours', 'Commandes', 'CA', 'Dépenses', 'Résultat', 'Marge', 'Par jour']) {
        await expect(past.getByRole('cell').getByText(label, { exact: true }).first()).toBeVisible();
    }
    for (const label of ['Événement', 'Date', 'Jours', 'Commandes', 'CA', 'Dépenses', 'Résultat', 'Marge', 'Par jour']) {
        await expect(past.getByRole('columnheader').getByRole('button', { name: label, exact: true })).toBeVisible();
    }
    await past.getByRole('button', { name: 'CA', exact: true }).press('Enter');
    await expect(past.getByRole('columnheader', { name: 'CA', exact: true })).toHaveAttribute('aria-sort', /ascending|descending/);
    expect(await past.getByRole('table').ariaSnapshot()).not.toContain('cell "CA ');

    await page.setViewportSize(SIZES.desktop);
    await expect(past.getByRole('cell').getByText('Commandes', { exact: true }).first()).toBeHidden();
});

test('nothing is cut off on the page of an applied event, asking for its exact days', async ({ page, request }) => {
    const created = await request.post('/api/events', { data: { name: LONG_NAME, location: LONG_NAME, startDate: '2028-07-01', endDate: '2028-07-31', approximate: true, status: 'applied', priority: 1_000_000, attendance: 1_000_000, notes: `${'m'.repeat(200)}\n${'Très bon salon. '.repeat(299)}` } });
    const path = `/events/${(await readJson(created, hasId)).id}`;
    await expectCleanLayout(page, path);
    await page.setViewportSize(SIZES.phone);
    await page.getByRole('button', { name: 'Accepté' }).click();
    await expect(page.getByRole('button', { name: "Confirmer l'événement" })).toBeVisible();
    await ready(page);
    await expectCleanWidths(page, path);
});
