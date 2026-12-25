import { isPlacedOrder } from './support/views.ts';
import { present, readJson } from './support/json.ts';
import { test, expect } from './support/test.ts';
import { createEvent, createProduct } from './support/api.ts';
import { unique } from './support/unique.ts';

test('the orders of an event are ticked off one by one, then the stock check follows', async ({ page, request }) => {
    const product = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400 });
    const event = await createEvent(request);
    const references: string[] = [];
    for (const [time, quantity] of [['10:00', 1], ['11:00', 3]]) {
        const response = await request.post('/api/orders', { data: { placedAt: `${event.startDate}T${time}`, lines: [{ productId: product.id, variant: null, quantity }] } });
        expect(response.status()).toBe(201);
        references.push((await readJson(response, isPlacedOrder)).reference);
    }

    await page.goto(`/events/${event.id}`);
    await page.getByRole('button', { name: 'Plus', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Vérifier les commandes' }).click();
    await expect(page.getByText('0 / 2 commandes vérifiées')).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: present(references[1], 'the second reference') })).toContainText(`3 × ${product.name}`);

    await page.getByRole('checkbox', { name: `Commande ${references[0]} vérifiée` }).click();
    await expect(page.getByText('1 / 2 commandes vérifiées')).toBeVisible();
    await page.getByRole('link', { name: "Arrêter pour l'instant" }).click();
    await expect(page).toHaveURL(new RegExp(`/events/${event.id}$`));
    await page.getByRole('button', { name: 'Plus', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Vérifier les commandes' }).click();
    await expect(page.getByRole('checkbox', { name: `Commande ${references[0]} vérifiée` })).toBeChecked();

    await page.getByText('Seulement les commandes à vérifier').click();
    await expect(page.getByRole('checkbox', { name: `Commande ${references[0]} vérifiée` })).toHaveCount(0);
    await page.getByRole('checkbox', { name: `Commande ${references[1]} vérifiée` }).click();
    await expect(page.getByText('Plus aucune commande à vérifier.')).toBeVisible();
    await expect(page.getByRole('status')).toContainText('Les 2 commandes sont vérifiées.');

    await page.getByRole('status').getByRole('link', { name: "Passer à l'inventaire" }).click();
    await expect(page).toHaveURL(new RegExp(`/events/${event.id}/stock-check$`));
});
