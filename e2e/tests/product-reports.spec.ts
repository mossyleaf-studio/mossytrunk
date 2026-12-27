import type { Locator } from '@playwright/test';
import { isNumber, isText, listOf, nullable, present, readJson, shaped } from './support/json.ts';
import { boxOf } from './support/box.ts';
import type { APIRequestContext, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { load } from './support/layout.ts';
import { unique } from './support/unique.ts';
import { choose } from './support/select.ts';
import { arrangeSeason, PAST_YEAR, YEAR } from './support/season.ts';
import { createDiscountRule, createEvent, createProduct, createCategory, placeOrder, restock } from './support/api.ts';

test('the product report ranks what sold and opens its decision sheet', async ({ page, request }) => {
    const event = await createEvent(request);
    const product = await createProduct(request, { name: unique('Carte'), sellingPrice: 500 });
    await restock(request, product, { quantity: 20, totalPaid: 2_000 });
    await request.post('/api/orders', { data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: product.id, variant: null, quantity: 3 }] } });

    await page.goto(`/reports/products?period=${event.startDate.slice(0, 4)}`);
    const palmares = page.getByRole('region', { name: 'Palmarès' });
    await expect(page.getByText('Choisissez un produit')).toHaveCount(0);
    await expect(palmares.getByRole('group', { name: 'Classer par' })).toBeVisible();
    await expect(palmares.getByRole('heading')).toHaveCount(0);
    await palmares.getByRole('searchbox', { name: 'Rechercher un produit' }).fill(product.name);
    const select = palmares.getByRole('button', { name: `Voir le détail de ${product.displayName}` });
    const row = palmares.getByRole('row').filter({ hasText: product.displayName });
    await expect(row).toContainText('15,00');
    await expect(select).toHaveAttribute('aria-pressed', 'false');
    const cells = await row.locator('td, button').evaluateAll((parts) => parts.filter((part) => part.textContent.trim() !== '').map((part) => { const box = part.getBoundingClientRect(); return box.top + box.height / 2; }));
    expect(cells.length).toBeGreaterThanOrEqual(3);
    expect(Math.max(...cells) - Math.min(...cells)).toBeLessThan(4);
    await select.click();
    await expect(select).toHaveAttribute('aria-pressed', 'true');

    await expect(page).toHaveURL(/product=/);
    const sheet = page.getByRole('article', { name: product.displayName });
    await expect(sheet.getByRole('link', { name: 'Page du produit' })).toBeVisible();
    await expect(sheet.getByRole('region', { name: 'Pourquoi ce verdict' })).toBeVisible();
    const receipt = sheet.getByRole('region', { name: "D'où vient la marge" });
    await expect(receipt).toContainText('15,00');
    await expect(receipt).toContainText('3,00');
    await expect(receipt).toContainText('12,00');
    await expect(sheet.getByRole('region', { name: "Où il s'est vendu" })).toContainText(event.name);
    await expect(sheet.getByRole('region', { name: 'Ventes par mois' })).toHaveCount(0);
    await expect(sheet.getByRole('region', { name: 'Remises' })).toHaveCount(0);

    await sheet.getByRole('button', { name: 'Fermer le détail' }).click();
    await expect(page).not.toHaveURL(/product=/);
    await expect(sheet).toHaveCount(0);
});

for (const width of [1440, 1280, 1024, 390]) {
    test(`the palmarès with its sheet open does not overflow at ${width} wide`, async ({ page, request }) => {
        const event = await createEvent(request);
        const product = await createProduct(request, { name: unique(width === 390 ? 'Aquarelle originale Wanderlustkalender' : 'Carte'), sellingPrice: 500 });
        await restock(request, product, { quantity: 20, totalPaid: 2_000 });
        await request.post('/api/orders', { data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: product.id, variant: null, quantity: 3 }] } });
        await page.setViewportSize({ width, height: 900 });

        await page.goto(`/reports/products?period=${event.startDate.slice(0, 4)}&product=${product.id}`);
        await expect(page.getByRole('article', { name: product.displayName })).toBeVisible();
        const palmares = page.getByRole('region', { name: 'Palmarès' });
        const margin = palmares.getByRole('button', { name: 'Marge', exact: true });
        await expect(margin).toBeVisible();
        await margin.scrollIntoViewIfNeeded();
        const box = await boxOf(margin);
        expect(box.x + box.width).toBeLessThanOrEqual(width);
        const name = palmares.locator('.palmares__name').filter({ hasText: product.displayName });
        expect(await name.evaluate((span) => span.clientWidth > 0 && span.scrollWidth <= span.clientWidth)).toBe(true);
        const [units = NaN, rate = NaN] = await palmares.locator('.palmares__head :is(.palmares__units, .palmares__rate)').evaluateAll((spans) => spans.map((span) => span.getBoundingClientRect().left));
        expect(units).toBeLessThan(rate);
        const rowUnits = await palmares.locator('.palmares__row .palmares__units').first().evaluate((span) => span.getBoundingClientRect().left);
        expect(Math.abs(rowUnits - units)).toBeLessThan(2);
        const brokenWords = await name.evaluate((button) => [...(button.textContent ?? '').matchAll(/\S+/g)].filter((word) => {
            const range = document.createRange();
            const label = button.firstChild;
                if (!label) throw new Error('The button has no text');
                range.setStart(label, word.index);
            range.setEnd(label, word.index + word[0].length);
            return range.getClientRects().length > 1;
        }).map((word) => word[0]));
        expect(brokenWords).toEqual([]);
        const cutHeaders = (region: Locator) => region.locator('.palmares__head th:visible').evaluateAll((cells) => cells.filter((cell) => !cell.matches('.palmares__rank') && cell.scrollWidth > cell.clientWidth).map((cell) => cell.textContent));
        expect(await cutHeaders(palmares)).toEqual([]);
        if (width === 390) {
            await palmares.getByRole('button', { name: 'Articles vendus', exact: true }).click();
            expect(await cutHeaders(palmares)).toEqual([]);
            await page.context().addCookies([{ name: 'locale', value: 'en', url: page.url() }]);
            await page.reload();
            const english = page.getByRole('region', { name: 'Best sellers' });
            await english.getByRole('button', { name: 'Items sold', exact: true }).click();
            expect(await cutHeaders(english)).toEqual([]);
            await page.setViewportSize({ width, height: 400 });
            const headTop = await english.evaluate((region) => {
                const row = region.querySelector('.palmares__row:last-child');
                document.body.style.paddingBottom = '100vh';
                if (!row) throw new Error('There is no row to scroll to');
                window.scrollBy(0, row.getBoundingClientRect().top - 10);
                return region.querySelector('.palmares__head')?.getBoundingClientRect().top ?? NaN;
            });
            expect(Math.abs(headTop)).toBeLessThan(2);
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    });
}

test('the report tells what sold at full price from what sold discounted', async ({ page, request }) => {
    const event = await createEvent(request);
    const product = await createProduct(request, { name: unique('Carte'), sellingPrice: 400 });
    await restock(request, product, { quantity: 20, totalPaid: 2_000 });
    await createDiscountRule(request, {
        name: unique('3 cartes pour 10 €'),
        conditions: [{ quantity: 3, targets: [{ kind: 'product', id: product.id }] }],
        action: { kind: 'fixedPrice', value: 1_000 },
    });
    await placeOrder(request, `${event.startDate}T10:00`, [{ product, quantity: 3 }]);
    await placeOrder(request, `${event.startDate}T11:00`, [{ product, quantity: 2 }]);

    const year = event.startDate.slice(0, 4);
    const analysis = await readAnalysis(request, year);
    const row = present(analysis.products.find((candidate) => candidate.id === product.id), 'the row of the product');
    expect(row.fullPriceUnits).toBe(2);
    expect(row.discountedUnits).toBe(3);
    expect(analysis.totals.discountedUnits).toBe(3);

    await page.goto(`/reports/products?period=${year}`);
    const palmares = page.getByRole('region', { name: 'Palmarès' });
    await palmares.getByRole('searchbox', { name: 'Rechercher un produit' }).fill(product.name);
    await palmares.getByRole('button', { name: 'Articles vendus', exact: true }).click();
    const palmaresRow = palmares.getByRole('row').filter({ has: page.getByRole('button', { name: `Voir le détail de ${product.displayName}` }) });
    await expect(palmaresRow).toContainText(/\b5\b/);
    await expect(palmaresRow.locator('.palmares__rate')).not.toBeEmpty();
    await expect(palmares.getByText('Au plein tarif')).toBeVisible();

    await palmaresRow.click();
    const receipt = page.getByRole('article', { name: product.displayName }).getByRole('region', { name: "D'où vient la marge" });
    await expect(receipt).toContainText('5 vendus : 2 au plein tarif, 3 remisés');
    await expect(receipt).toContainText(money(row.gross));
    await expect(receipt).toContainText(money(row.discount));
    await expect(receipt).toContainText(money(row.revenue));
});

const money = (cents: number | null) => (present(cents, 'an amount') / 100).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const pace = (value: number | null) => present(value, 'a pace').toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
const percent = (value: number) => new RegExp(`${value}\\s+%`);

type Judged = { id: string; categoryId: string; fullPriceUnits: number; discountedUnits: number; units: number; exposure: number; ordersSinceArrival: number; per100Orders: number | null; gross: number; discount: number; revenue: number; cost: number; margin: number; unitMargin: number | null };
type JudgedCategory = { id: string; popularFrom: number | null; averagePace: number | null; unitMarginFrom: number | null; averageUnitMargin: number | null };
type Analysis = {
    products: Judged[];
    categories: JudgedCategory[];
    totals: { discountedUnits: number };
    rules: { enoughOrders: number; popularPercent: number; profitablePercent: number; classAPercent: number; classBPercent: number };
    busiestEvent: { name: string; orders: number } | null;
};

const isAnalysis = shaped<Analysis>({
    products: listOf(shaped<Judged>({ id: isText, categoryId: isText, fullPriceUnits: isNumber, discountedUnits: isNumber, units: isNumber, exposure: isNumber, ordersSinceArrival: isNumber, per100Orders: nullable(isNumber), gross: isNumber, discount: isNumber, revenue: isNumber, cost: isNumber, margin: isNumber, unitMargin: nullable(isNumber) })),
    categories: listOf(shaped<JudgedCategory>({ id: isText, popularFrom: nullable(isNumber), averagePace: nullable(isNumber), unitMarginFrom: nullable(isNumber), averageUnitMargin: nullable(isNumber) })),
    totals: shaped({ discountedUnits: isNumber }),
    rules: shaped<Analysis['rules']>({ enoughOrders: isNumber, popularPercent: isNumber, profitablePercent: isNumber, classAPercent: isNumber, classBPercent: isNumber }),
    busiestEvent: nullable(shaped({ name: isText, orders: isNumber })),
});

async function readAnalysis(request: APIRequestContext, period = YEAR) {
    const response = await request.get(`/api/reports/products/analysis?period=${period}`);
    expect(response.status()).toBe(200);
    return readJson(response, isAnalysis);
}

const openHow = async (scope: Locator) => {
    await scope.getByRole('button', { name: /Comment c.est calculé/ }).click();
};

test.describe('decision sheet', () => {
    test.use({ viewport: { width: 1600, height: 1000 } });

    test('the sheet says why a product got its verdict with its own figures and receipt, and gives none on a past period', async ({ page, request }) => {
        const { star, late, cheap, expo } = await arrangeSeason(request);
        const analysis = await readAnalysis(request);
        const row = present(analysis.products.find((candidate) => candidate.id === star.id), 'the row of the star');
        const category = present(analysis.categories.find((candidate) => candidate.id === row.categoryId), 'the category of the star');

        await page.goto(`/reports/products?period=${YEAR}&view=decisions&product=${star.id}`);
        const sheet = page.getByRole('article', { name: star.name });
        await expect(sheet.getByRole('link', { name: 'Page du produit' })).toHaveAttribute('href', `/products/${star.id}`);
        await expect(sheet).toContainText('À réassortir');
        await expect(sheet).toContainText("Il se vend bien");
        await expect(sheet).toContainText(`${row.ordersSinceArrival} commandes depuis son arrivée`);
        await expect(sheet).toContainText(`${row.units} vendus sur ${row.exposure} commandes`);
        await expect(sheet).toContainText(pace(row.per100Orders));

        const why = sheet.getByRole('region', { name: 'Pourquoi ce verdict' });
        await expect(why).toContainText(String(analysis.rules.enoughOrders));
        await expect(why).toContainText(pace(category.popularFrom));
        await expect(why).toContainText(pace(category.averagePace));
        await expect(why).toContainText(percent(analysis.rules.popularPercent));
        await expect(why).toContainText(money(category.unitMarginFrom));
        await expect(why).toContainText(money(category.averageUnitMargin));
        await expect(why).toContainText(percent(analysis.rules.profitablePercent));
        await expect(why).toContainText('Classe A');
        await expect(why).toContainText(present(analysis.busiestEvent, 'the busiest event').name);
        await expect(why).toContainText(String(present(analysis.busiestEvent, 'the busiest event').orders));

        const receipt = sheet.getByRole('region', { name: "D'où vient la marge" });
        await expect(receipt).toContainText(money(row.gross));
        await expect(receipt).toContainText(money(row.discount));
        await expect(receipt).toContainText(money(row.revenue));
        await expect(receipt).toContainText(money(row.cost));
        await expect(receipt).toContainText(money(row.margin));
        await expect(receipt).toContainText(money(row.unitMargin));

        const where = sheet.getByRole('region', { name: "Où il s'est vendu" });
        await expect(where.getByRole('row').filter({ hasText: expo.name })).toContainText('50');

        await page.goto(`/reports/products?period=${YEAR}&view=decisions&product=${late.id}`);
        const lateSheet = page.getByRole('article', { name: late.name });
        await expect(lateSheet).toContainText('Trop tôt');
        await expect(lateSheet.getByRole('region', { name: "Où il s'est vendu" }).getByRole('row').filter({ hasText: expo.name })).toContainText('—');

        await page.goto(`/reports/products?period=${PAST_YEAR}&view=decisions&product=${cheap.id}`);
        const pastSheet = page.getByRole('article', { name: cheap.name });
        await expect(pastSheet).toContainText('Cette période est terminée');
        await expect(pastSheet.getByRole('region', { name: "D'où vient la marge" })).toBeVisible();
        await expect(pastSheet).not.toContainText('À réassortir');
        await expect(pastSheet).not.toContainText('À arrêter');
        await expect(pastSheet).not.toContainText('Épuisé');
    });
});

test.describe('decisions', () => {
    test.use({ viewport: { width: 1600, height: 1000 } });

    test('the decisions view gives each product a verdict, filters by verdict and keeps its state in the URL', async ({ page, request }) => {
        const { star, cheap, rare, unsold, late } = await arrangeSeason(request);

        await page.goto(`/reports/products?period=${YEAR}`);
        await page.getByRole('group', { name: 'Vue' }).getByRole('button', { name: 'Décisions' }).click();
        await expect(page).toHaveURL(/view=decisions/);

        const decisions = page.getByRole('region', { name: 'Décisions' });
        const tiles = decisions.getByRole('group', { name: 'Verdict' });
        const tile = (name: string) => tiles.getByRole('button', { name: new RegExp(name) });
        await expect(tile('Tous')).toContainText('6');
        await expect(tile('À réassortir')).toContainText('1');
        await expect(tile('À arrêter')).toContainText('2');
        await expect(tile('Prix à revoir')).toContainText('1');
        await expect(tile('À garder')).toContainText('1');
        await expect(tile('Trop tôt')).toContainText('1');
        await expect(tile('À surveiller')).toBeDisabled();

        const row = (product: { name: string }) => decisions.getByRole('row').filter({ has: page.getByRole('button', { name: `Voir le détail de ${product.name}` }) });
        await expect(row(star)).toContainText('À réassortir');
        await expect(row(star)).toContainText('80');
        await expect(row(star)).toContainText('200,00');
        await expect(row(star)).toContainText('Épuisé');
        await expect(row(cheap)).toContainText('Prix à revoir');
        await expect(row(late)).toContainText('Trop tôt');
        const strip = (product: { name: string }) => row(product).getByRole('cell').last();
        await expect(strip(late)).toContainText('—');
        await expect(strip(star)).not.toContainText('—');

        await tile('À arrêter').click();
        await expect(page).toHaveURL(/decisionsVerdict=discontinue/);
        await expect(row(rare)).toBeVisible();
        await expect(row(unsold)).toBeVisible();
        await expect(row(star)).toHaveCount(0);

        await decisions.getByRole('searchbox', { name: 'Rechercher un produit' }).fill(unsold.name);
        await expect(row(rare)).toHaveCount(0);
        await decisions.getByRole('columnheader', { name: 'Vendus' }).getByRole('button').click();
        await expect(page).toHaveURL(/decisionsSort=units/);

        await page.reload();
        await expect(tile('À arrêter')).toHaveAttribute('aria-pressed', 'true');
        await expect(row(unsold)).toBeVisible();
        await expect(row(rare)).toHaveCount(0);
        await expect(decisions.getByRole('columnheader', { name: 'Vendus' })).toHaveAttribute('aria-sort', 'descending');

        const search = decisions.getByRole('searchbox', { name: 'Rechercher un produit' });
        await search.fill('aucun produit de ce nom');
        await decisions.getByRole('button', { name: 'Effacer les filtres' }).press('Enter');
        await expect(search).toBeFocused();
        await expect(row(rare)).toBeVisible();
        await tile('À arrêter').click();
        await search.fill(unsold.name);

        await openHow(decisions);
        const analysis = await readAnalysis(request);
        await expect(decisions).toContainText(percent(analysis.rules.popularPercent));
        await expect(decisions).toContainText(percent(analysis.rules.profitablePercent));
        await expect(decisions).toContainText(percent(analysis.rules.classAPercent));
        await expect(decisions).toContainText(percent(analysis.rules.classBPercent));
        await expect(decisions).toContainText(String(analysis.rules.enoughOrders));
        await expect(decisions).toContainText(present(analysis.busiestEvent, 'the busiest event').name);

        const badge = row(unsold).getByText('À arrêter');
        await badge.scrollIntoViewIfNeeded();
        await badge.hover();
        await expect(badge).toHaveAccessibleDescription(/Aucune unité vendue sur la période/);

        await row(unsold).getByRole('button', { name: `Voir le détail de ${unsold.name}` }).click();
        await expect(page).toHaveURL(/product=/);
        await expect(page.getByRole('article', { name: unsold.name })).toBeVisible();

        await choose(page, page.getByRole('combobox', { name: 'Période' }), `Année ${PAST_YEAR}`);
        await expect(page).toHaveURL(/view=decisions/);
        await decisions.getByRole('searchbox', { name: 'Rechercher un produit' }).fill('');
        await expect(row(cheap)).toBeVisible();
        await expect(tiles).toHaveCount(0);
        await expect(decisions.getByRole('columnheader', { name: 'Verdict' })).toHaveCount(0);

        await page.goto(`/reports/products?period=${YEAR}&view=decisions&sort=valueOf`);
        await expect(row(star)).toBeVisible();
        await expect(decisions.getByRole('columnheader', { name: 'Marge', exact: true })).toHaveAttribute('aria-sort', 'descending');
    });
});

test.describe('views on the analysis', () => {
    test.use({ viewport: { width: 1600, height: 1000 } });

    const openView = async (page: Page, key: string, label: string, query = '') => {
        await page.goto(`/reports/products?period=${YEAR}${query}`);
        await page.getByRole('group', { name: 'Vue' }).getByRole('button', { name: label }).click();
        await expect(page).toHaveURL(new RegExp(`view=${key}`));
        return page.getByRole('region', { name: label, exact: true });
    };
    const select = (scope: Page | Locator, product: { name: string }) => scope.getByRole('button', { name: `Voir le détail de ${product.name}` });

    test('the concentration, matrix, stock and events views read the same season', async ({ page, request }) => {
        test.slow();
        const { category, star, cheap, pricey, rare, unsold, late, expo, market } = await arrangeSeason(request);

        await test.step('the concentration view says how many products bring the margin and opens a product from the curve', async () => {
            const view = await openView(page, 'concentration', 'Concentration');

            await expect(view).toContainText(/2 produits sur 6 apportent 89\s+% de la marge/);
            await expect(view).toContainText(/3 n.en apportent que 4\s+%/);
            for (const label of ['Classe A', 'Classe B', 'Classe C']) await expect(view).toContainText(label);
            await openHow(view);
            const { rules } = await readAnalysis(request);
            await expect(view).toContainText(percent(rules.classAPercent));
            await expect(view).toContainText(percent(rules.classBPercent));
            await expect(view).toContainText(/additionne la marge/);

            await select(view, star).focus();
            await expect(select(view, star)).toHaveAccessibleDescription(/200,00/);
            await expect(select(view, star)).toHaveAccessibleDescription(/classe A/);
            await select(view, cheap).focus();
            await expect(select(view, cheap)).toHaveAccessibleDescription(/classe C/);

            await select(view, pricey).click();
            await expect(page).toHaveURL(/product=/);
            await expect(select(view, pricey)).toHaveAttribute('aria-pressed', 'true');
            await expect(page.getByRole('article', { name: pricey.name })).toBeVisible();
        });

        await test.step('the matrix view places the judged products of a category and lists the others apart', async () => {
            const view = await openView(page, 'matrix', 'Matrice');

            const panel = view.getByRole('region', { name: category.name });
            for (const product of [star, cheap, pricey, rare]) await expect(select(panel, product)).toBeVisible();
            for (const product of [unsold, late]) await expect(select(panel, product)).toHaveCount(0);
            for (const quadrant of ['Vedette', 'Cheval de trait', 'Énigme', 'Poids mort']) await expect(panel).toContainText(quadrant);
            await expect(panel).toContainText('13,3');
            await expect(panel).toContainText('2,00');
            const analysis = await readAnalysis(request);
            const stickers = present(analysis.categories.find((candidate) => candidate.id === category.id), 'the stickers');
            await expect(panel).toContainText(pace(stickers.popularFrom));
            await expect(panel).toContainText(pace(stickers.averagePace));
            await expect(panel).toContainText(percent(analysis.rules.popularPercent));
            await expect(panel).toContainText(money(stickers.unitMarginFrom));
            await expect(panel).toContainText(money(stickers.averageUnitMargin));
            await expect(panel).toContainText(percent(analysis.rules.profitablePercent));
            await openHow(view);

            const apart = view.getByRole('region', { name: 'Hors matrice' });
            await expect(select(apart, late)).toBeVisible();
            await expect(apart).toContainText('Trop tôt');
            await expect(select(apart, unsold)).toBeVisible();
            await expect(apart).toContainText('À arrêter');
            await expect(apart.getByRole('row').filter({ has: select(page, unsold) }).getByRole('cell').nth(2)).toHaveText('0');
            for (const product of [star, cheap, pricey, rare]) await expect(select(apart, product)).toHaveCount(0);

            await select(panel, cheap).click();
            await expect(page).toHaveURL(/product=/);
            await expect(select(panel, cheap)).toHaveAttribute('aria-pressed', 'true');
            await expect(page.getByRole('article', { name: cheap.name })).toBeVisible();

            await choose(page, page.getByRole('combobox', { name: 'Période' }), `Année ${PAST_YEAR}`);
            await expect(page).toHaveURL(/view=matrix/);
            await expect(view).toContainText('Cette période est terminée');
        });

        await test.step('the stock view shows how long each stock lasts, sorts it and has no stock reading on a past period', async () => {
            const view = await openView(page, 'stock', 'Stock');

            await expect(view).toContainText(expo.name);
            await expect(view).toContainText('100 commandes');
            await openHow(view);
            await expect(view).toContainText(`l'événement le plus chargé de la période, ${expo.name}`);
            await expect(view).toContainText('20 en stock × 160 commandes ÷ 10 vendus = 320 commandes');
            const item = (product: { name: string }) => view.getByRole('row').filter({ has: select(page, product) });
            await expect(item(star)).toContainText('Épuisé');
            const figures = async (product: { name: string }) => (await item(product).getByRole('cell').allTextContents()).slice(1, 3).map((text) => text.trim());
            expect(await figures(star)).toEqual(['80', '0']);
            expect(await figures(pricey)).toEqual(['10', '20']);
            await expect(item(pricey)).toContainText('tient 320 commandes');
            await expect(item(rare)).toContainText('tient 640 commandes');
            expect(await figures(unsold)).toEqual(['0', '10']);
            await expect(item(unsold)).not.toContainText('tient');
            await expect(view.getByRole('row').nth(1)).toContainText('Épuisé');

            await view.getByRole('group', { name: 'Classer par' }).getByRole('button', { name: 'Unités en stock' }).click();
            await expect(page).toHaveURL(/stockSort=onHand/);
            await expect(view.getByRole('row').nth(1)).toContainText(cheap.name);
            await page.reload();
            await expect(view.getByRole('row').nth(1)).toContainText(cheap.name);

            await select(view, pricey).click();
            await expect(page).toHaveURL(/product=/);
            await expect(page.getByRole('article', { name: pricey.name })).toBeVisible();

            await choose(page, page.getByRole('combobox', { name: 'Période' }), `Année ${PAST_YEAR}`);
            await expect(page).toHaveURL(/view=stock/);
            await expect(view.getByText(/tient \d+ commandes/)).toHaveCount(0);
            await expect(view.getByText('Épuisé')).toHaveCount(0);
            await expect(view).toContainText("Le stock se lit à aujourd'hui");
        });

        await test.step('the events view gives the units of each product at each event, a dash where it was not on sale', async () => {
            const view = await openView(page, 'events', 'Événements');

            const table = view.getByRole('table');
            await expect(table.getByRole('columnheader').filter({ has: page.getByRole('link', { name: expo.name }) })).toHaveCount(1);
            await expect(table.getByRole('link', { name: expo.name })).toHaveAttribute('href', `/events/${expo.id}`);
            await expect(table.getByRole('link', { name: market.name })).toHaveAttribute('href', `/events/${market.id}`);
            await expect(table.getByRole('columnheader', { name: /^Total/ })).toHaveCount(1);
            await expect(table.getByRole('columnheader', { name: /Hors événement/ })).toHaveCount(0);

            await openHow(view);
            await expect(view).toContainText(/le plus haut taux du tableau/);

            const cells = (product: { name: string }) => table.getByRole('row').filter({ has: select(page, product) }).getByRole('cell');
            await expect(cells(star).nth(0)).toContainText('50');
            await expect(cells(star).nth(1)).toContainText('30');
            await expect(cells(star).nth(2)).toContainText('80');
            await expect(cells(cheap).nth(0)).toContainText('40');
            await expect(cells(cheap).nth(1)).toContainText('20');
            await expect(cells(late).nth(0)).toContainText('—');
            await expect(cells(late).nth(1)).toContainText('8');
            await expect(cells(star).nth(0)).not.toContainText('—');

            await select(table, late).click();
            await expect(page).toHaveURL(/product=/);
            await expect(page.getByRole('article', { name: late.name })).toBeVisible();
        });
    });
});

test('the overview gives the figures of the period against the previous one, readable at every width', async ({ page, request }) => {
    const before = await createEvent(request, { startDate: '2040-03-14' });
    const after = await createEvent(request, { startDate: `${YEAR}-03-14` });
    const product = await createProduct(request, { name: unique('Carte'), sellingPrice: 500 });
    await restock(request, product, { quantity: 20, totalPaid: 2_000 });
    await placeOrder(request, `${before.startDate}T10:00`, [{ product, quantity: 1 }]);
    await placeOrder(request, `${after.startDate}T10:00`, [{ product, quantity: 3 }]);

    await page.goto(`/reports/products?period=${YEAR}`);
    const overview = page.getByRole('region', { name: "Vue d'ensemble" });
    const figure = (name: string) => overview.locator('dl > div').filter({ has: page.getByRole('term').filter({ hasText: name }) });
    await expect(figure('Marge')).toContainText('12,00');
    await expect(figure('Marge')).toContainText('+8,00');
    await expect(figure('Panier moyen')).toContainText('+10,00');
    await expect(overview.getByRole('link', { name: 'Résultat net au tableau de bord' })).toHaveAttribute('href', '/dashboard');
    await expect(overview.getByRole('row').filter({ hasText: 'Total' })).toContainText('15,00');

    for (const width of [1440, 1280, 390]) {
        await page.setViewportSize({ width, height: 900 });
        await expect(page.getByRole('group', { name: 'Vue' })).toBeVisible();
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        if (width > 390) expect((await boxOf(page.getByRole('group', { name: 'Vue' }))).y).toBeLessThan(900);
    }
});

test('the first column of a report table stays put under its header at 390 and 1280 wide', async ({ page, request }) => {
    test.slow();
    const { star } = await arrangeSeason(request);
    for (let day = 1; day <= 8; day++) {
        const event = await createEvent(request, { startDate: `${YEAR}-09-0${day}` });
        await placeOrder(request, `${event.startDate}T10:00`, [{ product: star }]);
    }

    for (const width of [390, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        for (const view of width === 390 ? ['events', 'decisions'] : ['events']) {
            await load(page, `/reports/products?period=${YEAR}&view=${view}`);
            const at = `${view} view at ${width} px`;
            const scroller = page.locator('.product-reports__wide .data-table__scroll--wide');
            const header = scroller.locator('thead tr > :first-child');
            const cell = scroller.locator('tbody tr > :first-child').first();
            await header.evaluate((corner: HTMLElement) => corner.scrollIntoView({ block: 'center' }));
            await scroller.evaluate((element) => { element.scrollLeft = element.scrollWidth; });
            expect(await scroller.evaluate((element) => element.scrollLeft), at).toBeGreaterThan(0);

            const left = await scroller.evaluate((element) => element.getBoundingClientRect().left);
            for (const pinned of [header, cell]) {
                expect(Math.abs(await pinned.evaluate((element) => element.getBoundingClientRect().left) - left), at).toBeLessThan(2);
                expect(await pinned.evaluate((element) => {
                    const box = element.getBoundingClientRect();
                    return [box.left + 2, box.left + box.width / 2, box.right - 2]
                        .every((x) => element.contains(document.elementFromPoint(x, box.top + box.height / 2)));
                }), at).toBe(true);
            }

            expect(await header.evaluate((corner: HTMLElement) => (corner.closest('.data-table__scroll')?.clientWidth ?? NaN) - corner.offsetWidth - (corner.nextElementSibling instanceof HTMLElement ? corner.nextElementSibling.offsetWidth : NaN)), at).toBeGreaterThanOrEqual(0);
            if (width === 390) {
                expect(await cell.locator('button').evaluate((button: HTMLElement) => button.offsetWidth), at).toBeGreaterThanOrEqual(96);
            }

            const control = scroller.locator('tbody tr > :nth-child(2) [tabindex]').first();
            await control.focus();
            const edge = await header.evaluate((corner: HTMLElement) => corner.getBoundingClientRect().right);
            expect(await control.evaluate((element) => element.getBoundingClientRect().left), at).toBeGreaterThanOrEqual(edge - 1);
            await scroller.evaluate((element) => { element.scrollLeft = element.scrollWidth; });
            await cell.locator('button').focus();
            expect(await scroller.evaluate((element) => element.scrollWidth - element.clientWidth - element.scrollLeft), at).toBeLessThan(2);

            await cell.hover();
            await expect.poll(() => cell.evaluate((element) => element.parentElement !== null && getComputedStyle(element).backgroundColor === getComputedStyle(element.parentElement).backgroundColor), { message: at }).toBe(true);
        }
    }
});

test('a long event name leaves a phone room for a whole event column beside the products', async ({ page, request }) => {
    const { star } = await arrangeSeason(request);
    const wordy = await createProduct(request, { name: unique('Anticonstitutionnellement'), sellingPrice: 300 });
    await page.setViewportSize({ width: 390, height: 844 });
    const names = [unique('Grande convention des créateurs indépendants de Lille'), unique('Kunsthandwerkermarktwochenende').replace(' ', ''), 'Japan Expo'];
    for (const [index, name] of names.entries()) {
        const event = await createEvent(request, { name, startDate: `${YEAR}-09-0${index + 1}` });
        await placeOrder(request, `${event.startDate}T10:00`, [{ product: star }, { product: wordy }]);
    }
    await page.goto(`/reports/products?period=${YEAR}&view=events`);
    const scroller = page.locator('.product-reports__wide .data-table__scroll--wide');

    for (const name of names) {
        const link = scroller.getByRole('link', { name });
        const figures = await link.evaluate((anchor: HTMLElement) => {
            const column = anchor.closest('th');
            const row = column?.parentElement;
            if (!column || !row) throw new Error('The link is in no row header');
            const range = document.createRange();
            range.selectNodeContents(anchor);
            const box = column.getBoundingClientRect();
            const padding = parseFloat(getComputedStyle(column).paddingLeft) + parseFloat(getComputedStyle(column).paddingRight);
            return {
                room: (column.closest('.data-table__scroll')?.clientWidth ?? NaN) - (row.firstElementChild instanceof HTMLElement ? row.firstElementChild.offsetWidth : NaN),
                column: column.offsetWidth,
                outside: [...range.getClientRects()].filter((line) => line.left < box.left - 1 || line.right > box.right + 1).length,
                cut: anchor.scrollWidth - anchor.clientWidth,
                untappable: Math.max(0, Math.floor(column.clientWidth - padding - anchor.offsetWidth)),
            };
        });
        expect(figures.column, JSON.stringify(figures)).toBeLessThanOrEqual(figures.room);
        expect(figures).toMatchObject({ outside: 0, cut: 0, untappable: 0 });
    }
});

test('a phone table that barely overflows settles on one layout', async ({ page, request }) => {
    const product = await createProduct(request, { name: 'Mentali Keychain', sellingPrice: 500 });
    await restock(request, product, { quantity: 20, totalPaid: 2_000 });
    for (const startDate of [`${YEAR}-07-02`, `${YEAR}-07-09`]) {
        await createEvent(request, { name: `Japan Expo ${startDate.slice(-2)}`, startDate });
        await placeOrder(request, `${startDate}T10:00`, [{ product }]);
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/reports/products?period=${YEAR}&view=events`);
    await expect(page.locator('.product-reports__wide .data-table__scroll')).toBeVisible();

    for (let width = 300; width <= 460; width += 8) {
        await page.setViewportSize({ width, height: 844 });
        const changes = await page.locator('.product-reports__wide .data-table__scroll').evaluate(async (scroller) => {
            const frames = async (count: number) => {
                for (let i = 0; i < count; i++) await new Promise((done) => requestAnimationFrame(done));
            };
            await frames(5);
            let seen = 0;
            const observer = new MutationObserver((records) => { seen += records.length; });
            observer.observe(scroller, { attributes: true, attributeFilter: ['class'] });
            await frames(10);
            observer.disconnect();
            return seen;
        });
        expect(changes, `at ${width} wide`).toBe(0);
    }
});
