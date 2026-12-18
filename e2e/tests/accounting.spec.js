import { test, expect } from './support/test.js';
import { withoutPreload } from './support/preload.js';

test('switch URSSAF periodicity and download the orders of a period as CSV', async ({ page }) => {
    await page.goto('/accounting');
    await expect(page.getByRole('heading', { name: 'Déclarations URSSAF' })).toBeVisible();

    await page.getByRole('button', { name: 'Chaque trimestre' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Vous déclarez désormais chaque trimestre.');
    const periods = page.getByRole('list', { name: "Périodes de l'année" });
    await expect(periods.getByRole('button', { name: /trimestre/ }).first()).toBeVisible();

    await page.getByRole('button', { name: 'Chaque mois' }).click();
    await expect(periods.getByRole('button', { name: /trimestre/ })).toHaveCount(0);
    await expect(periods.getByRole('button').first()).toBeVisible();

    await page.getByRole('button', { name: 'Trimestre dernier' }).click();
    const download = page.getByRole('link', { name: 'Télécharger le CSV' });
    const href = await download.getAttribute('href');
    expect(href).toMatch(/^\/api\/accounting\/orders\.csv\?from=\d{4}-\d{2}-01&to=\d{4}-\d{2}-\d{2}$/);

    const response = await page.request.get(href, { headers: { 'Accept-Language': 'fr-FR' } });
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('text/csv');
    expect(await response.text()).toContain('Référence;Réf. externes;Date;Heure;Source;Événement');
});

test('the periods sit on top of the declaration they select', async ({ page }) => {
    await page.goto('/accounting');
    const periods = page.getByRole('list', { name: "Périodes de l'année" });
    const slip = page.getByRole('region', { name: /^Déclaration / });
    await expect(slip).toBeVisible();

    const strip = await periods.boundingBox();
    const declaration = await slip.boundingBox();
    expect(strip.y + strip.height).toBeLessThanOrEqual(declaration.y);
    await expect(periods.locator('xpath=ancestor::section[1]').getByRole('region', { name: /^Déclaration / })).toBeVisible();
    await expect(periods.getByRole('listitem').filter({ hasText: '→' }).getByRole('button')).toHaveCount(0);

    const cell = periods.getByRole('button').first();
    const label = (await cell.getAttribute('aria-label')).split(' : ')[0];
    await cell.click();
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await expect(slip.getByRole('heading', { name: label })).toBeVisible();
});

test('the accounting page keeps every action reachable on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/accounting');
    await expect(page.getByRole('region', { name: /^Déclaration / })).toBeVisible();

    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.getByRole('link', { name: 'Télécharger le CSV' }).scrollIntoViewIfNeeded();
    await expect(page.getByRole('link', { name: 'Télécharger le CSV' })).toBeVisible();
});


const mockedPeriod = (key, year, index, status, overrides = {}) => ({
    key,
    periodicity: 'monthly',
    year,
    index,
    start: `${year}-${String(index).padStart(2, '0')}-01`,
    end: `${year}-${String(index).padStart(2, '0')}-28`,
    deadline: `${year}-${String(index + 1).padStart(2, '0')}-28`,
    turnover: 125000,
    orderCount: 3,
    contribution: 16000,
    status,
    declaredTurnover: null,
    declaredAt: null,
    payments: { card: 125000 },
    ...overrides,
});

async function mockOverview(page, periods, pending) {
    await withoutPreload(page);
    await page.route('**/api/accounting/urssaf*', (route) => route.fulfill({
        json: { year: 2026, years: [2025, 2026], periodicity: 'monthly', rate: 12.8, periods, pending, yearTurnover: 500000, yearContribution: 64000 },
    }));
}

const stripOf = (statuses) => statuses.map((status, position) => mockedPeriod(`2026-${String(position + 1).padStart(2, '0')}`, 2026, position + 1, status, status === 'changed' ? { declaredTurnover: 100000, declaredAt: '2026-03-02' } : {}));

test('a late period of the previous year is announced and opens in one click', async ({ page }) => {
    const october = mockedPeriod('2025-10', 2025, 10, 'late');
    const may = mockedPeriod('2026-05', 2026, 5, 'due');
    await mockOverview(page, stripOf(['inactive', 'changed', 'declared', 'declared', 'due', 'current', ...Array(6).fill('upcoming')]), [october, may]);

    await page.goto('/accounting');
    const subtitle = page.locator('.accounting-page__subtitle');
    await expect(subtitle).toContainText('2 périodes à déclarer');
    const link = subtitle.getByRole('button', { name: 'Octobre 2025' });
    await expect(link).toHaveCount(1);

    const slip = page.getByRole('region', { name: /^Déclaration / });
    await page.getByRole('list', { name: "Périodes de l'année" }).getByRole('button').nth(2).click();
    await expect(slip.getByRole('heading', { name: 'Mars 2026' })).toBeVisible();
    await expect(link).toHaveAttribute('aria-pressed', 'false');

    await link.click();
    await expect(slip.getByRole('heading', { name: 'Octobre 2025' })).toBeVisible();
    await expect(link).toHaveAttribute('aria-pressed', 'true');
});

test('the strip announces a selection that sits in a folded cell and keeps every status pill inside its cell', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await mockOverview(page, stripOf(['inactive', 'inactive', 'inactive', 'changed', 'late', 'due', 'due', 'upcoming', 'declared', 'declared', 'inactive', 'declared']), []);

    await page.goto('/accounting');
    const periods = page.getByRole('list', { name: "Périodes de l'année" });
    await expect(periods.getByRole('listitem').filter({ hasText: '→' }).first()).toHaveAttribute('aria-current', 'true');

    const overflowing = await periods.locator('button').evaluateAll((cells) => cells.filter((cell) => cell.scrollWidth > cell.clientWidth).length);
    expect(overflowing).toBe(0);
});
