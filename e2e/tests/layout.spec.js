import { test, expect } from './support/test.js';
import { expectCleanLayout, expectCleanWidths, SIZES } from './support/layout.js';
import { createEvent, createProduct, createCategory, createWorstCase, placeOrder, LONG_NAME } from './support/api.js';
import { unique } from './support/unique.js';
import { measureLayout } from './support/measure.js';
import { expectAccessible } from './support/accessibility.js';

const PAGES = ['/dashboard', '/events', '/planning', '/products', '/designs', '/orders', '/supplier-orders', '/channels', '/commissions', '/customers', '/discounts', '/reports/products', '/accounting', '/settings'];

for (const path of PAGES) {
    test(`nothing is cut off and nothing serious for axe on ${path}`, async ({ page, request }) => {
        await createWorstCase(request);
        await expectCleanLayout(page, path);
        await expectAccessible(page, path);
    });
}

const DETAIL_PAGES = ['product', 'upcoming event', 'past event', 'order check', 'stock check', 'order', 'supplier order', 'design', 'commission', 'sales channel'];

for (const name of DETAIL_PAGES) {
    test(`nothing is cut off on the ${name} page`, async ({ page, request }) => {
        const paths = await createWorstCase(request);
        await expectCleanLayout(page, paths[name]);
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
    await page.goto('/orders');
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
    await page.waitForLoadState('networkidle');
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
    await dialog.getByRole('combobox', { name: 'Fournisseur' }).click();
    const option = page.getByRole('option', { name: supplier }).getByText(supplier);
    expect(await option.evaluate((text) => text.scrollWidth - text.clientWidth)).toBeLessThanOrEqual(0);
});

test('the receipt of the dashboard holds its hints in English on a phone', async ({ page, request }) => {
    await createWorstCase(request);
    await request.put('/api/me/language', { data: { language: 'en' } });
    await page.setViewportSize(SIZES.phone);
    await page.goto('/dashboard');
    await page.waitForLoadState('networkidle');
    await expect(page.getByText('12.17%').first()).toBeVisible();
    expect((await page.evaluate(measureLayout)).filter((fault) => /receipt/.test(fault.element))).toEqual([]);
});

const AT_EACH_WIDTH = [390, 1024, 1280, 1440].map((width) => ({ width, height: 900 }));

const splitWords = (element) => {
    const texts = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    const range = document.createRange();
    const broken = [];
    while (texts.nextNode()) {
        for (const word of texts.currentNode.textContent.matchAll(/\S+/g)) {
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
    await page.goto(`/events/${event.id}/stock-check`);
    expect(await page.getByRole('cell', { name: product.displayName }).evaluate(splitWords)).toEqual([]);
});

test('a supplier order movement of a product keeps its words whole on a phone', async ({ page, request }) => {
    const category = await createCategory(request, unique('Affiche'), { variants: ['Naturel (manquant)'] });
    const product = await createProduct(request, { name: unique('Affiche'), category, variants: ['Naturel (manquant)'] });
    const supplier = await (await request.post('/api/suppliers', { data: { name: unique('Imprimerie Coopérative') } })).json();
    const order = await (await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', lines: [{ productId: product.id, variant: 'Naturel (manquant)', quantity: 500, totalPrice: 123_456 }] } })).json();
    const { lines } = await (await request.get(`/api/supplier-orders/${order.id}`)).json();
    expect((await request.post(`/api/supplier-orders/${order.id}/reception`, { data: { lines: [{ lineId: lines[0].id, received: 500 }] } })).ok()).toBe(true);
    const row = page.locator('.product-movements').getByRole('row').filter({ hasText: 'Commande fournisseur' });
    for (const viewport of AT_EACH_WIDTH) {
        await page.setViewportSize(viewport);
        await page.goto(`/products/${product.id}`);
        expect(await row.evaluate(splitWords), `${viewport.width} px`).toEqual([]);
    }
});

test('ordinary expense labels of a past event keep their words whole on a computer', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: '2026-03-07' });
    const labels = ['Emplacement du stand des bénévoles', 'Hébergement et restauration'];
    for (const [index, label] of labels.entries()) {
        await request.post(`/api/events/${event.id}/expenses`, { data: { label, amount: [2_500, 1_200_000][index] } });
    }
    for (const viewport of AT_EACH_WIDTH.slice(2)) {
        await page.setViewportSize(viewport);
        await page.goto(`/events/${event.id}`);
        for (const label of labels) {
            expect(await page.getByRole('cell', { name: label, exact: true }).evaluate(splitWords), `${viewport.width} px`).toEqual([]);
        }
        await expect(page.locator('.expense-list thead'), `${viewport.width} px`).toHaveCSS('display', 'table-header-group');
        expect(await page.locator('.expense-list table').evaluate((table) => table.parentElement.scrollWidth - table.parentElement.clientWidth), `${viewport.width} px`).toBeLessThanOrEqual(0);
    }
});

test('an ordinary supplier name keeps its words whole in the list of supplier orders', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Badge') });
    const supplier = await (await request.post('/api/suppliers', { data: { name: 'Imprimerie Typographique Flamande' } })).json();
    await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', lines: [{ productId: product.id, variant: null, quantity: 5, totalPrice: 500 }] } });
    for (const viewport of AT_EACH_WIDTH) {
        await page.setViewportSize(viewport);
        await page.goto('/supplier-orders');
        expect(await page.getByRole('cell', { name: supplier.name }).evaluate(splitWords), `${viewport.width} px`).toEqual([]);
    }
});

test('ordinary figures keep their full size on a computer', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Badge'), sellingPrice: 650_000 });
    const event = await createEvent(request, { startDate: '2026-03-07' });
    await placeOrder(request, `${event.startDate}T10:00`, [{ product }]);
    await page.setViewportSize(AT_EACH_WIDTH[2]);
    await page.goto('/dashboard');
    await expect(page.locator('.receipt__result')).toHaveCSS('font-size', '52px');
    await page.goto('/accounting');
    await expect(page.locator('.period-ledger__amount').filter({ hasText: '6 500' })).toHaveCSS('font-size', '15px');
});

test('a table that scrolls sideways scrolls with the keyboard', async ({ page, request }) => {
    await createWorstCase(request);
    await page.setViewportSize(SIZES.phone);
    await page.goto('/reports/products');
    await page.waitForLoadState('networkidle');
    const area = page.getByRole('group', { name: 'Tableau à faire défiler' }).first();
    await area.focus();
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => area.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
});

const scrollsVertically = () => [...document.querySelectorAll('body *')]
    .filter((element) => !element.closest('.app-layout__sidebar, [role="dialog"], [role="alertdialog"], textarea, select') && ['auto', 'scroll'].includes(getComputedStyle(element).overflowY) && element.scrollHeight > element.clientHeight + 1)
    .map((element) => `${element.tagName.toLowerCase()}.${[...element.classList].join('.')}`);

const LONG_LISTS = ['/products', '/orders', '/supplier-orders'];

for (const [size, viewport] of Object.entries({ desktop: SIZES.desktop, phone: SIZES.phone })) {
    test(`long lists scroll with the page and not inside it at ${size} size`, async ({ page, request }) => {
        const category = await createCategory(request);
        const products = await Promise.all(Array.from({ length: 25 }, () => createProduct(request, { name: unique('Badge'), category })));
        const event = await createEvent(request);
        for (const [index, product] of products.entries()) {
            await placeOrder(request, `${event.startDate}T10:${String(index).padStart(2, '0')}`, [{ product }]);
        }
        const supplier = await (await request.post('/api/suppliers', { data: { name: unique('Atelier') } })).json();
        for (let day = 1; day <= 25; day += 1) {
            await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: `2026-09-${String(day).padStart(2, '0')}`, lines: [{ productId: products[0].id, variant: null, quantity: 5, totalPrice: 500 }] } });
        }

        await page.setViewportSize(viewport);
        for (const path of LONG_LISTS) {
            await page.goto(path === '/orders' ? `/orders?event=${event.id}` : path);
            await page.waitForLoadState('networkidle');
            await expect(page.getByRole('table').first(), path).toBeVisible();
            expect(await page.evaluate(() => document.documentElement.scrollHeight > window.innerHeight), `${path} overflows the window`).toBe(true);
            expect(await page.evaluate(scrollsVertically), path).toEqual([]);
        }
    });
}

for (const path of PAGES) {
    test(`no element scrolls vertically inside the page on ${path}`, async ({ page }) => {
        await page.goto(path);
        await page.waitForLoadState('networkidle');
        expect(await page.evaluate(scrollsVertically)).toEqual([]);
    });
}
