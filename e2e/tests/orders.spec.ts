import type { Locator } from '@playwright/test';
import { hasId, present, readJson, isRecord, listOf, shaped } from './support/json.ts';
import { isPlacedOrder } from './support/views.ts';
import { boxOf } from './support/box.ts';
import { test, expect } from './support/test.ts';
import { pickOption } from './support/multiSelect.ts';
import { fillDate } from './support/date.ts';
import { choose } from './support/select.ts';
import { unique } from './support/unique.ts';
import { withoutPreload } from './support/preload.ts';
import { SIZES, expectCleanLayout, expectNothingUnderSelectionBar, expectReadableDraftLine } from './support/layout.ts';
import { createDiscountRule, createEvent, createProduct, placeOrder } from './support/api.ts';

test('place an order with automatic bundle discount', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400, buyingPrice: 100 });
    const tshirt = await createProduct(request, { name: unique('T-shirt'), sellingPrice: 2_000, variants: ['Mousse', 'Fougère'] });
    const pin = await createProduct(request, { name: unique('Pin'), sellingPrice: 600, variants: ['Doré'] });
    const bundle = await createDiscountRule(request, {
        name: unique('3 stickers pour 10 €'),
        conditions: [{ quantity: 3, targets: [{ kind: 'product', id: sticker.id }] }],
        action: { kind: 'fixedPrice', value: 1_000 },
    });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande' }).locator('form');
    await fillDate(form.getByRole('group', { name: 'Date', exact: true }), `${event.startDate}T14:30`);

    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${tshirt.name} — 20,00 €`);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(form.getByRole('alert')).toContainText('Choisissez une variante');
    await form.getByRole('group', { name: 'Variante' }).getByRole('button', { name: 'Fougère' }).click();
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(form.getByRole('group', { name: 'Articles' })).toContainText('1 article · 1 unité');
    await expect(form.getByRole('group', { name: 'Articles' })).toContainText("20,00 € l'unité");

    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${pin.name} — 6,00 €`);
    await expect(form.getByRole('group', { name: 'Variante' }).getByRole('button', { name: 'Doré' })).toHaveAttribute('data-state', 'on');
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${sticker.name} — 4,00 €`);
    await expect(form.getByRole('group', { name: 'Variante' })).toHaveCount(0);
    await form.getByLabel('Quantité', { exact: true }).fill('3');
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();

    await expect(form.getByRole('group', { name: 'Événement' })).toContainText(event.name);
    await expect(form.getByText(bundle.name)).toBeVisible();
    await expect(form.getByTestId('order-form-total')).toHaveText(/30,00/);

    await form.getByRole('button', { name: 'Enregistrer la commande' }).click();

    const toast = page.getByTestId('toast');
    await expect(toast).toContainText(/Commande CMD-\d{8}-\w{6} enregistrée\./);
    const reference = present((await toast.textContent())?.match(/CMD-\d{8}-\w{6}/)?.[0], 'the order reference in the toast');

    await expect(form.getByRole('button', { name: 'Enregistrer la commande' })).toBeDisabled();
    await page.getByRole('dialog').getByRole('button', { name: 'Fermer' }).click();

    const row = page.getByRole('row').filter({ hasText: reference });
    await expect(row).toContainText('30,00');
    await expect(page.getByRole('row').filter({ hasText: event.name }).getByRole('link', { name: event.name })).toBeVisible();
    await row.getByRole('link', { name: reference }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Commande ${reference}`);
    await expect(page.getByRole('cell', { name: `${tshirt.name} — Fougère` })).toBeVisible();
    await expect(page.locator('.order-margin')).toContainText('27,00');

    await page.getByRole('link', { name: bundle.name }).click();
    await expect(page.getByRole('dialog', { name: 'Modifier la remise' }).getByLabel('Nom')).toHaveValue(bundle.name);
});

test('warns when no event exists at the order date', async ({ page, request }) => {
    const sticker = await createProduct(request, { name: unique('Sticker') });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande' }).locator('form');
    await fillDate(form.getByRole('group', { name: 'Date', exact: true }), '2099-12-31T10:00');
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${sticker.name} — 4,00 €`);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();

    await expect(form.getByRole('combobox', { name: 'Événement' })).toHaveText('Aucun événement à cette date');
    await expect(form.getByRole('link', { name: 'Créer un événement' })).toHaveAttribute('href', '/events');
    const refused = page.waitForResponse((response) => response.url().endsWith('/api/orders') && response.request().method() === 'POST');
    await form.getByRole('button', { name: 'Enregistrer la commande' }).click();
    expect((await refused).status()).toBe(422);
    await expect(form.getByRole('alert').filter({ hasText: 'Créez d\'abord' })).toBeVisible();
});

test('place a gift on a channel without events with a comment, then edit the comment', async ({ page, request }) => {
    const sticker = await createProduct(request, { name: unique('Sticker') });
    const gifts = unique('Cadeaux');
    await request.post('/api/sales-channels', { data: { name: gifts, kind: 'direct' } });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande' }).locator('form');
    await fillDate(form.getByRole('group', { name: 'Date', exact: true }), '2099-12-31T10:00');
    await expect(form.getByRole('combobox', { name: 'Événement' })).toBeVisible();

    await choose(page, form.getByRole('combobox', { name: 'Canal de vente' }), gifts);
    await expect(form.getByRole('group', { name: 'Événement' })).toHaveCount(0);
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${sticker.name} — 4,00 €`);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await form.getByLabel('Commentaire').fill('Cadeau pour Léa');
    await form.getByRole('button', { name: 'Enregistrer la commande' }).click();

    const toast = page.getByTestId('toast');
    await expect(toast).toContainText(/Commande CMD-\d{8}-\w{6} enregistrée\./);
    const reference = present((await toast.textContent())?.match(/CMD-\d{8}-\w{6}/)?.[0], 'the order reference in the toast');
    await page.getByRole('dialog').getByRole('button', { name: 'Fermer' }).click();
    const row = page.getByRole('row').filter({ hasText: reference });
    await expect(row.getByText('Cadeau pour Léa')).toBeVisible();

    await row.getByRole('link', { name: reference }).click();
    await expect(page.locator('.app-layout__meta')).toContainText(`canal ${gifts}`);
    await page.getByRole('button', { name: 'Modifier le commentaire' }).click();
    const dialog = page.getByRole('dialog', { name: 'Commentaire' });
    await dialog.getByLabel('Commentaire').fill('Cadeau pour Paul');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Commentaire enregistré.');
    const comment = page.getByRole('region', { name: 'Commentaire' });
    await expect(comment).toContainText('Cadeau pour Paul');
    await expect(comment.getByText('Cadeau pour Paul')).toHaveCSS('font-style', 'italic');

    const summary = await boxOf(page.getByRole('region', { name: 'Récapitulatif' }));
    const isUnderSummary = async (block: Locator) => {
        const box = await boxOf(block);
        expect(box.x).toBe(summary.x);
        expect(box.y).toBeGreaterThan(summary.y + summary.height);
    };
    await isUnderSummary(comment);

    await page.getByRole('button', { name: 'Modifier le commentaire' }).click();
    await dialog.getByLabel('Commentaire').fill('');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(comment).toHaveCount(0);
    await isUnderSummary(page.getByRole('button', { name: 'Ajouter un commentaire' }));
});

test('search orders by number, date and time', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    const place = async (time: string) => readJson(await request.post('/api/orders', {
        data: { placedAt: `${event.startDate}T${time}`, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
    }), isPlacedOrder);
    const morning = await place('09:15');
    const afternoon = await place('16:40');
    const [year, month, day] = event.startDate.split('-');
    const search = page.getByLabel('Rechercher une commande');
    const rows = (order: { reference: string }) => page.getByRole('row').filter({ hasText: order.reference });

    await page.goto('/orders');
    await search.fill(afternoon.reference);
    await expect(rows(afternoon)).toHaveCount(1);
    await expect(rows(morning)).toHaveCount(0);

    await search.fill(`${day}/${month}/${year} 9h15`);
    await expect(rows(morning)).toHaveCount(1);
    await expect(rows(afternoon)).toHaveCount(0);

    await search.fill(`${event.startDate} 16:40`);
    await expect(rows(afternoon)).toHaveCount(1);
    await expect(rows(morning)).toHaveCount(0);

    await search.fill('pas une commande');
    await expect(page.getByText('Aucune commande ne correspond aux filtres.')).toBeVisible();
    await page.getByRole('button', { name: 'Effacer les filtres' }).click();
    await expect(page.getByRole('row').filter({ hasText: afternoon.reference })).toBeVisible();
});

test('delete an order from its detail page, its header putting the red delete first and the meta line under the title', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    const response = await request.post('/api/orders', {
        data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
    });
    const order = await readJson(response, isPlacedOrder);

    await page.goto(`/orders/${order.id}`);
    const header = page.locator('.app-layout__heading');
    const buttons = header.getByRole('button');
    await expect(buttons.first()).toHaveText('Supprimer la commande');
    await expect(buttons.first()).toHaveClass(/button--delete/);
    await expect(header.getByRole('button', { name: 'Fusionner avec…' })).toBeVisible();
    await expect(header.getByRole('button', { name: 'Rembourser' })).toBeVisible();
    await expect(header).toContainText('canal');

    await buttons.first().click();
    const confirm = page.getByRole('alertdialog', { name: `Supprimer ${order.reference} ?` });
    const remove = confirm.getByRole('button', { name: 'Supprimer la commande' });
    await expect(remove).toHaveClass(/button--danger/);
    await remove.click();

    await expect(page).toHaveURL(/\/orders$/);
    await expect(page.getByRole('row').filter({ hasText: order.reference })).toHaveCount(0);
});

test('refund an order: it stays in the history and its items come back to stock', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker'), buyingPrice: 100 });
    const response = await request.post('/api/orders', {
        data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: sticker.id, variant: null, quantity: 2 }] },
    });
    const order = await readJson(response, isPlacedOrder);

    await page.goto(`/orders/${order.id}`);
    await page.getByRole('button', { name: 'Rembourser' }).click();
    const confirm = page.getByRole('alertdialog', { name: `Rembourser ${order.reference} ?` });
    await expect(confirm).toContainText(/8,00\s€ rendus · 2 articles remis en stock/);
    const refund = confirm.getByRole('button', { name: /^Rembourser 8,00\s€$/ });
    await expect(refund).not.toHaveClass(/button--danger/);
    await refund.click();

    await expect(page.getByText(/Remboursée le/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Rembourser' })).toHaveCount(0);

    await page.goto(`/products/${sticker.id}`);
    const movements = page.locator('.product-movements');
    await expect(movements.getByRole('link', { name: 'Retour de commande' })).toHaveAttribute('href', `/orders/${order.id}`);
    await expect(movements.getByRole('link', { name: 'Vente' })).toBeVisible();
});

test('delete several orders from the list', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    const orders = [];
    for (const time of ['10:00', '11:00', '12:00']) {
        const response = await request.post('/api/orders', {
            data: { placedAt: `${event.startDate}T${time}`, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
        });
        orders.push(await readJson(response, isPlacedOrder));
    }
    const [one, two, three] = orders;
    const first = present(one, 'the first order');
    const second = present(two, 'the second order');
    const kept = present(three, 'the third order');

    await page.goto(`/orders?event=${event.id}`);
    await page.getByRole('checkbox', { name: `Sélectionner la commande ${first.reference}` }).check();
    await page.getByRole('checkbox', { name: `Sélectionner la commande ${second.reference}` }).check();
    await expect(page.getByRole('region', { name: 'Sélection' })).toContainText('2 commandes sélectionnées');
    await page.getByRole('button', { name: 'Supprimer les commandes' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer 2 commandes' }).click();

    await expect(page.getByTestId('toast')).toContainText('2 commandes supprimées.');
    await expect(page.getByRole('row').filter({ hasText: first.reference })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: second.reference })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: kept.reference })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Sélection' })).toHaveCount(0);
});

test('delete orders with one hidden by a search, the confirmation naming it', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    const orders = [];
    for (const time of ['10:00', '11:00', '12:00']) {
        const response = await request.post('/api/orders', {
            data: { placedAt: `${event.startDate}T${time}`, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
        });
        orders.push(await readJson(response, isPlacedOrder));
    }
    const [one, two, three] = orders;
    const first = present(one, 'the first order');
    const hidden = present(two, 'the second order');
    const kept = present(three, 'the third order');

    await page.goto(`/orders?event=${event.id}`);
    const bar = page.getByRole('region', { name: 'Sélection' });
    await page.getByRole('checkbox', { name: `Sélectionner la commande ${hidden.reference}` }).check();
    await page.getByLabel('Rechercher une commande').fill(first.reference);
    await expect(page.getByRole('row').filter({ hasText: hidden.reference })).toHaveCount(0);
    await expect(bar).toContainText('1 commande sélectionnée');
    const box = await boxOf(bar);
    expect(box.y + box.height).toBeGreaterThan(present(page.viewportSize(), 'the viewport').height - 40);
    await page.getByRole('checkbox', { name: `Sélectionner la commande ${first.reference}` }).check();
    await expect(bar).toContainText('2 commandes sélectionnées');
    await expect(bar).toContainText('dont 1 masquée par les filtres');

    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).uncheck();
    await expect(bar).toContainText('1 commande sélectionnée');
    await expect(bar).toContainText('dont 1 masquée par les filtres');
    await page.getByRole('checkbox', { name: 'Tout sélectionner' }).check();

    await bar.getByRole('button', { name: 'Supprimer les commandes' }).click();
    const confirmation = page.getByRole('alertdialog');
    await expect(confirmation).toContainText('1 commande masquée par les filtres sera supprimée aussi.');
    await confirmation.getByRole('button', { name: 'Supprimer 2 commandes' }).click();

    await expect(page.getByTestId('toast')).toContainText('2 commandes supprimées.');
    await page.getByLabel('Rechercher une commande').fill('');
    await expect(page.getByRole('row').filter({ hasText: hidden.reference })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: first.reference })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: kept.reference })).toBeVisible();
});

test('filter orders by sales channel', async ({ page, request }) => {
    const sticker = await createProduct(request, { name: unique('Sticker') });
    const channel = async (name: string) => ({ name, ...(await readJson(await request.post('/api/sales-channels', { data: { name, kind: 'direct' } }), hasId)) });
    const gifts = await channel(unique('Cadeaux'));
    const shows = await channel(unique('Dépôt'));
    const place = async (channel: { id: string }) => readJson(await request.post('/api/orders', {
        data: { placedAt: '2099-12-31T10:00', channelId: channel.id, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
    }), isPlacedOrder);
    const gift = await place(gifts);
    const deposit = await place(shows);

    await page.goto('/orders');
    await pickOption(page, 'Canal', gifts.name);
    await expect(page.getByRole('row').filter({ hasText: gift.reference })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: deposit.reference })).toHaveCount(0);
    await expect(page).toHaveURL(new RegExp(`channel=${gifts.id}`));
});

test('closing the order form asks first once something is typed', async ({ page, request }) => {
    const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400 });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const modal = page.getByRole('dialog', { name: 'Nouvelle commande' });

    await modal.getByRole('button', { name: 'Annuler' }).click();
    await expect(modal).toHaveCount(0);

    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = modal.locator('form');
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${sticker.name} — 4,00 €`);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(form.getByRole('listitem').filter({ hasText: sticker.name })).toBeVisible();

    await page.keyboard.press('Escape');
    const confirm = page.getByRole('alertdialog', { name: 'Abandonner la saisie ?' });
    await expect(confirm).toBeVisible();
    await confirm.getByRole('button', { name: 'Continuer la saisie' }).click();
    await expect(confirm).toHaveCount(0);
    await expect(form.getByRole('listitem').filter({ hasText: sticker.name })).toBeVisible();

    await page.mouse.click(4, 4);
    await expect(modal).toBeVisible();
    await expect(confirm).toHaveCount(0);

    await modal.getByRole('button', { name: 'Fermer' }).click();
    await expect(confirm).toBeVisible();
    await confirm.getByRole('button', { name: 'Abandonner la saisie' }).click();
    await expect(modal).toHaveCount(0);
});

test('on a phone the order form is a bottom sheet with its header and actions in view', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouvelle commande' });
    await expect(dialog).toBeVisible();

    await expect.poll(async () => {
        const { y, height } = await boxOf(dialog);
        return Math.round(y + height);
    }).toBe(844);
    const box = await boxOf(dialog);
    expect(box.width).toBeCloseTo(390, 0);
    expect(box.height).toBeGreaterThan(844 * 0.85);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await expect(dialog.getByRole('button', { name: 'Fermer' })).toBeInViewport();
    await expect(dialog.getByRole('button', { name: 'Enregistrer la commande' })).toBeInViewport();
});

test('asks before a reload drops a half-typed order, and keeps it when refused', async ({ page, request }) => {
    const sticker = await createProduct(request, { name: unique('Sticker') });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande' }).locator('form');
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${sticker.name} — 4,00 €`);
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();

    const prompted = page.waitForEvent('dialog');
    page.reload({ waitUntil: 'commit' }).catch(() => {});
    const dialog = await prompted;
    expect(dialog.type()).toBe('beforeunload');
    await dialog.dismiss();

    await expect(form.getByText(sticker.name)).toBeVisible();
});

test('ticking orders shows a bar summing them under the toolbar, and a refunded order has one pill and no profit', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400, buyingPrice: 100 });
    const placed = [];
    for (const time of ['10:00', '11:00', '12:00']) {
        const response = await request.post('/api/orders', {
            data: { placedAt: `${event.startDate}T${time}`, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
        });
        placed.push(await readJson(response, isPlacedOrder));
    }
    const [one, two, three] = placed;
    const first = present(one, 'the first order');
    const second = present(two, 'the second order');
    const refunded = present(three, 'the third order');
    await request.post(`/api/orders/${refunded.id}/refund`);

    await page.goto(`/orders?event=${event.id}`);
    const toolbar = page.getByLabel('Rechercher une commande');
    await expect(page.getByRole('row').filter({ hasText: refunded.reference }).getByText('Remboursée')).toHaveCount(1);
    await expect(page.getByRole('row').filter({ hasText: refunded.reference }).locator('.status-badge')).toHaveCount(1);

    const bar = page.getByRole('region', { name: 'Sélection' });
    const dayBox = page.getByRole('checkbox', { name: /^Sélectionner les commandes du / });
    await dayBox.check();
    await expect(bar).toContainText('3 commandes sélectionnées');
    await dayBox.uncheck();
    await expect(bar).toHaveCount(0);

    await page.getByRole('checkbox', { name: `Sélectionner la commande ${first.reference}` }).check();
    await page.getByRole('checkbox', { name: `Sélectionner la commande ${second.reference}` }).check();
    await expect(bar).toContainText('2 commandes sélectionnées');
    await expect(bar).toContainText('8,00');
    await expect(bar).toContainText('6,00');
    await expect(toolbar).toBeVisible();

    await bar.getByRole('button', { name: 'Désélectionner' }).click();
    await expect(bar).toHaveCount(0);
    await expect(toolbar).toBeVisible();
});

test('the source is the last column and a positive profit is green', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400, buyingPrice: 100 });
    const placed = await readJson(await request.post('/api/orders', {
        data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
    }), isPlacedOrder);

    await page.goto(`/orders?event=${event.id}`);
    await expect(page.getByRole('columnheader').last()).toHaveText('Source');
    await expect(page.getByRole('row').filter({ hasText: placed.reference }).locator('.money--positive')).toHaveCount(1);
});

test('at 1280 wide the orders list shows whole references without any sideways scroll', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    const placed = await readJson(await request.post('/api/orders', {
        data: { placedAt: `${event.startDate}T10:00`, lines: [{ productId: sticker.id, variant: null, quantity: 1 }] },
    }), isPlacedOrder);

    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto(`/orders?event=${event.id}`);
    const link = page.getByRole('link', { name: placed.reference });
    await link.evaluate((element) => { element.textContent = 'CMD-20261212-2KW0MK'; });
    const cell = page.getByRole('cell', { name: 'CMD-20261212-2KW0MK' });
    expect(await cell.evaluate((td) => td.scrollWidth - td.clientWidth)).toBe(0);
    expect(await page.getByRole('table').evaluate((table: HTMLElement) => table.offsetWidth - (table.closest('.data-table')?.clientWidth ?? NaN))).toBeLessThanOrEqual(0);
});

test('the table header stays visible while the page scrolls through a 60-row page', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    for (let minute = 0; minute < 60; minute += 1) {
        await placeOrder(request, `${event.startDate}T10:${String(minute).padStart(2, '0')}`, [{ product: sticker }]);
    }

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/orders?event=${event.id}&perPage=100`);
    const header = page.getByRole('columnheader', { name: 'Total' });
    await expect(header).toBeInViewport();
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
    expect(await page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
    await expect(header).toBeInViewport();
    expect(await header.evaluate((cell) => Math.round(cell.getBoundingClientRect().top))).toBeLessThan(2);
});

test('on a phone the selection bar never covers the control being tabbed to', async ({ page, request }) => {
    const event = await createEvent(request);
    const sticker = await createProduct(request, { name: unique('Sticker') });
    for (let minute = 0; minute < 8; minute += 1) {
        await placeOrder(request, `${event.startDate}T10:0${minute}`, [{ product: sticker }]);
    }
    await page.setViewportSize(SIZES.phone);

    await page.goto(`/orders?event=${event.id}`);
    await page.getByRole('checkbox', { name: /^Sélectionner la commande/ }).first().check();
    await expect(page.getByRole('region', { name: 'Sélection' })).toBeVisible();
    await expectNothingUnderSelectionBar(page, 30);
});

for (const width of [390, 1280, 1440]) {
    test(`reads the largest quantity and line total of a new order at ${width}px`, async ({ page, request }) => {
        await page.setViewportSize({ width, height: 900 });
        const event = await createEvent(request);
        const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 2_147 });
        const rule = await createDiscountRule(request, {
            name: unique('Gros lot'),
            conditions: [{ quantity: 2, targets: [{ kind: 'product', id: sticker.id }] }],
            action: { kind: 'percentOff', value: 100 },
        });

        await page.goto('/orders');
        await page.getByRole('button', { name: 'Nouvelle commande' }).click();
        const dialog = page.getByRole('dialog', { name: 'Nouvelle commande' });
        const form = dialog.locator('form');
        await fillDate(form.getByRole('group', { name: 'Date', exact: true }), `${event.startDate}T14:30`);
        await choose(page, form.getByRole('combobox', { name: 'Produit' }), `${sticker.name} — 21,47 €`);
        const added = form.getByLabel('Quantité', { exact: true });
        await added.fill('1000000');
        await added.press('Enter');
        await added.fill('1000000');
        await added.blur();

        const line = form.getByRole('listitem').filter({ hasText: sticker.name });
        await expect(form.getByText(rule.name)).toBeVisible();
        await expectReadableDraftLine(line, line.getByText('21 470 000,00 €'), [added]);
        expect(await form.evaluate((element) => (element.parentElement?.scrollWidth ?? NaN) - (element.parentElement?.clientWidth ?? NaN))).toBe(0);
        await expect(form.getByTestId('order-form-total')).toBeInViewport({ ratio: 1 });
    });
}

test('the long name of a line without a product reads in full beside its figures', async ({ page, request }) => {
    const event = await createEvent(request);
    const products = await Promise.all([createProduct(request), createProduct(request), createProduct(request)]);
    const { id } = await placeOrder(request, `${event.startDate}T10:00`, products.map((product) => ({ product })));
    const spaced = 'Grande affiche de la forêt moussue au petit matin avec ses fougères, ses mousses et ses champignons';
    const unbroken = 'Affiche'.repeat(14);
    const outside = 'Cadeau'.repeat(17);
    await withoutPreload(page);
    await page.route(`**/api/orders/${id}`, async (route) => {
        const response = await route.fetch();
        const order = await readJson(response, shaped<{ lines: Record<string, unknown>[] }>({ lines: listOf(isRecord) }));
        order.lines = [spaced, unbroken, outside].map((label, index) => ({ ...order.lines[index], label, productId: null, outsideCatalogue: label === outside, quantity: 100, unitPrice: 100_000, total: 10_000_000 }));
        await route.fulfill({ response, json: order });
    });

    await expectCleanLayout(page, `/orders/${id}`);

    for (const width of [390, 1280, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        expect(await page.getByRole('table').filter({ hasText: spaced }).evaluate((table) => (table.parentElement?.scrollWidth ?? NaN) - (table.parentElement?.clientWidth ?? NaN))).toBeLessThanOrEqual(0);
        for (const name of [spaced, unbroken, outside]) {
            const row = page.getByRole('row').filter({ hasText: name });
            await expect(row.getByText(name, { exact: true })).toBeVisible();
            for (const cell of await row.getByRole('cell').all()) {
                const box = await boxOf(cell);
                expect(box.x + box.width).toBeLessThanOrEqual(width);
            }
        }
    }
    await expect(page.getByRole('row').filter({ hasText: spaced })).toContainText('Sans produit');
    await page.getByRole('button', { name: `Identifier ${unbroken}` }).focus();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: `Répartir ${unbroken}` })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: `Marquer ${unbroken} hors catalogue` })).toBeFocused();
});
