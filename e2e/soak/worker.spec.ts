import { checked, hasId, isNumber, listOf, present, shaped } from '../tests/support/json.ts';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from '../tests/support/test.ts';
import { signIn } from '../tests/support/account.ts';
import { createEvent, createProduct, createCategory, placeOrder } from '../tests/support/api.ts';

const BATCHES = Number(process.env['SOAK_BATCHES'] || 25);
const ROUNDS_PER_BATCH = 5;
const MEMORY_BOUND = 1024 * 1024;
const REFERENCE_URLS = ['/api/products', '/api/products/choices', '/api/categories', '/api/events', '/api/orders', '/api/discount-rules', '/api/supplier-orders', '/api/sales-channels'];
const READ_URLS = [...REFERENCE_URLS, '/api/dashboard', '/api/planning'];
const PAGES = ['/dashboard', '/products', '/orders', '/events'];
const COUNTED = new Set<string | symbol>(['get', 'post']);

type Account = { name: string; context: APIRequestContext; productIds: Set<string> };

let requests = 0;

const counted = (context: APIRequestContext) =>
    new Proxy(context, {
        get(target, property): unknown {
            if (COUNTED.has(property)) requests += 1;
            const value: unknown = Reflect.get(target, property);
            return typeof value === 'function' ? value.bind(target) : value;
        },
    });

async function getJson(context: APIRequestContext, url: string) {
    const response = await context.get(url);
    expect(response.status(), url).toBe(200);
    const body: unknown = await response.json();
    return body;
}

async function references(context: APIRequestContext) {
    const bodies: Record<string, unknown> = {};
    for (const url of REFERENCE_URLS) bodies[url] = await getJson(context, url);
    return bodies;
}

async function writeThenRead(account: Account, others: Account[]) {
    const category = await createCategory(account.context);
    const product = await createProduct(account.context, { category, buyingPrice: 100 });
    const event = await createEvent(account.context);
    await placeOrder(account.context, `${event.startDate}T10:00`, [{ product }]);
    const refused = await account.context.post('/api/products', { data: { name: '', sellingPrice: 400, variants: [], categoryId: category.id } });
    expect(refused.status(), `${account.name} refused product`).toBe(422);
    account.productIds.add(product.id);

    const listed = new Set(checked(await getJson(account.context, '/api/products'), listOf(hasId), '/api/products').map((listedProduct) => listedProduct.id));
    expect(listed.has(product.id), `${account.name} sees its new product`).toBe(true);
    for (const other of others) {
        for (const id of other.productIds) expect(listed.has(id), `${account.name} must not see a product of ${other.name}`).toBe(false);
    }

    for (const url of READ_URLS) await getJson(account.context, url);
    for (const page of PAGES) expect((await account.context.get(page)).status(), page).toBe(200);
}

test('a never-restarted worker neither leaks nor keeps per-request state', async ({ browser, playwright, laneURL, request, locale }) => {
    const language = present(locale, 'the locale of the soak run');
    const page = await browser.newPage({ baseURL: laneURL, locale: language, storageState: { cookies: [], origins: [] } });
    await signIn(page, 'e2e-soak', { email: 'e2e-soak@mossytrunk.local', mossytrunk_workspace: 'E2E Soak' });
    const storageState = await page.context().storageState();
    await page.context().close();
    const second = await playwright.request.newContext({ baseURL: laneURL, storageState, extraHTTPHeaders: { 'Accept-Language': language } });

    const accounts: Account[] = [
        { name: 'e2e', context: counted(request), productIds: new Set() },
        { name: 'e2e-soak', context: counted(second), productIds: new Set() },
    ];

    for (const account of accounts) {
        const category = await createCategory(account.context);
        const product = await createProduct(account.context, { category, buyingPrice: 100 });
        const event = await createEvent(account.context);
        await placeOrder(account.context, `${event.startDate}T10:00`, [{ product }]);
    }
    expect((await request.post('/_e2e/baseline', { maxRedirects: 0 })).status()).toBe(204);

    const before = [];
    for (const account of accounts) before.push(await references(account.context));

    const readings: number[] = [];
    for (let batch = 1; batch <= BATCHES; batch += 1) {
        for (let round = 0; round < ROUNDS_PER_BATCH; round += 1) {
            for (const account of accounts) {
                await writeThenRead(account, accounts.filter((other) => other !== account));
            }
        }
        expect((await request.post('/_e2e/rollback', { maxRedirects: 0 })).status()).toBe(204);
        for (const account of accounts) account.productIds.clear();
        readings.push(checked(await getJson(request, '/_e2e/memory'), shaped({ bytes: isNumber }), '/_e2e/memory').bytes);
        console.log(`batch ${batch}/${BATCHES} · ${requests.toLocaleString('fr-FR')} requests · worker memory ${Math.round(present(readings.at(-1), 'a memory reading') / 1024).toLocaleString('fr-FR')} KB`);
    }

    for (const [index, account] of accounts.entries()) {
        const after = await references(account.context);
        for (const url of REFERENCE_URLS) expect(after[url], `${account.name} ${url}`).toEqual(before[index]?.[url]);
    }

    const growth = present(readings.at(-1), 'a memory reading') - present(readings[0], 'a memory reading');
    const perBatch = readings.map((bytes, index) => `batch ${index + 1}: ${Math.round(bytes / 1024)} KB`).join(', ');
    expect(growth, `worker memory grew by ${Math.round(growth / 1024)} KB after the warm-up batch (bound ${MEMORY_BOUND / 1024} KB): ${perBatch}`).toBeLessThanOrEqual(MEMORY_BOUND);
    await second.dispose();
});
