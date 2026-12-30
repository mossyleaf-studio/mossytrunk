import AxeBuilder from '@axe-core/playwright';
import { test, expect } from './support/test.ts';
import { fillDate, fillDateRange } from './support/date.ts';
import { unique, uniqueDay } from './support/unique.ts';
import { hasId, readJson } from './support/json.ts';

test('schedule an event and track its expenses', async ({ page }) => {
    const name = unique('Japan Expo');
    const start = uniqueDay();
    const end = uniqueDay(2);

    await page.goto('/events');
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).locator('form');
    await form.getByLabel('Nom').fill(name);
    await form.getByLabel('Lieu').fill('Villepinte');
    await fillDateRange(form.getByRole('group', { name: 'Dates', exact: true }), start, end);
    await form.getByRole('button', { name: "Créer l'événement" }).click();

    await expect(page.getByTestId('toast')).toContainText(`Événement « ${name} » créé.`);
    await page.getByRole('link', { name }).click();

    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    for (const [label, amount] of [['Stand', '300'], ['Train', '89.50']] satisfies [string, string][]) {
        await page.getByRole('button', { name: 'Ajouter une dépense' }).click();
        const expense = page.getByRole('dialog', { name: 'Nouvelle dépense' });
        await expense.getByLabel('Libellé').fill(label);
        await expense.getByLabel('Montant').pressSequentially(amount);
        await expense.getByRole('button', { name: 'Ajouter la dépense' }).click();
        await expect(expense).toHaveCount(0);
    }

    await expect(page.getByRole('row', { name: /Total/ })).toContainText('389,50');

    await page.getByRole('button', { name: 'Modifier Stand' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la dépense' });
    await expect(edit.getByLabel('Montant')).toHaveValue(/^300,00/);
    await edit.getByLabel('Montant').fill('320');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Dépense « Stand » modifiée.');
    await expect(page.getByRole('row', { name: /Total/ })).toContainText('409,50');

    await page.getByRole('button', { name: 'Supprimer Train' }).click();
    await expect(page.getByRole('row', { name: /Total/ })).toContainText('320,00');

    const target = page.getByRole('region', { name: 'Objectif de ventes' });
    await expect(target.getByTestId('target-total')).toContainText('366,98');
    await expect(target.getByTestId('target-per-day')).toContainText('122,33');
});

test('an empty event form counts its errors and focuses the first invalid field, then an overlapping event is refused', async ({ page, request }) => {
    const { createEvent } = await import('./support/api.ts');
    const day = uniqueDay();
    await createEvent(request, { startDate: day, endDate: day });
    await page.goto('/events');
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).locator('form');
    await form.getByRole('button', { name: "Créer l'événement" }).click();

    await expect(form.getByText(/^\d+ champs? à corriger\.$/)).toBeVisible();
    await expect(form.getByLabel('Nom')).toBeFocused();

    await form.getByLabel('Nom').fill(unique('Second'));
    await form.getByLabel('Lieu').fill('Lyon');
    await fillDateRange(form.getByRole('group', { name: 'Dates', exact: true }), day, day);
    await form.getByRole('button', { name: "Créer l'événement" }).click();
    await expect(form.getByRole('alert').filter({ hasText: 'chevauchent' })).toBeVisible();
});

test('an ongoing event shows its sales target', async ({ page, request }) => {
    const { createEvent } = await import('./support/api.ts');
    const today = Date.parse(new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Paris' }).format(new Date()));
    const day = (offset: number) => new Date(today + offset * 86_400_000).toISOString().slice(0, 10);
    const event = await createEvent(request, { startDate: day(-1), endDate: day(1) });
    const expense = await request.post(`/api/events/${event.id}/expenses`, { data: { label: 'Stand', amount: 32_000 } });
    expect(expense.status()).toBe(201);

    await page.goto(`/events/${event.id}`);

    const target = page.getByRole('region', { name: 'Objectif de ventes' });
    await expect(target.getByTestId('target-total')).toContainText('366,98');
    await expect(target.getByTestId('target-per-day')).toContainText('122,33');

    const { createProduct } = await import('./support/api.ts');
    const product = await createProduct(request, { sellingPrice: 10_000 });
    const order = await request.post('/api/orders', { data: { placedAt: `${day(-1)}T11:00`, lines: [{ productId: product.id, variant: null, quantity: 1 }] } });
    expect(order.status()).toBe(201);

    await page.reload();

    await expect(target.getByTestId('target-remaining')).toContainText('266,98');
    await expect(target.getByTestId('target-remaining-per-day')).toContainText('133,49');
    await expect(target).toContainText('Reste par jour sur 2 jours');
});

test('share an expense with the next event', async ({ page, request }) => {
    const { createEvent } = await import('./support/api.ts');
    const first = await createEvent(request, { startDate: uniqueDay() });
    const second = await createEvent(request, { startDate: uniqueDay(3) });

    await page.goto(`/events/${first.id}`);
    await page.getByRole('button', { name: 'Ajouter une dépense' }).click();
    const expense = page.getByRole('dialog', { name: 'Nouvelle dépense' });
    await expense.getByLabel('Libellé').fill('Nappe');
    await expense.getByLabel('Montant').fill('100');
    await expense.getByRole('switch', { name: 'Répartir sur plusieurs événements' }).click();
    await expense.getByRole('spinbutton', { name: "Nombre d'événements" }).fill('10');
    await expense.getByRole('button', { name: 'Ajouter la dépense' }).click();
    await expect(expense).toHaveCount(0);
    await expect(page.getByRole('row', { name: /Nappe/ })).toContainText('partagée sur 2 événements');
    await expect(page.getByRole('row', { name: /Total/ })).toContainText('50,00');

    await page.goto(`/events/${second.id}`);
    const shared = page.getByRole('row', { name: /Nappe/ });
    await expect(shared).toContainText(`Dépense de ${first.name}`);
    await expect(shared).toContainText('50,00');
    await expect(shared.getByRole('button', { name: 'Modifier Nappe' })).toHaveCount(0);
});

test('record donations received at an event', async ({ page, request }) => {
    const { createEvent } = await import('./support/api.ts');
    const event = await createEvent(request, { startDate: uniqueDay() });

    await page.goto(`/events/${event.id}`);
    for (const [label, amount] of [['Boîte à dons', '25'], ['', '5']] satisfies [string, string][]) {
        await page.getByRole('button', { name: 'Plus', exact: true }).click();
        await page.getByRole('menuitem', { name: 'Ajouter un don' }).click();
        const donation = page.getByRole('dialog', { name: 'Nouveau don' });
        await donation.getByLabel('Montant').fill(amount);
        await donation.getByLabel('Libellé').fill(label);
        await donation.getByRole('button', { name: 'Ajouter le don' }).click();
        await expect(donation).toHaveCount(0);
    }

    const donations = page.getByRole('region', { name: 'Dons' });
    await expect(donations.getByRole('row', { name: /Total/ })).toContainText('30,00');
    await donations.getByRole('button', { name: 'Supprimer Don', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Don de 5,00');
    await expect(donations.getByRole('row', { name: /Total/ })).toContainText('25,00');
});

test('event report details expenses, orders, URSSAF and the result', async ({ page, request }) => {
    const { createEvent, createProduct } = await import('./support/api.ts');
    const event = await createEvent(request);
    const print = await createProduct(request, { name: unique('Print'), sellingPrice: 1_500, buyingPrice: 500 });
    const mystery = await createProduct(request, { name: unique('Mystère'), sellingPrice: 1_000, buyingPrice: 0 });
    await request.post(`/api/events/${event.id}/expenses`, { data: { label: 'Stand', amount: 10_000 } });
    for (const lines of [
        [{ productId: print.id, variant: null, quantity: 10 }],
        [{ productId: mystery.id, variant: null, quantity: 1 }],
    ]) {
        const response = await request.post('/api/orders', { data: { placedAt: `${event.startDate}T11:00`, lines } });
        expect(response.status()).toBe(201);
    }

    await page.goto(`/events/${event.id}`);
    const report = page.locator('.event-report');
    await expect(report.locator('.receipt__line')).toHaveText([
        /Chiffre d'affaires\s*160,00/,
        /Coût d'achat\s*−\s*50,00/,
        /Dépenses\s*−\s*100,00/,
        /URSSAF.*−\s*20,48/,
        /Résultat\s*=\s*−10,48/,
    ]);

    await expect(report.getByTestId('event-result')).toHaveText(/−10,48|-10,48/);

    const recap = report.getByTestId('order-recap');
    await recap.getByText(mystery.category.name, { exact: true }).click();
    await expect(recap.locator('.order-recap__row', { hasText: mystery.name }).getByRole('img', { name: "Coût d'achat inconnu (0 €)" })).toBeVisible();

    await report.getByLabel('Afficher le détail des articles').uncheck();
    await expect(recap).toHaveCount(0);
    await page.reload();
    await expect(report.getByLabel('Afficher le détail des articles')).not.toBeChecked();
    await report.getByLabel('Afficher le détail des articles').check();

    await report.getByRole('link', { name: 'Voir les commandes' }).click();
    await expect(page.getByRole('combobox', { name: 'Événement' })).toHaveText(event.name);
    await expect(page.getByRole('row')).toHaveCount(4);
});

test('order recap groups sales by category, product and variant', async ({ page, request }) => {
    const { createEvent, createProduct, createCategory } = await import('./support/api.ts');
    const event = await createEvent(request);
    const printCategory = await createCategory(request, unique('Print'));
    const foret = await createProduct(request, { name: 'Forêt', sellingPrice: 1_500, variants: ['A4', 'A3'], category: printCategory });
    const response = await request.post('/api/orders', {
        data: {
            placedAt: `${event.startDate}T11:00`,
            lines: [
                { productId: foret.id, variant: 'A4', quantity: 2 },
                { productId: foret.id, variant: 'A3', quantity: 1 },
            ],
        },
    });
    expect(response.status()).toBe(201);

    await page.goto(`/events/${event.id}`);
    const recap = page.getByTestId('order-recap');
    const group = recap.locator('.order-recap__group', { hasText: printCategory.name });
    await expect(group.locator('.order-recap__row--group')).toContainText('3 art.');
    await group.locator('.order-recap__row--group').click();
    const product = group.locator('.order-recap__product', { hasText: foret.displayName });
    await product.locator('.order-recap__row--product').click();
    await expect(product.locator('.order-recap__row--variant', { hasText: 'A4' })).toContainText('30,00');
    await expect(product.locator('.order-recap__row--variant', { hasText: 'A3' })).toContainText('15,00');
});

test('pick a multi-day range from the calendar', async ({ page }) => {
    let start = uniqueDay();
    while (Number(start.slice(8)) > 25) {
        start = uniqueDay();
    }
    const end = uniqueDay(2);
    const name = unique('Festival');

    await page.goto('/events');
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).locator('form');
    await form.getByLabel('Nom').fill(name);
    await form.getByLabel('Lieu').fill('Nantes');
    const dates = form.getByRole('group', { name: 'Dates', exact: true });
    await fillDate(dates, start);
    await dates.getByRole('button', { name: 'Ouvrir le calendrier' }).click();
    await page.locator(`.date-picker__content [data-value="${end}"]`).click();
    await expect(page.locator('.date-picker__content')).toHaveCount(0);
    await form.getByRole('button', { name: "Créer l'événement" }).click();

    await expect(page.getByTestId('toast')).toContainText(`Événement « ${name} » créé.`);
    await expect(page.getByRole('link', { name: new RegExp(name) })).toContainText('→');
});

test('an event to apply to is kept by month, then confirmed from its page', async ({ page }) => {
    const name = unique('Salon à candidater');
    const start = uniqueDay();
    const end = uniqueDay(1);

    await page.goto('/events');
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).locator('form');
    await form.getByLabel('Nom').fill(name);
    await form.getByLabel('Lieu').fill('Villepinte');
    await form.getByRole('radio', { name: /^Pas encore confirmée/ }).click();
    await form.getByRole('radio', { name: 'Un mois, jours à préciser' }).click();
    await form.getByRole('combobox', { name: 'Mois' }).click();
    await page.getByRole('option').last().click();
    await form.getByRole('radio', { name: 'À une date' }).click();
    await fillDate(form.getByRole('group', { name: 'Date de fermeture' }), '2026-12-20');
    await form.getByRole('button', { name: "Créer l'événement" }).click();

    const row = page.getByRole('row', { name });
    await expect(row).toContainText('À candidater');
    await expect(row).toContainText('jours à préciser');
    await expect(row).toContainText('candidatures closes');
    await row.getByRole('link', { name }).click();
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    await expect(page.getByRole('link', { name: "Faire l'inventaire" })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Dépenses engagées' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const edit = page.getByRole('dialog', { name: "Modifier l'événement" }).locator('form');
    const dates = edit.getByRole('group', { name: 'Dates', exact: true });
    await edit.getByRole('radio', { name: 'Jours précis' }).click();
    await fillDateRange(dates, start, end);
    await edit.getByRole('radio', { name: 'Un mois, jours à préciser' }).click();
    await edit.getByRole('radio', { name: /^Confirmée/ }).click();
    await expect(dates.getByRole('alert')).toHaveText('Un événement confirmé a besoin de ses jours précis.');
    await edit.getByRole('button', { name: "Enregistrer l'événement" }).click();
    await expect(edit).toBeVisible();
    await edit.getByRole('radio', { name: 'Jours précis' }).click();
    await expect(dates.getByRole('alert')).toHaveCount(0);
    await edit.getByRole('button', { name: "Enregistrer l'événement" }).click();

    await expect(page.getByRole('link', { name: "Faire l'inventaire" })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Dépenses engagées' })).toBeVisible();
});

test('the calendar shows an application and its event on one row and keeps its period', async ({ page, request }) => {
    const name = unique('Calendrier');
    const month = (ahead: number) => new Date(Date.UTC(new Date().getUTCFullYear(), new Date().getUTCMonth() + ahead, 1)).toISOString().slice(0, 10);
    const created = await request.post('/api/events', { data: { name, location: 'Lyon', startDate: month(8), endDate: month(8), status: 'to_apply', closing: 'day', closesOn: month(2) } });
    expect(created.status()).toBe(201);
    const rival = await request.post('/api/events', { data: { name: unique('Voisin'), location: 'Lyon', startDate: month(8), endDate: month(8), status: 'confirmed' } });
    expect(rival.status()).toBe(201);
    const last = await request.post('/api/events', { data: { name: unique('Dernier'), location: 'Lyon', startDate: month(11), endDate: month(11), status: 'applied', closing: 'day', closesOn: month(11) } });
    expect(last.status()).toBe(201);

    await page.goto('/events');
    await page.getByRole('link', { name: 'Calendrier', exact: true }).click();
    const row = page.getByRole('listitem').filter({ hasText: name });
    await expect(row).toContainText(/Ouvertes, encore \d+ jours/);
    await expect(row.getByRole('img', { name: new RegExp(`Candidatures de ${name} : ouverture inconnue, clôture le`) })).toBeVisible();
    await expect(row.getByRole('img', { name: new RegExp(`^${name} :`) })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Calendrier', exact: true })).toHaveAttribute('aria-current', 'page');
    await expect(row).toContainText('Mêmes jours');
    await expect(row).toContainText(/Lyon, 1er \S+ \d{4}/);
    await expect(page.getByRole('heading', { level: 2, name: /^\p{Lu}.+ \d{4} – /u })).toBeVisible();
    const closing = row.locator('.event-calendar__text--application');
    await expect(closing).toHaveText(/^1er /);
    await expect(closing).toHaveCSS('font-weight', '600');
    await expect(page.getByRole('heading', { level: 2, name: 'À candidater' })).toHaveCSS('text-transform', 'none');
    const months = await page.locator('.event-calendar__month-name').evaluateAll((names) => Math.max(...names.map((each) => each.getBoundingClientRect().bottom)));
    expect((await page.locator('.event-calendar__today-label').boundingBox())?.y).toBeGreaterThanOrEqual(months);
    const coveredTexts = () => page.locator('.event-calendar__row').evaluateAll((rows) => rows.flatMap((each) => {
        const boxes = (selector: string) => [...each.querySelectorAll(selector)].map((element) => ({ element, box: element.getBoundingClientRect() }));
        const texts = boxes('.event-calendar__text:not([data-hidden])');
        const others = [...boxes('.event-calendar__mark:not([aria-hidden])'), ...texts];

        return texts.filter(({ element, box }) => others.some((other) => other.element !== element
            && box.left < other.box.right - 1 && other.box.left < box.right - 1 && box.top < other.box.bottom - 1 && other.box.top < box.bottom - 1))
            .map(({ element }) => element.textContent);
    }));
    expect(await coveredTexts()).toEqual([]);
    const { violations } = await new AxeBuilder({ page }).include('.app-layout__main').analyze();
    expect(violations.filter((violation) => violation.impact === 'serious' || violation.impact === 'critical')).toEqual([]);

    const next = page.getByRole('button', { name: 'Avancer de 3 mois' });
    const now = page.getByRole('button', { name: "Aujourd'hui" });
    await expect(now).toBeDisabled();
    const style = (element: Element) => [getComputedStyle(element).borderTop, getComputedStyle(element).borderRadius, element.getBoundingClientRect().height];
    await expect.poll(() => next.evaluate(style)).toEqual(await now.evaluate(style));
    await next.click();
    await next.click();
    await now.click();
    await expect(page).not.toHaveURL(/from=/);
    await expect(now).toBeDisabled();
    await expect(now).toBeFocused();
    await next.click();
    await next.click();
    await expect(next).toBeFocused();
    await expect(page).toHaveURL(/from=\d{4}-\d{2}/);
    const period = page.url();
    const added = unique('Ajouté');
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).locator('form');
    await form.getByLabel('Nom').fill(added);
    await form.getByLabel('Lieu').fill('Lyon');
    await fillDateRange(form.getByRole('group', { name: 'Dates', exact: true }), month(7), month(7));
    await form.getByRole('button', { name: "Créer l'événement" }).click();
    await expect(page.getByRole('link', { name: added })).toBeVisible();
    await expect(page).toHaveURL(period);
    await row.getByRole('link', { name }).click();
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL(period);
    await expect(row).toBeVisible();

    await page.setViewportSize({ width: 390, height: 800 });
    await page.goto('/events/calendar');
    await expect(row).toBeVisible();
    expect(await coveredTexts()).toEqual([]);
    const mark = row.getByRole('img', { name: new RegExp(`Candidatures de ${name}`) });
    await mark.evaluate((element) => {
        const scroller = element.closest('.event-calendar__viewport');
        const label = element.closest('.event-calendar__row')?.querySelector('.event-calendar__label');
        if (scroller && label) scroller.scrollLeft += element.getBoundingClientRect().left - label.getBoundingClientRect().left;
    });
    await expect.poll(() => page.locator('.event-calendar__viewport').evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
    await mark.focus();
    const names = await row.locator('.event-calendar__label').boundingBox();
    await expect.poll(async () => (await mark.boundingBox())?.x).toBeGreaterThanOrEqual((names?.x ?? 0) + (names?.width ?? 0) - 1);
});

test('the priority, attendance and notes of an event are typed, refused in words and shown as typed', async ({ page, request }) => {
    const day = uniqueDay();
    const event = await readJson(await request.post('/api/events', { data: { name: unique('Salon'), location: 'Lyon', startDate: day, endDate: day, status: 'applied' } }), hasId);
    await page.goto(`/events/${event.id}`);
    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const form = page.getByRole('dialog').locator('form');
    const priority = form.locator('input[aria-label="Priorité"]');
    const attendance = form.locator('input[aria-label="Fréquentation"]');
    const notes = form.getByRole('textbox', { name: /^Notes/ });
    const save = form.getByRole('button', { name: "Enregistrer l'événement" });
    await expect(priority).toHaveValue('0');
    await expect(attendance).toHaveValue('');
    await expect(priority.locator('..').locator('.number-field__step--decrement')).toBeDisabled();

    await priority.fill('');
    await priority.pressSequentially('1.5');
    await attendance.fill('-2');
    await save.click();
    await expect(form).toContainText('Indiquez un nombre entier.');
    await expect(form).toContainText('Ce nombre ne peut pas être négatif.');
    await expect(priority).toHaveValue('1,5');
    await expect(attendance).toHaveValue('-2');

    await priority.fill('2');
    await attendance.fill('0');
    await notes.fill('<img src=x onerror=alert(1)>');
    await notes.press('Enter');
    await notes.pressSequentially('https://example.org');
    await save.click();

    await expect(page.getByTestId('toast')).toContainText('mis à jour');
    await page.reload();
    await expect(page.getByText('Priorité 2')).toBeVisible();
    await expect(page.getByText('Fréquentation : 0')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Notes' }).locator('p')).toHaveText('<img src=x onerror=alert(1)>\nhttps://example.org', { useInnerText: true });
});

test('an application and its answer are each recorded in one click', async ({ page, request }) => {
    const day = uniqueDay();
    const event = await readJson(await request.post('/api/events', { data: { name: unique('Salon'), location: 'Lyon', startDate: day, endDate: day, status: 'to_apply' } }), hasId);
    await page.goto(`/events/${event.id}`);

    await page.getByRole('button', { name: "J'ai candidaté" }).dblclick();
    await expect(page.getByTestId('toast')).toContainText('mis à jour');
    await expect(page.getByRole('button', { name: 'Accepté' })).toBeVisible();
    await expect(page.getByRole('link', { name: "Faire l'inventaire" })).toHaveCount(0);
    await expect(page.getByRole('button', { name: "J'ai candidaté" })).toHaveCount(0);

    await page.getByRole('button', { name: 'Accepté' }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('link', { name: "Faire l'inventaire" })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Modifier', exact: true })).toBeFocused();
    for (const name of ["J'ai candidaté", 'Abandonner', 'Accepté', 'Refusé']) await expect(page.getByRole('button', { name, exact: true })).toHaveCount(0);
});

test('an application is refused or dropped, taken back to apply, and the focus stays on the page', async ({ page, request }) => {
    const day = uniqueDay();
    const event = await readJson(await request.post('/api/events', { data: { name: unique('Salon'), location: 'Lyon', startDate: day, endDate: day, status: 'to_apply', applicationLink: 'https://example.org' } }), hasId);
    await page.goto(`/events/${event.id}`);
    const card = page.getByRole('region', { name: 'Candidature' });
    const edit = page.getByRole('button', { name: 'Modifier', exact: true });
    const answer = async (name: string) => {
        await card.getByRole('button', { name, exact: true }).click();
        await expect(edit).toBeFocused();
    };
    await expect(card.getByRole('link', { name: 'Ouvrir le formulaire' })).toHaveAttribute('target', '_blank');
    await expect(card).toContainText('Pas encore');

    await answer('Abandonner');
    await answer('Revenir à « À candidater »');
    await answer("J'ai candidaté");
    await expect(card).not.toContainText('Pas encore');
    await answer('Refusé');
    await expect(card.getByRole('button')).toHaveCount(1);
    await answer('Revenir à « À candidater »');
    await expect(card).toContainText('Pas encore');
});

test('the view switch slides from one view to the other, and only then', async ({ page }) => {
    await page.addInitScript(() => document.addEventListener('animationstart', (event) => {
        if (event.animationName === 'segmented-slide') document.documentElement.dataset['slid'] = String(Number(document.documentElement.dataset['slid'] ?? 0) + 1);
    }, true));
    const slid = () => page.evaluate(() => Number(document.documentElement.dataset['slid'] ?? 0));
    const view = (name: string) => page.getByRole('link', { name, exact: true });
    await page.goto('/events/calendar');
    await expect(view('Calendrier')).toHaveAttribute('aria-current', 'page');
    expect(await slid()).toBe(0);

    await view('Liste').click();
    await expect.poll(slid).toBe(1);
    await view('Calendrier').press('Enter');
    await expect.poll(slid).toBe(2);
    await page.goBack();
    await expect(view('Liste')).toHaveAttribute('aria-current', 'page');
    await expect.poll(slid).toBe(3);
    await page.reload();
    await expect(view('Liste')).toHaveAttribute('aria-current', 'page');
    expect(await slid()).toBe(0);
});

test('accepting an event kept by month asks for its exact days', async ({ page, request }) => {
    const [taken, free] = [uniqueDay(), uniqueDay()];
    const other = unique('Salon pris');
    await request.post('/api/events', { data: { name: other, location: 'Lyon', startDate: taken, endDate: taken } });
    const event = await readJson(await request.post('/api/events', { data: { name: unique('Salon'), location: 'Lyon', startDate: `${free.slice(0, 7)}-01`, endDate: new Date(Date.UTC(Number(free.slice(0, 4)), Number(free.slice(5, 7)), 0)).toISOString().slice(0, 10), approximate: true, status: 'applied' } }), hasId);
    await page.goto(`/events/${event.id}`);
    const accept = page.getByRole('button', { name: 'Accepté' });
    const dates = page.getByRole('group', { name: 'Dates', exact: true });
    const confirm = page.getByRole('button', { name: "Confirmer l'événement" });

    await accept.click();
    await expect(dates.getByRole('spinbutton').first()).toBeFocused();
    await page.getByRole('button', { name: 'Annuler' }).click();
    await expect(confirm).toHaveCount(0);
    await expect(accept).toBeFocused();

    await accept.click();
    await confirm.click();
    await expect(page.getByRole('alert').first()).toBeVisible();
    await fillDateRange(dates, taken, taken);
    await confirm.click();
    await expect(page.getByRole('alert').filter({ hasText: other })).toBeVisible();
    await expect(dates.getByRole('spinbutton').first()).toHaveText(/\d/);
    await fillDateRange(dates, free, free);
    let release = () => {};
    const held = new Promise<void>((resolve) => { release = resolve; });
    await page.route(`**/api/events/${event.id}`, async (route) => {
        if (route.request().method() === 'PUT') await held;
        await route.fallback();
    });
    await confirm.click();
    await expect(page.getByRole('button', { name: 'Refusé' })).toBeDisabled();
    await expect(accept).toBeDisabled();
    release();
    await expect(page.getByRole('link', { name: "Faire l'inventaire" })).toBeVisible();
    await expect(confirm).toHaveCount(0);
});

test('a refused event says its release is still linked until another date is chosen', async ({ page, request }) => {
    const [start, other] = [uniqueDay(), uniqueDay()];
    const event = await readJson(await request.post('/api/events', { data: { name: unique('Foire'), location: 'Arras', startDate: start, endDate: start, status: 'applied' } }), hasId);
    const design = await readJson(await request.post('/api/designs', { data: { name: unique('Renard'), collectionId: null, notes: '' } }), hasId);
    expect((await request.post(`/api/designs/${design.id}/release`, { data: { eventId: event.id, steps: [{ label: 'Impression', days: 2 }] } })).status()).toBe(201);
    await page.goto(`/events/${event.id}`);
    const linked = page.getByText('L\'événement est refusé. La sortie y est toujours liée.');
    await expect(page.getByRole('button', { name: 'Modifier la sortie' })).toBeVisible();
    await expect(linked).toHaveCount(0);

    await page.getByRole('button', { name: 'Refusé' }).click();
    await expect(linked).toBeVisible();
    await page.getByRole('button', { name: 'Choisir une autre date' }).click();
    const dialog = page.getByRole('dialog', { name: 'Modifier la sortie' });
    await dialog.getByRole('radio', { name: 'Une date' }).click();
    await fillDate(dialog.getByRole('group', { name: 'Date de sortie' }), other);
    await dialog.getByRole('button', { name: 'Enregistrer la sortie', exact: true }).click();
    await expect(linked).toHaveCount(0);
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('heading', { level: 1 })).toBeFocused();
    await page.keyboard.press('Space');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('a release leaving a refused event puts the focus on the preparation heading', async ({ page, request }) => {
    await page.setViewportSize({ width: 390, height: 700 });
    const start = uniqueDay();
    const event = await readJson(await request.post('/api/events', { data: { name: unique('Foire'), location: 'Arras', startDate: start, endDate: start, status: 'applied' } }), hasId);
    for (const name of [unique('Renard'), unique('Loutre')]) {
        const design = await readJson(await request.post('/api/designs', { data: { name, collectionId: null, notes: '' } }), hasId);
        expect((await request.post(`/api/designs/${design.id}/release`, { data: { eventId: event.id, steps: [{ label: 'Impression', days: 2 }] } })).status()).toBe(201);
    }
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie') } }), hasId);
    expect((await request.post('/api/restocks', { data: { supplierId: supplier.id, note: null, eventId: event.id, leadDays: 7 } })).status()).toBe(201);
    await page.goto(`/events/${event.id}`);
    await page.getByRole('button', { name: 'Refusé' }).click();

    const heading = page.getByRole('heading', { name: 'Préparation' });
    const dialog = page.getByRole('dialog', { name: 'Modifier la sortie' });
    await expect(page.getByRole('button', { name: 'Choisir une autre date' }).first()).toBeVisible();
    const kept = page.getByRole('button', { name: 'Modifier la sortie' }).first();
    await kept.press('Enter');
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(kept).toBeFocused();
    await kept.press('Enter');
    await dialog.getByRole('button', { name: 'Enregistrer la sortie', exact: true }).press('Enter');
    await expect(dialog).toHaveCount(0);
    await expect(kept).toBeFocused();
    for (const [opener, left] of [['Modifier la sortie', 1], ['Choisir une autre date', 0]] satisfies [string, number][]) {
        await page.getByRole('button', { name: opener }).first().press('Enter');
        await dialog.getByRole('radio', { name: 'Une date' }).click();
        await fillDate(dialog.getByRole('group', { name: 'Date de sortie' }), uniqueDay());
        await dialog.getByRole('button', { name: 'Enregistrer la sortie', exact: true }).press('Enter');
        await expect(page.getByRole('button', { name: opener })).toHaveCount(left);
        await expect(dialog).toHaveCount(0);
        await expect(heading).toBeFocused();
        await expect(heading).toBeInViewport();
        await expect(heading).toHaveCSS('outline-style', 'solid');
    }
    await page.keyboard.press('Space');
    await expect(page.getByRole('checkbox', { name: 'Commandé' })).not.toBeChecked();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('region', { name: 'Préparation' }).locator(':focus')).toHaveCount(1);
});
