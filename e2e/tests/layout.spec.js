import { test } from './support/test.js';
import { expectCleanLayout } from './support/layout.js';
import { expectAccessible } from './support/accessibility.js';

const PAGES = ['/dashboard', '/events', '/planning', '/products', '/designs', '/orders', '/supplier-orders', '/channels', '/discounts', '/reports/products', '/accounting', '/settings'];

for (const path of PAGES) {
    test(`nothing is cut off and nothing serious for axe on ${path}`, async ({ page }) => {
        await expectCleanLayout(page, path);
        await expectAccessible(page, path);
    });
}
