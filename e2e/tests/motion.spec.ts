import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { createCategory, createProduct } from './support/api.ts';
import { hasId, readJson } from './support/json.ts';
import { boxOf } from './support/box.ts';
import { unique, uniqueDay } from './support/unique.ts';

const animationsOf = (locator: Locator) => locator.evaluate((element) => element.getAnimations({ subtree: true }).length);

const slidesOf = (locator: Locator) => locator.evaluate((element) => element.getAnimations({ subtree: true }).filter((animation) => animation instanceof CSSAnimation && animation.animationName === 'segmented-slide').length);

const sizeOf = async (locator: Locator) => {
    const { width, height } = await boxOf(locator);
    return [Math.round(width), Math.round(height)];
};

const TWO_SMALL_LINES = [{ quantity: 3, totalPrice: 900 }, { quantity: 3, totalPrice: 900 }];

async function unpacking(page: Page, request: APIRequestContext, figures = TWO_SMALL_LINES) {
    const product = await createProduct(request, { name: unique('Affiche'), variants: ['A4', 'A5'] });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Atelier') } }), hasId);
    const lines = ['A4', 'A5'].map((variant, index) => ({ productId: product.id, variant, ...figures[index] }));
    const order = await readJson(await request.post('/api/supplier-orders', { data: { supplierId: supplier.id, orderedOn: '2026-09-01', lines } }), hasId);
    await page.goto(`/supplier-orders/${order.id}`);
    await page.getByRole('button', { name: 'Déballer le colis' }).click();
}

const motionsOf = (locator: Locator) => locator.evaluate((element) => element.getAnimations({ subtree: true }).filter((animation) => !(animation instanceof CSSTransition) || ['transform', 'opacity', 'display'].includes(animation.transitionProperty)).length);

const shiftOf = (panel: Locator) => panel.evaluate((element) => new DOMMatrixReadOnly(getComputedStyle(element).transform).m41);

async function restDay(page: Page) {
    await page.goto('/settings');
    const card = page.getByRole('region', { name: 'Planning', exact: true });
    return { card, combobox: card.getByRole('combobox', { name: 'Jour de repos' }) };
}

test('a choice made with the keyboard loses nothing typed after it, and the page answers while the list closes', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    const { card, combobox } = await restDay(page);
    const margin = card.getByRole('spinbutton', { name: 'Marge des commandes (%)' });

    await combobox.press('Enter');
    await expect(page.getByRole('listbox').locator(':focus')).toHaveCount(1);
    await page.keyboard.press('Home');
    await expect(page.getByRole('option').first()).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('option', { name: 'lundi' })).toBeFocused();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    await page.keyboard.type('7');
    await expect(margin).toHaveValue(/7/);
    await expect(combobox).toContainText('lundi');

    const below = await boxOf(margin);
    await combobox.click();
    await page.getByRole('option', { name: 'mardi' }).click();
    await page.mouse.click(below.x + below.width / 2, below.y + below.height / 2);
    await expect(margin).toBeFocused();
});

test('a menu closed and opened again while it moves stays usable, and Escape pressed twice closes a list then its pop-in', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau produit' });
    const category = dialog.getByRole('combobox', { name: 'Catégorie' });
    await createCategory(request, unique('Print'));

    await category.press('Enter');
    await expect(page.getByRole('listbox')).toBeVisible();
    await page.keyboard.press('Escape');
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);

    const { card, combobox } = await restDay(page);
    await expect(card).toBeVisible();
    await page.addStyleTag({ content: ':root { --duration-180: 1s; }' });
    await combobox.press('Enter');
    const list = page.locator('.select__content');
    expect(await animationsOf(list)).toBeGreaterThan(0);
    await expect(list.locator(':focus')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await page.keyboard.press('Enter');
    await expect(list).not.toHaveAttribute('inert');
    await expect(list.locator(':focus')).toHaveCount(1);
    await page.keyboard.press('Home');
    await expect(page.getByRole('option').first()).toBeFocused();
});

test('a row action runs once when Enter is pressed twice, its menu reopens usable, and a confirmation gives the focus back', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    const product = await createProduct(request, {});
    await page.goto('/products');
    const actions = page.getByRole('button', { name: `Actions : ${product.displayName}`, exact: true });
    const menu = page.locator('.row-actions__content');

    await actions.press('Enter');
    await expect(menu.locator(':focus')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await page.keyboard.press('Enter');
    await expect(menu).not.toHaveAttribute('inert');
    await expect(menu.locator(':focus')).toHaveCount(1);
    await page.keyboard.press('End');
    await expect(page.getByRole('menuitem', { name: 'Supprimer' })).toBeFocused();

    await page.keyboard.press('Enter');
    const confirmation = page.getByRole('alertdialog');
    await expect(confirmation).toBeVisible();
    await expect(menu).toHaveCount(0);
    await expect(confirmation.locator(':focus')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await expect(actions).toBeFocused();

    const writes: string[] = [];
    page.on('request', (sent) => { if (sent.method() !== 'GET') writes.push(sent.url()); });
    await actions.press('Enter');
    await page.getByRole('menuitem', { name: 'Archiver' }).focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    await expect(page.getByTestId('toast')).toHaveCount(1);
    expect(writes).toHaveLength(1);
});

test('the background of a segmented choice slides to the chosen item, and jumps there with reduced motion', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto('/products');
    const kinds = page.getByRole('group', { name: 'Articles ou fournitures' });
    await expect(kinds).toBeVisible();
    expect(await animationsOf(kinds)).toBe(0);

    const items = kinds.locator('.segmented__item');
    await page.addStyleTag({ content: ':root { --duration-180: 1s; }' });
    await items.nth(1).click();
    expect(await slidesOf(items.nth(1))).toBe(1);
    await items.nth(0).click();
    await expect(items.nth(0)).toHaveClass(/segmented__item--slides/);
    await expect(items.nth(0)).not.toHaveClass(/segmented__item--slides/);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await items.nth(1).click();
    await expect(items.nth(1)).toHaveAttribute('data-state', 'on');
    expect(await slidesOf(items.nth(1))).toBe(0);
});

test('a saved setting says so in its button without changing its width, and a refused one does not', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto('/settings');
    const card = page.getByRole('region', { name: 'Planning', exact: true });
    const submit = card.locator('button[type="submit"]');
    const atRest = await sizeOf(submit);

    await submit.click();
    await expect(submit).toHaveAccessibleName('Enregistré');
    expect(await sizeOf(submit)).toEqual(atRest);
    await expect(submit).toBeFocused();
    await expect(submit).toHaveAccessibleName('Enregistrer');
    expect(await sizeOf(submit)).toEqual(atRest);

    const margin = card.getByRole('spinbutton', { name: 'Marge', exact: false }).first();
    await submit.click();
    await expect(submit).toHaveAccessibleName('Enregistré');
    await margin.fill('');
    await margin.press('Tab');
    await submit.click();
    await expect(card.getByRole('alert')).toBeVisible();
    await expect(submit).toHaveAccessibleName('Enregistrer');
});

const translationsOf = (locator: Locator) => locator.evaluate((element) => element.getAnimations().filter((animation) => animation instanceof CSSTransition && animation.transitionProperty === 'translate').length);

const originOf = (menu: Locator) => menu.evaluate((element) => {
    const [x = 0, y = 0] = getComputedStyle(element).transformOrigin.split(' ').map(parseFloat);
    const { offsetLeft, offsetTop } = element as HTMLElement;
    const wrapper = element.parentElement?.getBoundingClientRect();
    return { x: (wrapper?.x ?? 0) + offsetLeft + x, y: (wrapper?.y ?? 0) + offsetTop + y };
});

test('the messages left slide into the place of a closed one, and do not move with reduced motion', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto('/settings');
    const save = page.getByRole('region', { name: 'Planning', exact: true }).locator('button[type="submit"]');
    const toasts = page.getByTestId('toast');
    await save.click();
    await expect(toasts).toHaveCount(1);
    await save.click();
    await expect(toasts).toHaveCount(2);

    const [older, newer] = [toasts.nth(0), toasts.nth(1)];
    await expect.poll(async () => await animationsOf(older) + await animationsOf(newer)).toBe(0);
    const below = await boxOf(newer);
    const above = await boxOf(older);
    expect(Math.round(below.y - (above.y + above.height))).toBe(8);

    await page.addStyleTag({ content: ':root { --duration-240: 2s; }' });
    await newer.getByRole('button', { name: 'Fermer' }).click();
    await expect(toasts).toHaveCount(1);
    expect(await translationsOf(older)).toBe(1);
    const lowest = async () => Math.round((await boxOf(older)).y + above.height);
    await older.evaluate((element) => element.getAnimations().forEach((animation) => animation.finish()));
    expect(await lowest()).toBe(Math.round(below.y + below.height));

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.reload();
    await save.click();
    await expect(toasts).toHaveCount(1);
    await save.click();
    await expect(toasts).toHaveCount(2);
    await toasts.nth(1).getByRole('button', { name: 'Fermer' }).click();
    await expect(toasts).toHaveCount(1);
    expect(await translationsOf(older)).toBe(0);
    expect(await lowest()).toBe(Math.round(below.y + below.height));
});

test('a filtered list keeps its items while it closes, and reopened at once it is still read', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    const product = await createProduct(request, { name: unique('Brume') });
    await createProduct(request, {});
    await page.goto('/discounts');
    await page.getByRole('button', { name: 'Nouvelle remise' }).click();
    const field = page.getByRole('dialog', { name: 'Nouvelle remise' }).locator('.target-search__input').first();
    const list = page.locator('.target-search__content');
    const options = list.locator('[role="option"]');

    await field.click();
    await field.fill(product.name);
    await expect(options).toHaveCount(1);
    await page.addStyleTag({ content: ':root { --duration-120: 2s; }' });
    await page.keyboard.press('Escape');
    await expect(list).toHaveAttribute('inert');
    await expect(options).toHaveCount(1);

    await field.pressSequentially(product.name);
    await expect(list).not.toHaveAttribute('inert');
    await expect(page.getByRole('option', { name: product.name })).toBeVisible();

    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const combobox = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' }).getByRole('combobox', { name: 'Produit' });
    await page.addStyleTag({ content: ':root { --duration-120: 2s; }' });
    await combobox.click();
    await combobox.fill(product.name);
    await page.getByRole('option', { name: product.displayName }).click();
    await combobox.click();
    await expect(page.getByRole('option', { name: product.displayName })).toBeVisible();
});

test('on a narrow screen a menu grows from the control that opened it', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/settings');
    const account = page.locator('.account-menu__trigger');
    await account.click();
    const menu = page.locator('.account-menu__content');
    await expect(menu).toBeVisible();
    await expect.poll(() => animationsOf(menu)).toBe(0);
    const trigger = await boxOf(account);
    const { x } = await originOf(menu);
    expect(x).toBeGreaterThanOrEqual(trigger.x);
    expect(x).toBeLessThanOrEqual(trigger.x + trigger.width);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.keyboard.press('Escape');
    expect(await page.evaluate(() => document.querySelectorAll('.popover').length)).toBe(0);
});

test('a parcel moves from line to line in the direction of the step, and a double click moves by one', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await unpacking(page, request);
    const panels = page.locator('.reception__panel');
    const current = page.locator('.reception__panel--current');
    const button = (name: string | RegExp) => current.getByRole('button', { name });
    expect(await motionsOf(page.locator('.reception'))).toBe(0);
    await page.addStyleTag({ content: ':root { --duration-100: 3s; --duration-240: 3s; }' });

    await button(/^Tout est arrivé/).dblclick();
    await expect(current).toContainText('Ligne 2 sur 2');
    expect(await shiftOf(current)).toBeGreaterThan(0);
    await expect(panels.nth(0)).toBeVisible();
    await expect(panels.nth(0)).toHaveAttribute('inert');
    await expect(button(/^Tout est arrivé/)).toBeFocused();

    await button('Précédent').click();
    await expect(current).toContainText('Ligne 1 sur 2');
    await expect(current).not.toHaveAttribute('inert');
    await expect(button('Annuler')).toBeFocused();

    await button('Suivant').dblclick();
    await expect(current).toContainText('Ligne 2 sur 2');
    await expect(current.getByRole('spinbutton')).toHaveValue('');
    await button('Précédent').dblclick();
    await expect(current).toContainText('Ligne 1 sur 2');
    await expect(current.getByRole('spinbutton')).toHaveValue('3');

    const atRest = () => expect.poll(() => motionsOf(page.locator('.reception'))).toBe(0);
    const second = page.getByRole('list', { name: 'Lignes à contrôler' }).getByRole('button').nth(1);
    await atRest();
    await second.click();
    expect(await shiftOf(current)).toBeGreaterThan(0);
    await atRest();
    await button('Précédent').click();
    expect(await shiftOf(current)).toBeLessThan(0);
    await second.click();
    await button(/^Tout est arrivé/).click();
    await button('Valider le déballage').click();
    await expect(page.getByText('Reçue', { exact: true })).toBeVisible();
    await expect(page.locator('[class*="supplier-order-page__badge-leave"]')).toHaveCount(0);
});

test('with reduced motion a parcel changes line at once', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await unpacking(page, request);
    const current = page.locator('.reception__panel--current');
    await current.getByRole('button', { name: /^Tout est arrivé/ }).click();
    await expect(current).toContainText('Ligne 2 sur 2');
    expect(await motionsOf(page.locator('.reception'))).toBe(0);
    await expect(page.locator('.reception__panel').nth(0)).toBeHidden();
});

test('a double click on Vérifier leaves the focus on the title of the review', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await unpacking(page, request);
    const current = page.locator('.reception__panel--current');
    await current.getByRole('button', { name: /^Tout est arrivé/ }).press('Enter');
    await current.getByRole('spinbutton').fill('3');
    await current.getByRole('spinbutton').press('Tab');

    await current.getByRole('button', { name: 'Vérifier' }).dblclick();

    await expect(current.getByRole('heading', { level: 3 })).toBeFocused();
});

test('on a phone a double tap on Tout est arrivé does not count the next line, whatever comes under it', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.setViewportSize({ width: 390, height: 844 });
    await unpacking(page, request, [{ quantity: 1200, totalPrice: 123_456 }, { quantity: 3, totalPrice: 300 }]);
    const current = page.locator('.reception__panel--current');
    const conform = current.getByRole('button', { name: /^Tout est arrivé/ });

    await conform.dblclick({ position: { x: 129, y: (await boxOf(conform)).height / 2 } });

    await expect(current).toContainText('Ligne 2 sur 2');
    await expect(current.getByRole('spinbutton')).toHaveValue('');
});

test('a held Enter on a button of the parcel moves by one line', async ({ page, request }) => {
    await unpacking(page, request);
    const current = page.locator('.reception__panel--current');
    const hold = async () => {
        for (let repeat = 0; repeat < 3; repeat++) await page.keyboard.down('Enter');
        await page.keyboard.up('Enter');
    };

    await current.getByRole('button', { name: /^Tout est arrivé/ }).focus();
    await hold();
    await expect(current).toContainText('Ligne 2 sur 2');
    await expect(current.getByRole('spinbutton')).toHaveValue('');

    await current.getByRole('button', { name: 'Précédent' }).focus();
    await hold();
    await expect(current).toContainText('Ligne 1 sur 2');
    await expect(current.getByRole('spinbutton')).toHaveValue('3');
});

for (const [reducedMotion, moves] of [['no-preference', true], ['reduce', false]] satisfies ['no-preference' | 'reduce', boolean][]) {
    test(`a status change moves only after the first load, with motion set to ${reducedMotion}`, async ({ page, request }) => {
        await page.emulateMedia({ reducedMotion });
        const day = uniqueDay();
        const created = await request.post('/api/events', { data: { name: unique('Salon'), location: 'Lyon', startDate: day, endDate: day, status: 'applied' } });
        const event = await readJson(created, hasId);
        await page.addInitScript(() => document.addEventListener('transitionrun', (run) => {
            if (run.propertyName === 'opacity' && run.target instanceof Element && run.target.matches('.reveal, .event-header__item, .event-detail-page__actions')) document.documentElement.dataset['statusMoved'] = 'yes';
        }));
        await page.goto(`/events/${event.id}`);
        await page.getByRole('button', { name: 'Modifier', exact: true }).click();
        const dialog = page.getByRole('dialog', { name: "Modifier l'événement" });
        await expect(dialog.getByRole('radio', { name: 'Un mois, jours à préciser' })).toBeVisible();
        await expect(page.locator('html')).not.toHaveAttribute('data-status-moved');
        await page.keyboard.press('Escape');
        await page.getByRole('button', { name: 'Accepté' }).click();
        await expect(page.getByRole('link', { name: "Faire l'inventaire" })).toBeVisible();
        await expect(page.locator('html[data-status-moved]')).toHaveCount(moves ? 1 : 0);
    });
}

for (const [reducedMotion, moves] of [['no-preference', true], ['reduce', false]] satisfies ['no-preference' | 'reduce', boolean][]) {
    test(`the calendar slides only when its period changes, with motion set to ${reducedMotion}`, async ({ page, request }) => {
        await page.emulateMedia({ reducedMotion });
        const day = uniqueDay();
        await request.post('/api/events', { data: { name: unique('Salon'), location: 'Lyon', startDate: day, endDate: day, status: 'to_apply' } });
        await page.addInitScript(() => document.addEventListener('transitionrun', (run) => {
            if (run.propertyName === 'translate' && run.target instanceof Element && run.target.matches('.event-calendar__slide')) document.documentElement.dataset['calendarMoved'] = String(Math.sign(parseFloat(getComputedStyle(run.target).translate)));
        }));
        await page.goto('/events/calendar');
        const next = page.getByRole('button', { name: 'Avancer de 3 mois' });
        await expect(page.locator('.event-calendar__row').nth(1)).toBeVisible();
        await expect(page.locator('html')).not.toHaveAttribute('data-calendar-moved');
        await next.click();
        await next.click();
        await expect(page).toHaveURL(/from=/);
        await expect(page.locator('html[data-calendar-moved="1"]')).toHaveCount(moves ? 1 : 0);
        await expect.poll(() => page.locator('.event-calendar__slide').evaluateAll((slides) => slides.every((slide) => ['none', '0px', '0%'].includes(getComputedStyle(slide).translate)))).toBe(true);
        await page.getByRole('button', { name: 'Reculer de 3 mois' }).click();
        await expect(page.locator('html[data-calendar-moved="-1"]')).toHaveCount(moves ? 1 : 0);
        await page.evaluate(() => delete document.documentElement.dataset['calendarMoved']);
        await page.getByRole('button', { name: "Aujourd'hui" }).click();
        await expect(page).not.toHaveURL(/from=/);
        await expect(page.locator('html[data-calendar-moved="-1"]')).toHaveCount(moves ? 1 : 0);
    });
}
