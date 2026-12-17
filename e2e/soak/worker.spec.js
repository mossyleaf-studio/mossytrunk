import { test, expect } from '../tests/support/test.js';
import { signIn } from '../tests/support/account.js';
import { createEvent, createProduct, createType, placeOrder } from '../tests/support/api.js';
import { unique } from '../tests/support/unique.js';

const BATCHES = Number(process.env.SOAK_BATCHES || 25);
const ROUNDS_PER_BATCH = 5;
const MEMORY_BOUND = 1024 * 1024;
const REFERENCE_URLS = ['/api/products', '/api/product-types', '/api/events', '/api/orders', '/api/discount-rules', '/api/supplier-orders', '/api/sales-channels'];
const READ_URLS = [...REFERENCE_URLS, '/api/dashboard', '/api/planning'];
const PAGES = ['/dashboard', '/products', '/orders', '/events'];
const COUNTED = ['get', 'post'];

let requests = 0;

const counted = (context) =>
    new Proxy(context, {
        get(target, property) {
            if (COUNTED.includes(property)) requests += 1;
            const value = target[property];
            return typeof value === 'function' ? value.bind(target) : value;
        },
    });

async function getJson(context, url) {
    const response = await context.get(url);
    expect(response.status(), url).toBe(200);
    return response.json();
}

async function references(context) {
    const bodies = {};
    for (const url of REFERENCE_URLS) bodies[url] = await getJson(context, url);
    return bodies;
}

async function writeThenRead(account, others) {
    const type = await createType(account.context);
    const product = await createProduct(account.context, { type, buyingPrice: 100 });
    const event = await createEvent(account.context);
    await placeOrder(account.context, `${event.startDate}T10:00`, [{ product }]);
    const refused = await account.context.post('/api/products', { data: { name: '', sellingPrice: 400, variants: [], typeId: type.id } });
    expect(refused.status(), `${account.name} refused product`).toBe(422);
    account.productIds.add(product.id);

    const listed = new Set((await getJson(account.context, '/api/products')).map((listedProduct) => listedProduct.id));
    expect(listed.has(product.id), `${account.name} sees its new product`).toBe(true);
    for (const other of others) {
        for (const id of other.productIds) expect(listed.has(id), `${account.name} must not see a product of ${other.name}`).toBe(false);
    }

    for (const url of READ_URLS) await getJson(account.context, url);
    for (const page of PAGES) expect((await account.context.get(page)).status(), page).toBe(200);
}

test('a never-restarted worker neither leaks nor keeps per-request state', async ({ browser, playwright, laneURL, request, locale }) => {
    const page = await browser.newPage({ baseURL: laneURL, locale, storageState: undefined });
    await signIn(page, 'e2e-soak', { email: 'e2e-soak@mossytrunk.local', mossytrunk_workspace: 'E2E Soak' });
    const storageState = await page.context().storageState();
    await page.context().close();
    const second = await playwright.request.newContext({ baseURL: laneURL, storageState, extraHTTPHeaders: { 'Accept-Language': locale } });

    const accounts = [
        { name: 'e2e', context: counted(request), productIds: new Set() },
        { name: 'e2e-soak', context: counted(second), productIds: new Set() },
    ];

    for (const account of accounts) {
        const type = await createType(account.context);
        const product = await createProduct(account.context, { type, buyingPrice: 100 });
        const event = await createEvent(account.context);
        await placeOrder(account.context, `${event.startDate}T10:00`, [{ product }]);
    }
    expect((await request.post('/_e2e/baseline', { maxRedirects: 0 })).status()).toBe(204);

    const before = [];
    for (const account of accounts) before.push(await references(account.context));

    const readings = [];
    for (let batch = 1; batch <= BATCHES; batch += 1) {
        for (let round = 0; round < ROUNDS_PER_BATCH; round += 1) {
            for (const account of accounts) {
                await writeThenRead(account, accounts.filter((other) => other !== account));
            }
        }
        expect((await request.post('/_e2e/rollback', { maxRedirects: 0 })).status()).toBe(204);
        for (const account of accounts) account.productIds.clear();
        readings.push((await getJson(request, '/_e2e/memory')).bytes);
        console.log(`batch ${batch}/${BATCHES} · ${requests.toLocaleString('fr-FR')} requests · worker memory ${Math.round(readings.at(-1) / 1024).toLocaleString('fr-FR')} KB`);
    }

    for (const [index, account] of accounts.entries()) {
        const after = await references(account.context);
        for (const url of REFERENCE_URLS) expect(after[url], `${account.name} ${url}`).toEqual(before[index][url]);
    }

    const growth = readings.at(-1) - readings[0];
    const perBatch = readings.map((bytes, index) => `batch ${index + 1}: ${Math.round(bytes / 1024)} KB`).join(', ');
    expect(growth, `worker memory grew by ${Math.round(growth / 1024)} KB after the warm-up batch (bound ${MEMORY_BOUND / 1024} KB): ${perBatch}`).toBeLessThanOrEqual(MEMORY_BOUND);
    await second.dispose();
});
