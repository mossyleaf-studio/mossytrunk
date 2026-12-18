import { test, expect } from './support/test.js';
import { expectCleanLayout } from './support/layout.js';
import { expectAccessible } from './support/accessibility.js';

const PAGES = ['/dashboard', '/events', '/planning', '/products', '/designs', '/orders', '/supplier-orders', '/channels', '/discounts', '/reports/products', '/accounting', '/settings'];

for (const path of PAGES) {
    test(`nothing is cut off and nothing serious for axe on ${path}`, async ({ page }) => {
        await expectCleanLayout(page, path);
        await expectAccessible(page, path);
    });
}

const scrollsVertically = () => [...document.querySelectorAll('body *')]
    .filter((element) => !element.closest('.app-layout__sidebar, [role="dialog"], [role="alertdialog"], textarea, select') && ['auto', 'scroll'].includes(getComputedStyle(element).overflowY) && element.scrollHeight > element.clientHeight + 1)
    .map((element) => `${element.tagName.toLowerCase()}.${[...element.classList].join('.')}`);

for (const path of PAGES) {
    test(`no element scrolls vertically inside the page on ${path}`, async ({ page }) => {
        await page.goto(path);
        await page.waitForLoadState('networkidle');
        expect(await page.evaluate(scrollsVertically)).toEqual([]);
    });
}
