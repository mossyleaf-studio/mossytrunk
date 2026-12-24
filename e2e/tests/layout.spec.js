import { test, expect } from './support/test.js';
import { expectCleanLayout, SIZES } from './support/layout.js';
import { createEvent, createProduct, createCategory, createWorstCase, placeOrder } from './support/api.js';
import { unique } from './support/unique.js';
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
