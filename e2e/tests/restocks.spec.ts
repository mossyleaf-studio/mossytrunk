import { isNamed } from './support/views.ts';
import { checked, hasId, isText, readJson, shaped } from './support/json.ts';
import type { APIRequestContext, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { choose } from './support/select.ts';
import { unique } from './support/unique.ts';
import { fillDateRange } from './support/date.ts';
import { createEvent, createProduct, planCollectionOn } from './support/api.ts';

const shortDate = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeZone: 'UTC' });
const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Paris' }).format(new Date());
const inDays = (days: number) => new Date(Date.parse(today) + days * 86_400_000).toISOString().slice(0, 10);
const dayIn = (days: number) => shortDate.format(new Date(inDays(days))).replace(/^1 /, '1er ');

async function workspaceOf(page: Page) {
    const session = await page.locator('#app-session').textContent();
    return checked(JSON.parse(session ?? ''), shaped({ workspace: isText }), 'the session').workspace;
}

async function createSupplier(request: APIRequestContext, data = {}) {
    const response = await request.post('/api/suppliers', { data: { name: unique('Imprimerie'), ...data } });
    expect(response.status()).toBe(201);
    return readJson(response, isNamed);
}

async function planRestock(request: APIRequestContext, supplier: { id: string }, event: { id: string }, note: string | null) {
    const response = await request.post('/api/restocks', { data: { supplierId: supplier.id, note, eventId: event.id, leadDays: 7 } });
    expect(response.status()).toBe(201);
    return readJson(response, hasId);
}

test('a supplier keeps its lead time', async ({ page, request }) => {
    const supplier = await createSupplier(request);

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Fournisseurs' }).click();
    const dialog = page.getByRole('dialog', { name: 'Fournisseurs' });
    await dialog.getByRole('button', { name: `Modifier ${supplier.name}` }).click();
    const leadTime = dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' });
    await expect(leadTime).toHaveValue('');
    await leadTime.fill('12');
    await leadTime.press('Tab');
    await dialog.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Fournisseur « ${supplier.name} » enregistré.`);
    await expect(dialog.getByRole('listitem').filter({ hasText: supplier.name })).toContainText('Délai de commande : 12 jours');

    await page.reload();
    await page.getByRole('button', { name: 'Fournisseurs' }).click();
    await dialog.getByRole('button', { name: `Modifier ${supplier.name}` }).click();
    await expect(dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' })).toHaveValue('12');
});

test('prepare a restock for an event, move its order-by day, tick it ordered, then delete it', async ({ page, request }) => {
    const supplier = await createSupplier(request, { leadDays: 10 });
    const event = await createEvent(request, { startDate: inDays(23) });

    await page.goto('/planning');
    await page.getByRole('button', { name: 'Préparer un réassort' }).click();
    const dialog = page.getByRole('dialog', { name: 'Préparer un réassort' });
    await choose(page, dialog.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await expect(dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' })).toHaveValue('10');
    await expect(dialog.getByText('jours · du fournisseur')).toBeVisible();
    await dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' }).fill('11');
    await dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' }).press('Tab');
    await expect(dialog.getByText('jours · du fournisseur')).toHaveCount(0);
    await page.evaluate(() => new Promise(requestAnimationFrame));
    await dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' }).fill('10');
    await dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' }).press('Tab');
    await expect(dialog.getByText('jours · du fournisseur')).toBeVisible();
    await dialog.getByRole('textbox', { name: 'Note' }).fill('stickers holo');
    await expect(dialog.getByRole('radio', { name: 'Une date' })).toHaveCount(0);
    await choose(page, dialog.getByRole('combobox', { name: 'Événement' }), new RegExp(`^${event.name} `));
    await dialog.getByRole('button', { name: 'Préparer le réassort', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Réassort chez ${supplier.name} préparé.`);

    const later = page.getByRole('region', { name: 'Plus tard' });
    const thisWeek = page.getByRole('region', { name: 'Cette semaine' });
    const lane = page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: event.name });
    await expect(lane.getByRole('img', { name: `Commander chez ${supplier.name} · ${dayIn(10)} · À commander` })).toBeVisible();
    await later.getByRole('button', { name: /^Plus tard/ }).click();
    const item = later.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(item).toContainText(`Commander chez ${supplier.name}`);
    await expect(item).toContainText('stickers holo');
    await expect(item).toContainText('dans 10 j');
    await expect(item).toContainText(dayIn(10));
    await expect(item).toContainText(event.name);
    await expect(item).toContainText('À commander');
    await expect(item.getByRole('link', { name: 'Passer la commande' })).toHaveAttribute('href', new RegExp(`^/supplier-orders\\?restock=\\w+&supplier=${supplier.id}$`));

    await item.getByRole('button', { name: `Actions : ${supplier.name}` }).click();
    await page.getByRole('menuitem', { name: 'Modifier le réassort' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier le réassort' });
    await expect(edit.getByRole('combobox', { name: 'Fournisseur' })).toHaveText(supplier.name);
    await expect(edit.getByRole('textbox', { name: 'Note' })).toHaveValue('stickers holo');
    await expect(edit.getByRole('combobox', { name: 'Événement' })).toContainText(event.name);
    const leadTime = edit.getByRole('spinbutton', { name: 'Délai de commande en jours' });
    await leadTime.fill('16');
    await leadTime.press('Tab');
    await edit.getByRole('button', { name: 'Enregistrer le réassort', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Réassort chez ${supplier.name} modifié.`);

    await expect(later).toHaveCount(0);
    const moved = thisWeek.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(moved).toContainText('dans 4 j');
    await expect(moved).toContainText(dayIn(4));

    await moved.getByRole('checkbox', { name: 'Commandé' }).click();
    await expect(moved).toContainText(`Commandé le ${dayIn(0)}`);
    await expect(moved.getByRole('checkbox', { name: 'Commandé' })).toBeChecked();
    await expect(lane.getByRole('img', { name: `Commander chez ${supplier.name} · ${dayIn(4)} · Commandé le ${dayIn(0)}` })).toBeVisible();

    await page.goto(`/events/${event.id}`);
    const planned = page.getByRole('region', { name: 'Préparation' }).getByRole('listitem').filter({ hasText: supplier.name });
    await expect(planned.getByRole('checkbox', { name: 'Commandé' })).toBeChecked();
    await planned.getByRole('button', { name: 'Supprimer le réassort' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le réassort' }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Réassort chez ${supplier.name} supprimé.`);

    await page.goto('/planning');
    await expect(lane.getByRole('img', { name: /^Commander chez/ })).toHaveCount(0);
});

test('the dashboard shows a restock of an event when it is late', async ({ page, request }) => {
    const supplier = await createSupplier(request, { leadDays: 7 });
    const event = await createEvent(request, { startDate: inDays(5) });

    const planned = await request.post('/api/restocks', { data: { supplierId: supplier.id, note: null, eventId: event.id, leadDays: 7 } });
    expect(planned.status()).toBe(201);

    await page.goto('/dashboard');
    const card = page.getByRole('region', { name: 'À traiter', exact: true });
    const item = card.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(item).toContainText(`Commander chez ${supplier.name}`);
    await expect(item).toContainText('il y a 5 j');
    await expect(item.locator('time')).toHaveAttribute('title', dayIn(-5));
    await expect(item).toContainText(event.name);
    await expect(item).toContainText('En retard');
    await expect(item.getByRole('link', { name: 'Passer la commande' })).toBeVisible();
});

test('place the order of a restock from the planning, and the restock is ordered through it', async ({ page, request }) => {
    const supplier = await createSupplier(request, { leadDays: 5 });
    const product = await createProduct(request, { name: unique('Sticker') });
    const event = await createEvent(request, { startDate: inDays(30) });
    const planned = await request.post('/api/restocks', { data: { supplierId: supplier.id, note: 'stickers holo', eventId: event.id, leadDays: 5 } });
    expect(planned.status()).toBe(201);

    const draft = { form: { supplierId: 'another-supplier', lines: [{ productId: product.id, variant: null, label: product.name, quantity: 3, totalPrice: 300 }] } };

    await page.goto('/planning');
    const workspace = await workspaceOf(page);
    await page.evaluate(({ workspace, draft }) => {
        window.localStorage.setItem(`${workspace}:mossytrunk.supplier-order-draft`, JSON.stringify(draft));
    }, { workspace, draft });
    const later = page.getByRole('region', { name: 'Plus tard' });
    await later.getByRole('button', { name: /^Plus tard/ }).click();
    await later.getByRole('listitem').filter({ hasText: supplier.name }).getByRole('link', { name: 'Passer la commande' }).click();

    const form = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).locator('form').first();
    await expect(form.getByRole('combobox', { name: 'Fournisseur' })).toHaveText(supplier.name);
    await expect(form.getByRole('status')).toContainText('Votre brouillon chez un autre fournisseur est gardé pour plus tard.');
    await expect(page).toHaveURL(/\/supplier-orders$/);
    expect(await page.evaluate((workspace) => window.sessionStorage.getItem(`${workspace}:mossytrunk.list-urls`) ?? '', workspace)).not.toContain('restock');
    await choose(page, form.getByRole('combobox', { name: 'Produit' }), product.name);
    await form.getByRole('spinbutton', { name: 'Quantité commandée' }).fill('50');
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await form.getByLabel(`Prix total de ${product.name}`, { exact: true }).getByRole('spinbutton').fill('25');
    await form.getByRole('button', { name: 'Passer la commande' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Commande fournisseur passée.');
    expect(await page.evaluate((workspace): unknown => JSON.parse(window.localStorage.getItem(`${workspace}:mossytrunk.supplier-order-draft`) ?? 'null'), workspace)).toEqual(draft);

    await page.goto('/planning');
    await later.getByRole('button', { name: /^Plus tard/ }).click();
    const done = later.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(done).toContainText(`Commandé le ${dayIn(0)}`);
    await expect(done.getByRole('checkbox', { name: 'Commandé' })).toBeChecked();
    const lane = page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: event.name });
    await expect(lane.getByRole('img', { name: `Commander chez ${supplier.name} · ${dayIn(22)} · Commandé le ${dayIn(0)}` })).toBeVisible();

    await page.goto(`/events/${event.id}`);
    const ordered = page.getByRole('region', { name: 'Préparation' }).getByRole('listitem').filter({ hasText: supplier.name });
    await expect(ordered).toContainText(`Commandé le ${dayIn(0)}`);
    await expect(ordered.getByRole('link', { name: /^CMF-/ })).toBeVisible();
    await expect(ordered.getByRole('link', { name: 'Passer la commande' })).toHaveCount(0);
});

test('prepare a restock from an upcoming event page, ordered a lead time before its ready-by day and shown on the planning, and a started event offers none', async ({ page, request }) => {
    const supplier = await createSupplier(request, { leadDays: 7 });
    const event = await createEvent(request, { startDate: inDays(40), readyDaysBefore: 2 });
    const past = await createEvent(request, { startDate: inDays(-40) });
    const ongoing = await createEvent(request, { startDate: inDays(-1), endDate: inDays(1) });

    for (const started of [past, ongoing]) {
        await page.goto(`/events/${started.id}`);
        await expect(page.getByRole('heading', { level: 1, name: started.name })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Préparer un réassort' })).toHaveCount(0);
    }

    await page.goto(`/events/${event.id}`);
    const preparation = page.getByRole('region', { name: 'Préparation' });
    await preparation.getByRole('button', { name: 'Préparer un réassort' }).click();
    const dialog = page.getByRole('dialog', { name: 'Préparer un réassort' });
    await expect(dialog.getByRole('radio', { name: 'Une date' })).toHaveCount(0);
    await expect(dialog.getByRole('combobox', { name: 'Événement' })).toHaveCount(0);
    await choose(page, dialog.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await expect(dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' })).toHaveValue('7');
    await dialog.getByRole('button', { name: 'Préparer le réassort', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Réassort chez ${supplier.name} préparé.`);

    const restock = preparation.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(restock).toContainText(`Commander chez ${supplier.name}`);
    await expect(restock).toContainText(`À commander avant le ${dayIn(31)}`);
    await expect(restock).not.toContainText('Pour le');
    await expect(restock).not.toContainText(event.name);
    await expect(restock.getByRole('link', { name: 'Passer la commande' })).toBeVisible();

    await page.goto('/planning');
    const lane = page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: event.name });
    await expect(lane.getByRole('img', { name: `Prêt le ${dayIn(38)}` })).toBeAttached();
    await expect(lane.getByRole('img', { name: `Commander chez ${supplier.name} · ${dayIn(31)} · À commander` })).toBeAttached();
    const later = page.getByRole('region', { name: 'Plus tard' });
    await later.getByRole('button', { name: /^Plus tard/ }).click();
    const item = later.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(item).toContainText(event.name);
    await expect(item).toContainText('dans 31 j');
    await expect(item).toContainText(dayIn(31));

    await page.goto(`/events/${event.id}`);
    await restock.getByRole('checkbox', { name: 'Commandé' }).click();
    await expect(restock).toContainText(`Commandé le ${dayIn(0)}`);
    await expect(restock.getByRole('checkbox', { name: 'Commandé' })).toBeChecked();
});

test('an ongoing event keeps its restocks, and once past shows no preparation and does not ask for it', async ({ page, request }) => {
    const supplier = await createSupplier(request, { leadDays: 3 });
    const event = await createEvent(request, { startDate: inDays(20) });
    const planned = await request.post('/api/restocks', { data: { supplierId: supplier.id, note: null, eventId: event.id, leadDays: 3 } });
    expect(planned.status()).toBe(201);
    await planCollectionOn(request, event, [{ label: 'Dessins', days: 3 }]);
    const moved = await request.put(`/api/events/${event.id}`, { data: { name: event.name, location: 'Lyon', startDate: inDays(-1), endDate: inDays(1), readyDaysBefore: null } });
    expect(moved.ok()).toBe(true);

    await page.goto(`/events/${event.id}`);
    const preparation = page.getByRole('region', { name: 'Préparation' });
    const row = preparation.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(row.getByRole('checkbox', { name: 'Commandé' })).toBeVisible();
    await expect(row.getByRole('button', { name: 'Supprimer le réassort' })).toBeVisible();
    await expect(row.getByRole('button', { name: 'Modifier le réassort' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: "Modifier l'événement" });
    await fillDateRange(dialog.getByRole('group', { name: 'Dates', exact: true }), inDays(-20), inDays(-20));
    await dialog.getByRole('button', { name: "Enregistrer l'événement", exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Événement « ${event.name} » mis à jour.`);
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('heading', { level: 1, name: event.name })).toBeVisible();
    await expect(preparation).toHaveCount(0);

    const asked: string[] = [];
    page.on('request', (sent) => {
        if (sent.url().includes('/preparation')) asked.push(sent.url());
    });
    await page.reload();
    await expect(page.getByRole('heading', { level: 1, name: event.name })).toBeVisible();
    await page.waitForLoadState('networkidle');
    await expect(preparation).toHaveCount(0);
    expect(asked).toEqual([]);
});

test('a restock targets an event still to apply, and moves to another one once it is refused', async ({ page, request }) => {
    const supplier = await createSupplier(request, { leadDays: 7 });
    const wanted = { name: unique('Salon'), location: 'Lyon', startDate: inDays(40), endDate: inDays(40) };
    const created = await request.post('/api/events', { data: { ...wanted, status: 'to_apply' } });
    expect(created.status()).toBe(201);
    const { id } = await readJson(created, hasId);
    const other = await createEvent(request, { startDate: inDays(60) });

    await page.goto('/planning');
    await page.getByRole('button', { name: 'Préparer un réassort' }).click();
    const dialog = page.getByRole('dialog', { name: 'Préparer un réassort' });
    await choose(page, dialog.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    await choose(page, dialog.getByRole('combobox', { name: 'Événement' }), new RegExp(`^${wanted.name} .*Pas confirmé`));
    await dialog.getByRole('button', { name: 'Préparer le réassort', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Réassort chez ${supplier.name} préparé.`);
    await expect(page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: `${wanted.name} · Pas confirmé` })).toBeVisible();

    expect((await request.put(`/api/events/${id}`, { data: { ...wanted, status: 'refused' } })).ok()).toBe(true);
    await page.goto(`/events/${id}`);
    const preparation = page.getByRole('region', { name: 'Préparation' });
    const row = preparation.getByRole('listitem').filter({ hasText: supplier.name });
    await expect(row).toBeVisible();
    await expect(page.getByRole('button', { name: 'Préparer un réassort' })).toHaveCount(0);
    await row.getByRole('button', { name: 'Modifier le réassort' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier le réassort' });
    await expect(edit.getByRole('combobox', { name: 'Événement' })).toContainText('Événement refusé');
    await choose(page, edit.getByRole('combobox', { name: 'Événement' }), new RegExp(`^${other.name} `));
    await edit.getByRole('button', { name: 'Enregistrer le réassort', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Réassort chez ${supplier.name} modifié.`);
    await expect(preparation).toHaveCount(0);
});

test('a restock needs an upcoming event and a lead time', async ({ page, request }) => {
    const supplier = await createSupplier(request);
    const event = await createEvent(request, { startDate: inDays(20) });
    const ongoing = await createEvent(request, { startDate: inDays(-1), endDate: inDays(1) });

    await page.goto('/planning');
    await page.getByRole('button', { name: 'Préparer un réassort' }).click();
    const dialog = page.getByRole('dialog', { name: 'Préparer un réassort' });
    await choose(page, dialog.getByRole('combobox', { name: 'Fournisseur' }), supplier.name);
    const leadTime = dialog.getByRole('spinbutton', { name: 'Délai de commande en jours' });
    await leadTime.fill('4');
    await leadTime.press('Tab');
    await dialog.getByRole('button', { name: 'Préparer le réassort', exact: true }).click();
    await expect(dialog.getByRole('group', { name: 'Événement' })).toContainText("Choisissez l'événement pour lequel préparer ce réassort.");
    await expect(dialog.getByRole('group', { name: 'Événement' })).not.toContainText('facultatif', { ignoreCase: true });

    await dialog.getByRole('combobox', { name: 'Événement' }).click();
    await expect(page.getByRole('option', { name: ongoing.name })).toHaveCount(0);
    await page.getByRole('option', { name: event.name }).click();
    await leadTime.fill('');
    await leadTime.press('Tab');
    await dialog.getByRole('button', { name: 'Préparer le réassort', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText("Le délai de commande doit être d'au moins 1 jour.");
});

for (const language of ['fr-FR', 'en-US']) {
    test.describe(language, () => {
        test.use({ locale: language });

        test(`no text of a restock row on an event page overflows its cell (${language})`, async ({ page, request }) => {
            const supplier = await createSupplier(request, { leadDays: 7 });
            const event = await createEvent(request, { startDate: `${new Date().getFullYear() + 2}-01-07` });
            await planRestock(request, supplier, event, 'Anticonstitutionnellement_autocollants_holographiques_v2_final');
            const ordered = await planRestock(request, supplier, event, 'cartes postales');
            expect((await request.put(`/api/restocks/${ordered.id}/ordered`, { data: { ordered: true } })).ok()).toBe(true);
            await page.goto(`/events/${event.id}`);
            await expect(page.locator('.restock-row')).toHaveCount(2);

            for (const width of [390, 1280, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                const overflowing = await page.evaluate(() => [...document.querySelectorAll('.restock-row')].flatMap((row) => [...row.children]
                    .filter((cell) => {
                        const box = cell.getBoundingClientRect();
                        const next = cell.nextElementSibling?.getBoundingClientRect();
                        if (next && next.left > box.left && next.top < box.bottom && box.right > next.left - parseFloat(getComputedStyle(row).columnGap) + 1) {
                            return true;
                        }
                        return [...cell.querySelectorAll('*'), cell].some((el) => el.getBoundingClientRect().right > box.right + 1 || (el.clientWidth > 0 && el.scrollWidth > el.clientWidth + 1))
                            || box.right > row.getBoundingClientRect().right + 1;
                    })
                    .map((cell) => cell.textContent.trim())));
                expect(overflowing, `at ${width}px`).toEqual([]);
            }
        });
    });
}
