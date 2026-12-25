import { test, expect } from './support/test.ts';
import { createEvent, createProduct } from './support/api.ts';
import { choose } from './support/select.ts';
import { unique } from './support/unique.ts';

test('dashboard shows the results of a year, month by month', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: '2035-03-10' });
    const print = await createProduct(request, { name: unique('Print'), sellingPrice: 1_000, buyingPrice: 250 });
    await request.post(`/api/events/${event.id}/expenses`, { data: { label: 'Stand', amount: 2_000 } });
    const response = await request.post('/api/orders', {
        data: { placedAt: '2035-03-10T14:00', lines: [{ productId: print.id, variant: null, quantity: 10 }] },
    });
    expect(response.status()).toBe(201);

    await page.goto('/');
    await expect(page).toHaveURL(/\/dashboard$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Carnet de bord' })).toBeVisible();
    await choose(page, page.getByRole('combobox', { name: 'Année' }), '2035');

    await expect(page.getByTestId('year-result')).toHaveText(/42,20/);
    const march = page.getByRole('row').filter({ hasText: /^mars/ });
    await expect(march).toContainText('100,00');
    await expect(march).toContainText('12,80');
    await expect(page.getByRole('listitem', { name: /mars : résultat 42,20/ })).toBeVisible();
});
