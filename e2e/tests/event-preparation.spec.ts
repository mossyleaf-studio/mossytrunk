import type { Locator } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { createEvent, planCollectionOn } from './support/api.ts';

const shortDate = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeZone: 'UTC' });
const dayBefore = (iso: string, days: number) => shortDate.format(new Date(Date.parse(iso) - days * 86_400_000)).replace(/^1 /, '1er ');
const span = (iso: string, from: number, to: number) => (from === to ? dayBefore(iso, from) : `${dayBefore(iso, from)} → ${dayBefore(iso, to)}`);
const MARGIN = "Jours de marge avant l'événement";

async function setMargin(field: Locator, days: number) {
    await field.fill(String(days));
    await field.press('Tab');
}

test.beforeEach(async ({ request }) => {
    const response = await request.put('/api/planning-settings', { data: { steps: [], readyDaysBefore: 3, restDay: null } });
    expect(response.status()).toBe(204);
});

test('an event overrides the margin and shows its ready-by day', async ({ page, request }) => {
    const event = await createEvent(request);

    await page.goto(`/events/${event.id}`);
    const preparation = page.getByRole('region', { name: 'Préparation' });
    await expect(preparation).toContainText(`Prêt le ${dayBefore(event.startDate, 3)} · 3 jours avant`);

    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: "Modifier l'événement" });
    const margin = dialog.getByRole('spinbutton', { name: MARGIN });
    await expect(margin).toHaveValue('');
    await expect(margin).toHaveAttribute('placeholder', '3');
    await setMargin(margin, 2);
    await dialog.getByRole('button', { name: "Enregistrer l'événement", exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText(`Événement « ${event.name} » mis à jour.`);

    await expect(preparation).toContainText(`Prêt le ${dayBefore(event.startDate, 2)} · 2 jours avant`);

    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    await setMargin(margin, 0);
    await dialog.getByRole('button', { name: "Enregistrer l'événement", exact: true }).click();
    await expect(preparation).toContainText(`Prêt le ${dayBefore(event.startDate, 0)} · le jour même`);
});

test('a collection planned on an event ends its last step on the ready-by day', async ({ page, request }) => {
    const event = await createEvent(request, { readyDaysBefore: 2 });
    const collection = await planCollectionOn(request, event, [{ label: 'Dessins', days: 3 }, { label: 'Photos', days: 1 }]);

    await page.goto(`/designs?collection=${collection.id}`);
    const timeline = page.getByRole('region', { name: collection.name }).getByRole('region', { name: 'Planning de sortie' });
    await expect(timeline.getByRole('listitem').filter({ hasText: 'Photos' })).toContainText(span(event.startDate, 2, 2));
    await expect(timeline.getByRole('listitem').filter({ hasText: 'Dessins' })).toContainText(span(event.startDate, 5, 3));

    await page.goto(`/events/${event.id}`);
    const preparation = page.getByRole('region', { name: 'Préparation' });
    await expect(preparation.getByRole('link', { name: collection.name })).toHaveAttribute('href', `/designs?collection=${collection.id}`);
    const photos = preparation.getByRole('listitem').filter({ hasText: 'Photos' });
    await expect(photos).toContainText(span(event.startDate, 2, 2));
    await photos.getByRole('checkbox', { name: 'Photos' }).click();
    await expect(photos).toContainText('Fait');
});
