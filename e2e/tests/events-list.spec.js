import { test, expect } from './support/test.js';
import { createEvent, createProduct } from './support/api.js';
import { unique } from './support/unique.js';

test('events list splits upcoming and past events and shows each turnover and result', async ({ page, request }) => {
    const past = await createEvent(request, { name: unique('Salon passé'), startDate: '2019-05-04' });
    const event = await createEvent(request, { name: unique('Salon à venir') });
    const print = await createProduct(request, { name: unique('Print'), sellingPrice: 1_500, buyingPrice: 500 });
    await request.post(`/api/events/${event.id}/expenses`, { data: { label: 'Stand', amount: 10_000 } });
    const response = await request.post('/api/orders', {
        data: { placedAt: `${event.startDate}T11:00`, lines: [{ productId: print.id, variant: null, quantity: 10 }] },
    });
    expect(response.status()).toBe(201);

    await page.goto('/events');
    await expect(page.getByTestId(`event-result-${event.id}`)).toHaveText(/[−-]19,20/);
    const upcomingSection = page.getByRole('region', { name: 'À venir' });
    const pastSection = page.getByRole('region', { name: 'Passés' });
    await expect(upcomingSection.getByRole('columnheader', { name: 'Dépenses engagées' })).toBeVisible();
    await expect(upcomingSection.getByRole('row').filter({ hasText: event.name })).toContainText('100,00');

    await expect(upcomingSection.getByRole('link', { name: new RegExp(event.name) })).toBeVisible();
    await expect(upcomingSection.getByRole('link', { name: new RegExp(past.name) })).toHaveCount(0);
    await expect(pastSection.getByRole('table').getByRole('link', { name: new RegExp(past.name) })).toBeVisible();
    await expect(pastSection.getByRole('link', { name: new RegExp(event.name) })).toHaveCount(0);
    await expect(pastSection.getByRole('row').filter({ hasText: past.name })).toContainText('Lyon');
});
