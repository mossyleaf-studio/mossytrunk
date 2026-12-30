import type { Locator } from '@playwright/test';
import { isNamed } from './support/views.ts';
import { hasId, readJson } from './support/json.ts';
import { boxOf } from './support/box.ts';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { choose } from './support/select.ts';
import { fillDate } from './support/date.ts';
import { unique, uniqueDay } from './support/unique.ts';
import { createEvent } from './support/api.ts';

const shortDate = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeZone: 'UTC' });
const dayBefore = (iso: string, days: number) => shortDate.format(new Date(Date.parse(iso) - days * 86_400_000)).replace(/^1 /, '1er ');
const span = (iso: string, from: number, to: number) => (from === to ? dayBefore(iso, from) : `${dayBefore(iso, from)} → ${dayBefore(iso, to)}`);
const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Paris' }).format(new Date());
const inDays = (days: number) => new Date(Date.parse(today) + days * 86_400_000).toISOString().slice(0, 10);
const dayIn = (days: number) => dayBefore(inDays(days), 0);
const dayMonthIn = (days: number) => new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(inDays(days))).replace(/^1 /, '1er ');
const between = (from: number, to: number) => `${dayIn(from)} → ${dayIn(to)}`;

const MARGIN = "Jours de marge avant l'événement";

async function setMargin(field: Locator, days: number) {
    await field.fill(String(days));
    await field.press('Tab');
}

async function createCollection(request: APIRequestContext) {
    const name = unique('Sous-bois');
    const response = await request.post('/api/design-collections', { data: { name, description: '' } });
    expect(response.status()).toBe(201);
    return { id: (await readJson(response, hasId)).id, name };
}

async function createDesign(request: APIRequestContext, collectionId: string | null = null) {
    const name = unique('Renard');
    const response = await request.post('/api/designs', { data: { name, collectionId, notes: '' } });
    expect(response.status()).toBe(201);
    return { id: (await readJson(response, hasId)).id, name };
}

type Step = { label: string; days: number; waiting?: boolean };
type Release = { collectionId?: string; designId?: string; day?: string; eventId?: string; steps: Step[] };

async function planRelease(request: APIRequestContext, { collectionId, designId, ...data }: Release) {
    const url = collectionId ? `/api/design-collections/${collectionId}/release` : `/api/designs/${designId}/release`;
    const response = await request.post(url, { data });
    expect(response.status()).toBe(201);
}

async function defineTemplate(request: APIRequestContext, steps: Step[]) {
    const response = await request.put('/api/planning-settings', { data: { steps, readyDaysBefore: 3, restDay: null } });
    expect(response.status()).toBe(204);
}

async function setDays(scope: Locator, step: number, days: number | string) {
    const field = scope.getByRole('spinbutton', { name: `Jours de l'étape ${step}` });
    await field.fill(String(days));
    await field.press('Tab');
}

test.beforeEach(async ({ request }) => {
    await defineTemplate(request, []);
});

test('a waiting step and a rest day are set in the settings, and a started waiting step is waited for on the planning', async ({ page, request }) => {
    await page.goto('/settings');
    const card = page.getByRole('region', { name: 'Planning', exact: true });
    await choose(page, card.getByRole('combobox', { name: 'Jour de repos' }), 'lundi');
    await card.getByRole('button', { name: 'Ajouter une étape' }).click();
    await card.getByRole('textbox', { name: "Nom de l'étape 1" }).fill('Impression');
    await setDays(card, 1, 10);
    await card.getByRole('checkbox', { name: 'Étape 1 en attente' }).click();
    await card.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText('Réglages du planning enregistrés.');

    await page.reload();
    await expect(card.getByRole('combobox', { name: 'Jour de repos' })).toContainText('lundi');
    await expect(card.getByRole('checkbox', { name: 'Étape 1 en attente' })).toBeChecked();

    await defineTemplate(request, []);
    const collection = await createCollection(request);
    await planRelease(request, { collectionId: collection.id, day: inDays(3), steps: [{ label: 'Impression', days: 5, waiting: true }, { label: 'Photos', days: 1 }] });
    await page.goto('/planning');

    const waiting = page.getByRole('region', { name: 'En attente' });
    const impression = waiting.getByRole('listitem').filter({ hasText: 'Impression' });
    await expect(impression).toContainText('En attente');
    await expect(impression).toContainText(dayIn(1));
    await expect(page.getByRole('region', { name: 'Cette semaine' }).getByRole('listitem').filter({ hasText: 'Impression' })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Cette semaine' }).getByRole('listitem').filter({ hasText: 'Photos' })).toBeVisible();
    const lane = page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: collection.name });
    await expect(lane.getByRole('img', { name: `Impression · ${collection.name} · ${between(-3, 1)} · En attente` })).toBeVisible();
});

test('define the release steps and the margin in the settings: add, reorder, remove, save, and keep a refused margin from being lost', async ({ page, request }) => {
    await defineTemplate(request, []);
    await page.goto('/settings');
    const card = page.getByRole('region', { name: 'Planning', exact: true });

    const margin = card.getByRole('spinbutton', { name: MARGIN });
    await expect(margin).toHaveValue('3');
    await setMargin(margin, 5);

    for (const [index, [label, days]] of ([['Dessins', 3], ['Impression', 2], ['Photos', 1]] satisfies [string, number][]).entries()) {
        await card.getByRole('button', { name: 'Ajouter une étape' }).click();
        await card.getByRole('textbox', { name: `Nom de l'étape ${index + 1}` }).fill(label);
        await setDays(card, index + 1, days);
    }
    await card.getByRole('button', { name: "Monter l'étape 3" }).click();
    await expect(card.getByRole('textbox', { name: "Nom de l'étape 2" })).toHaveValue('Photos');
    await card.getByRole('button', { name: "Retirer l'étape 3" }).click();
    await card.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText('Réglages du planning enregistrés.');

    await page.reload();
    await expect(card.getByRole('textbox', { name: /^Nom de l'étape/ })).toHaveCount(2);
    await expect(card.getByRole('textbox', { name: "Nom de l'étape 1" })).toHaveValue('Dessins');
    await expect(card.getByRole('spinbutton', { name: "Jours de l'étape 1" })).toHaveValue('3');
    await expect(card.getByRole('textbox', { name: "Nom de l'étape 2" })).toHaveValue('Photos');
    await expect(card.getByRole('spinbutton', { name: "Jours de l'étape 2" })).toHaveValue('1');
    await expect(margin).toHaveValue('5');

    await margin.fill('');
    await margin.press('Tab');
    await card.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(card.getByRole('alert')).toContainText('Indiquez la marge en jours, 0 pour le jour même.');

    const prompted = page.waitForEvent('dialog');
    const reloaded = page.reload();
    const dialog = await prompted;
    expect(dialog.type()).toBe('beforeunload');
    await dialog.accept();
    await reloaded;
    await expect(margin).toHaveValue('5');
});

test('a step lasts half days and can count per design, in the settings and on the collection', async ({ page, request }) => {
    await defineTemplate(request, []);
    await page.goto('/settings');
    const card = page.getByRole('region', { name: 'Planning', exact: true });
    await card.getByRole('button', { name: 'Ajouter une étape' }).click();
    await card.getByRole('textbox', { name: "Nom de l'étape 1" }).fill('Croquis');
    await setDays(card, 1, '0,5');
    await card.getByRole('checkbox', { name: "Étape 1 par design" }).click();
    await expect(card).toContainText('jour par design');
    await card.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText('Réglages du planning enregistrés.');

    await page.reload();
    await expect(card.getByRole('spinbutton', { name: "Jours de l'étape 1" })).toHaveValue('0,5');
    await expect(card.getByRole('checkbox', { name: "Étape 1 par design" })).toBeChecked();

    const { id, name: collection } = await createCollection(request);
    await createDesign(request, id);
    await createDesign(request, id);
    await createDesign(request, id);
    const day = uniqueDay();
    await page.goto(`/designs?collection=${id}`);
    const shelf = page.getByRole('region', { name: collection });
    await shelf.getByRole('button', { name: 'Planifier la sortie' }).click();
    const dialog = page.getByRole('dialog', { name: 'Planifier la sortie' });
    await fillDate(dialog.getByRole('group', { name: 'Date de sortie' }), day);
    await expect(dialog.getByRole('checkbox', { name: "Étape 1 par design" })).toBeChecked();
    await dialog.getByRole('button', { name: 'Ajouter une étape' }).click();
    await dialog.getByRole('textbox', { name: "Nom de l'étape 2" }).fill('Vernis');
    await setDays(dialog, 2, '0,5');
    await dialog.getByRole('button', { name: 'Planifier la sortie', exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText(`Sortie de « ${collection} » planifiée.`);

    const step = (label: string) => shelf.getByRole('region', { name: 'Planning de sortie' }).getByRole('listitem').filter({ hasText: label });
    await expect(step('Croquis')).toContainText('1,5 jour au total (0,5 par design)');
    await expect(step('Croquis')).toContainText(span(day, 2, 1));
    await expect(step('Vernis')).toContainText(span(day, 1, 1));
});

test('plan a collection release on an event, tick a step, move it to a date, then cancel it', async ({ page, request }) => {
    await defineTemplate(request, [{ label: 'Dessins', days: 3 }, { label: 'Impression', days: 2 }, { label: 'Photos', days: 1 }]);
    const { id, name: collection } = await createCollection(request);
    const event = await createEvent(request);

    await page.goto(`/designs?collection=${id}`);
    const shelf = page.getByRole('region', { name: collection });
    await shelf.getByRole('button', { name: 'Planifier la sortie' }).click();
    const dialog = page.getByRole('dialog', { name: 'Planifier la sortie' });
    await dialog.getByRole('radio', { name: 'Un événement' }).click();
    await dialog.getByRole('radiogroup', { name: 'Événement' }).getByRole('radio', { name: new RegExp(`^${event.name} `) }).click();
    await expect(dialog).toContainText("3 jours avant l'événement.");
    await expect(dialog.getByRole('textbox', { name: "Nom de l'étape 1" })).toHaveValue('Dessins');
    await expect(dialog.getByRole('textbox', { name: "Nom de l'étape 3" })).toHaveValue('Photos');
    await dialog.getByRole('button', { name: 'Planifier la sortie', exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText(`Sortie de « ${collection} » planifiée.`);

    const timeline = shelf.getByRole('region', { name: 'Planning de sortie' });
    await expect(timeline).toContainText(dayBefore(event.startDate, 0));
    await expect(timeline).toContainText(event.name);
    const step = (label: string) => timeline.getByRole('listitem').filter({ hasText: label });
    await expect(step('Dessins')).toContainText(span(event.startDate, 8, 6));
    await expect(step('Impression')).toContainText(span(event.startDate, 5, 4));
    await expect(step('Photos')).toContainText(span(event.startDate, 3, 3));
    await expect(step('Photos')).toContainText('À venir');

    await step('Dessins').getByRole('checkbox', { name: 'Dessins' }).click();
    await expect(step('Dessins')).toContainText('Fait');

    const day = uniqueDay();
    await timeline.getByRole('button', { name: 'Modifier la sortie' }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la sortie' });
    await edit.getByRole('radio', { name: 'Une date' }).click();
    await fillDate(edit.getByRole('group', { name: 'Date de sortie' }), day);
    await setDays(edit, 3, 2);
    await edit.getByRole('button', { name: 'Enregistrer la sortie', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Sortie de « ${collection} » modifiée.`);

    await expect(timeline).toContainText(dayBefore(day, 0));
    await expect(timeline).not.toContainText(event.name);
    await expect(step('Photos')).toContainText(span(day, 2, 1));
    await expect(step('Impression')).toContainText(span(day, 4, 3));
    await expect(step('Dessins')).toContainText(span(day, 7, 5));
    await expect(step('Dessins')).toContainText('Fait');

    await shelf.getByRole('button', { name: 'Annuler la sortie' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler la sortie' }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Sortie de « ${collection} » annulée.`);
    await expect(timeline).toHaveCount(0);
    await expect(shelf.getByRole('button', { name: 'Planifier la sortie' })).toBeVisible();
});

test('a design follows its collection release until it is planned on its own', async ({ page, request }) => {
    await defineTemplate(request, [{ label: 'Croquis', days: 2 }]);
    const collection = await createCollection(request);
    const collectionDay = uniqueDay();
    await planRelease(request, { collectionId: collection.id, day: collectionDay, steps: [{ label: 'Dessins', days: 3 }] });
    const design = await createDesign(request, collection.id);

    await page.goto(`/designs/${design.id}`);
    const inherited = page.getByText(`Sortie de la collection ${collection.name}`);
    await expect(inherited).toBeVisible();
    await expect(inherited.getByRole('link', { name: collection.name })).toHaveAttribute('href', `/designs?collection=${collection.id}`);
    await expect(page.getByRole('link', { name: collection.name })).toHaveCount(2);
    const timeline = page.getByRole('region', { name: 'Planning de sortie' });
    await expect(timeline).toContainText(dayBefore(collectionDay, 0));
    await expect(timeline.getByRole('listitem').filter({ hasText: 'Dessins' })).toContainText(span(collectionDay, 3, 1));
    await expect(timeline.getByRole('button', { name: 'Modifier la sortie' })).toHaveCount(0);
    await expect(timeline.getByRole('checkbox', { name: 'Dessins' })).toBeDisabled();

    const day = uniqueDay();
    await page.getByRole('button', { name: 'Planifier ce design à part' }).click();
    const dialog = page.getByRole('dialog', { name: 'Planifier la sortie' });
    await expect(dialog.getByRole('textbox', { name: "Nom de l'étape 1" })).toHaveValue('Croquis');
    await fillDate(dialog.getByRole('group', { name: 'Date de sortie' }), day);
    await dialog.getByRole('button', { name: 'Planifier la sortie', exact: true }).click();
    await expect(page.getByTestId('toast')).toContainText(`Sortie de « ${design.name} » planifiée.`);

    await expect(page.getByText(`Sortie de la collection ${collection.name}`)).toHaveCount(0);
    await expect(timeline).toContainText(dayBefore(day, 0));
    await expect(timeline.getByRole('listitem').filter({ hasText: 'Croquis' })).toContainText(span(day, 2, 1));
    await expect(timeline.getByRole('button', { name: 'Modifier la sortie' })).toBeVisible();
});

async function arrangeLateNearAndFarSteps(request: APIRequestContext) {
    const collection = await createCollection(request);
    await planRelease(request, { collectionId: collection.id, day: inDays(1), steps: [{ label: 'Encrage', days: 3 }, { label: 'Vernis', days: 1 }] });
    const design = await createDesign(request);
    await planRelease(request, { designId: design.id, day: inDays(40), steps: [{ label: 'Annonce', days: 1 }] });
    return { collection, design };
}

test('the planning page opens on the steps left to do by block, late first, then draws them on the overview', async ({ page, request }) => {
    const { collection, design } = await arrangeLateNearAndFarSteps(request);

    await page.goto('/dashboard');
    await page.getByRole('navigation').getByRole('link', { name: 'Planning' }).click();
    await expect(page).toHaveURL(/\/planning$/);

    await expect(page.getByRole('group', { name: 'Résumé du planning' })).toHaveCount(0);
    const agenda = page.getByRole('region', { name: 'À faire', exact: true });
    const overview = page.getByRole('region', { name: "Vue d'ensemble" });
    await expect(agenda.getByRole('region').first()).toHaveAccessibleName('En retard');
    expect((await boxOf(agenda)).y).toBeLessThan((await boxOf(overview)).y);

    const late = page.getByRole('region', { name: 'En retard' });
    const thisWeek = page.getByRole('region', { name: 'Cette semaine' });
    const later = page.getByRole('region', { name: 'Plus tard' });
    const encrage = late.getByRole('listitem').filter({ hasText: 'Encrage' });
    await expect(encrage).toContainText('il y a 1 j');
    await expect(encrage).toContainText(dayIn(-1));
    await expect(encrage).toContainText('3 jours');
    await expect(encrage).toContainText('En retard');
    await expect(encrage.getByRole('link', { name: collection.name })).toHaveAttribute('href', `/designs?collection=${collection.id}`);
    const vernis = thisWeek.getByRole('listitem').filter({ hasText: 'Vernis' });
    await expect(vernis).toContainText("Aujourd'hui");
    await expect(vernis).toContainText(dayIn(0));
    await expect(vernis).toContainText(`Sortie le ${dayIn(1)}`);

    const laterToggle = later.getByRole('button', { name: /^Plus tard/ });
    await expect(laterToggle).toContainText('1');
    await expect(laterToggle).toHaveAttribute('aria-expanded', 'false');
    await expect(later.getByRole('listitem')).toHaveCount(0);
    await laterToggle.click();
    const annonce = later.getByRole('listitem').filter({ hasText: 'Annonce' });
    await expect(annonce).toContainText('dans 39 j');
    await expect(annonce).toContainText(dayIn(39));
    await expect(annonce.getByRole('link', { name: design.name })).toHaveAttribute('href', `/designs/${design.id}`);

    const collectionLane = overview.getByRole('group', { name: collection.name });
    await expect(collectionLane.getByRole('img', { name: `Encrage · ${collection.name} · ${between(-3, -1)} · En retard` })).toBeVisible();
    await expect(collectionLane.getByRole('img', { name: `Vernis · ${collection.name} · ${dayIn(0)} · En cours` })).toBeVisible();
    await expect(overview.getByRole('group', { name: design.name }).getByRole('img', { name: `Annonce · ${design.name} · ${dayIn(39)} · À venir` })).toBeAttached();

    await encrage.getByRole('checkbox', { name: 'Encrage' }).click();
    await expect(late).toHaveCount(0);
    await expect(collectionLane.getByRole('img', { name: `Encrage · ${collection.name} · ${between(-3, -1)} · Fait` })).toBeVisible();
});

test('the overview draws a lane per upcoming event with its ready-by flag, its releases and its restocks', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: inDays(10) });
    const empty = await createEvent(request, { startDate: inDays(20), endDate: inDays(21) });
    const collection = await createCollection(request);
    await planRelease(request, { collectionId: collection.id, eventId: event.id, steps: [{ label: 'Dessins', days: 2 }, { label: 'Photos', days: 1 }] });
    const design = await createDesign(request);
    await planRelease(request, { designId: design.id, day: inDays(2), steps: [{ label: 'Annonce', days: 1 }] });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie'), leadDays: 5 } }), isNamed);
    const supplierName = supplier.name;
    const other = await readJson(await request.post('/api/suppliers', { data: { name: unique('Cartonnerie'), leadDays: 5 } }), isNamed);
    for (const { id } of [supplier, other]) {
        const planned = await request.post('/api/restocks', { data: { supplierId: id, note: null, eventId: event.id, leadDays: 5 } });
        expect(planned.status()).toBe(201);
    }

    await page.goto('/planning');
    const overview = page.getByRole('region', { name: "Vue d'ensemble" });
    const lane = overview.getByRole('group', { name: event.name });
    await expect(lane.getByRole('img', { name: `Prêt le ${dayIn(7)}` })).toBeVisible();
    await expect(lane.getByRole('img', { name: `${event.name} · ${dayIn(10)}` })).toBeVisible();
    await expect(lane.getByRole('img', { name: `Dessins · ${collection.name} · ${between(5, 6)} · À venir` })).toBeVisible();
    await expect(lane.getByRole('img', { name: `Photos · ${collection.name} · ${dayIn(7)} · À venir` })).toBeVisible();
    const diamond = lane.getByRole('img', { name: `Commander chez ${supplierName} · ${dayIn(2)} · À commander` });
    const otherDiamond = lane.getByRole('img', { name: `Commander chez ${other.name} · ${dayIn(2)} · À commander` });
    await expect(diamond).toBeVisible();
    await expect(otherDiamond).toBeVisible();
    expect((await boxOf(diamond)).y).not.toBe((await boxOf(otherDiamond)).y);
    await expect(overview.getByRole('group', { name: empty.name }).getByRole('img', { name: `Prêt le ${dayIn(17)}` })).toBeVisible();
    await expect(overview.getByRole('group', { name: design.name }).getByRole('img', { name: `Annonce · ${design.name} · ${dayIn(1)} · À venir` })).toBeVisible();

    await lane.getByRole('img', { name: /^Dessins/ }).focus();
    await expect(page.getByTestId('timeline-tooltip')).toContainText('Dessins');
    await expect(page.getByTestId('timeline-tooltip')).toContainText(between(5, 6));

    const thisWeek = page.getByRole('region', { name: 'Cette semaine' });
    await expect(thisWeek.getByRole('listitem').filter({ hasText: 'Annonce' })).toContainText('Demain');
    await expect(thisWeek.getByRole('listitem').filter({ hasText: supplierName })).toContainText('dans 2 j');
    const dessins = thisWeek.getByRole('listitem').filter({ hasText: 'Dessins' });
    await expect(dessins).toContainText('dans 5 j');
    await expect(dessins).toContainText(dayIn(5));
    await expect(dessins).toContainText(event.name);
});

test('the overview keeps a late step that ended before its first week, on its left edge', async ({ page, request }) => {
    const collection = await createCollection(request);
    await planRelease(request, { collectionId: collection.id, day: inDays(12), steps: [{ label: 'Croquis', days: 2 }, { label: 'Encrage', days: 30 }] });

    await page.goto('/planning');
    await expect(page.getByRole('region', { name: 'En retard' })).toBeVisible();
    const lane = page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: collection.name });
    await expect(lane.getByRole('img', { name: `Croquis · ${collection.name} · ${between(-20, -19)} · En retard` })).toBeVisible();
});

async function planRestock(request: APIRequestContext, supplier: { id: string }, event: { id: string }, note: string | null) {
    const planned = await request.post('/api/restocks', { data: { supplierId: supplier.id, note, eventId: event.id, leadDays: 5 } });
    expect(planned.status()).toBe(201);
    return readJson(planned, hasId);
}

test('two restocks of the same supplier for the same event read differently on the overview, with their state beside the diamond', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: inDays(30) });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie'), leadDays: 5 } }), isNamed);
    await planRestock(request, supplier, event, 'stickers holo');
    const postcards = await planRestock(request, supplier, event, 'cartes postales');
    expect((await request.put(`/api/restocks/${postcards.id}/ordered`, { data: { ordered: true } })).ok()).toBe(true);

    await page.goto('/planning');
    const lane = page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: event.name });
    await expect(lane.getByText('stickers holo')).toBeVisible();
    await expect(lane.getByText('cartes postales')).toBeVisible();
    await expect(lane.getByText(supplier.name, { exact: true })).toHaveCount(2);
    await expect(lane.getByText('Commander chez')).toHaveCount(0);
    await expect(lane.getByText(`à commander avant le ${dayMonthIn(22)}`)).toBeVisible();
    await expect(lane.getByText('commandé', { exact: true })).toBeVisible();
});

test('on the overview nothing is cut at 1440 and the text beside a diamond stays inside the chart', async ({ page, request }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const event = await createEvent(request, { startDate: inDays(10) });
    const collection = await createCollection(request);
    await planRelease(request, { collectionId: collection.id, eventId: event.id, steps: [{ label: 'Dessins', days: 5 }, { label: 'Photos', days: 1 }] });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie'), leadDays: 5 } }), isNamed);
    await planRestock(request, supplier, event, 'stickers holo');
    await planRestock(request, supplier, await createEvent(request, { startDate: inDays(60) }), null);

    await page.goto('/planning');
    const overview = page.getByRole('region', { name: "Vue d'ensemble" });
    await expect(overview.getByText('stickers holo')).toBeVisible();

    const cramped = overview.locator('.planning-timeline__item--segment[data-cramped]');
    await expect(cramped).not.toHaveCount(0);
    await expect(cramped.first().locator('.planning-timeline__segment-text')).toBeHidden();
    const problems = await page.evaluate(() => {
        const box = (selector: string) => {
            const found = document.querySelector(selector);
            if (!found) throw new Error(`Nothing matches ${selector}`);
            return found.getBoundingClientRect();
        };
        const chart = box('.planning-timeline__chart');
        const label = box('.planning-timeline__label');
        const cut = [...document.querySelectorAll('.planning-timeline__name, .planning-timeline__meta, .planning-timeline__item--segment:not([data-cramped])')].filter((el) => el.scrollWidth > el.clientWidth);
        const outside = [...document.querySelectorAll('.planning-timeline__diamond-text')].filter((el) => {
            const box = el.getBoundingClientRect();
            return box.right > chart.right || box.left < label.right;
        });
        return { cut: cut.map((el) => el.textContent), outside: outside.map((el) => el.textContent), ellipsis: document.querySelector('.planning-timeline')?.textContent.includes('…') ?? true };
    });
    expect(problems).toEqual({ cut: [], outside: [], ellipsis: false });
});

test('on a phone the planning page has no horizontal scroll and keeps the restock actions reachable', async ({ page, request }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const event = await createEvent(request, { startDate: inDays(10) });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie'), leadDays: 5 } }), isNamed);
    await planRestock(request, supplier, event, 'stickers holo');

    await page.goto('/planning');
    const row = page.getByRole('region', { name: 'Cette semaine' }).getByRole('listitem').filter({ hasText: supplier.name });
    await expect(row.getByRole('link', { name: 'Passer la commande' })).toBeInViewport();
    await expect(row.getByRole('button', { name: `Actions : ${supplier.name}` })).toBeInViewport();
    await expect(row.getByRole('checkbox', { name: 'Commandé' })).toBeInViewport();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});

test('a step row is one line at 1440', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: inDays(10) });
    const collection = await createCollection(request);
    await planRelease(request, { collectionId: collection.id, eventId: event.id, steps: [{ label: 'Commander les tirages', days: 2 }] });

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/planning');
    const step = page.getByRole('region', { name: 'À faire', exact: true }).getByRole('listitem').filter({ hasText: 'Commander les tirages' });
    await expect(step).toBeVisible();
    expect((await boxOf(step)).height).toBeLessThan(52);
});

test('a restock row at 1024 keeps its title apart from its date and its menu in view', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: inDays(10) });
    const supplier = await readJson(await request.post('/api/suppliers', { data: { name: unique('Imprimerie'), leadDays: 5 } }), isNamed);
    await planRestock(request, supplier, event, 'stickers holo');

    await page.setViewportSize({ width: 1024, height: 800 });
    await page.goto('/planning');
    const restock = page.getByRole('region', { name: 'À faire', exact: true }).getByRole('listitem').filter({ hasText: supplier.name });
    await expect(restock.getByRole('button', { name: `Actions : ${supplier.name}` })).toBeInViewport({ ratio: 1 });
    const overlaps = await restock.evaluate((row) => {
        const [heading, when] = [row.querySelector('.agenda-row__title'), row.querySelector('.agenda-row__when')];
        if (!heading || !when) throw new Error('The row has no title or no date');
        const title = heading.getBoundingClientRect();
        const date = when.getBoundingClientRect();
        return title.width < 1 || (title.right > date.left && title.bottom > date.top && title.top < date.bottom && title.left < date.right);
    });
    expect(overlaps).toBe(false);
});

test('on a phone the overview opens scrolled to today', async ({ page, request }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const event = await createEvent(request, { startDate: inDays(10) });

    await page.goto('/planning');
    const lane = page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('group', { name: event.name });
    await expect(lane.getByRole('img', { name: `Prêt le ${dayIn(7)}` })).toBeInViewport();
});

test('the dashboard to-do card lists the late and this week steps as links, and is absent when there are none', async ({ page, request }) => {
    const design = await createDesign(request);
    await planRelease(request, { designId: design.id, day: inDays(40), steps: [{ label: 'Annonce', days: 1 }] });
    await page.goto('/dashboard');
    await expect(page.getByRole('heading', { level: 2 }).first()).toBeVisible();
    await expect(page.getByRole('region', { name: 'À traiter', exact: true })).toHaveCount(0);

    const { collection } = await arrangeLateNearAndFarSteps(request);
    await page.reload();
    const card = page.getByRole('region', { name: 'À traiter', exact: true });
    const encrage = card.getByRole('listitem').filter({ hasText: 'Encrage' });
    await expect(encrage).toContainText('En retard');
    await expect(encrage).toContainText('il y a 1 j');
    const vernis = card.getByRole('listitem').filter({ hasText: 'Vernis' });
    await expect(vernis).toContainText(collection.name);
    await expect(vernis).toContainText("Aujourd'hui");
    await expect(card.getByRole('listitem').filter({ hasText: 'Annonce' })).toHaveCount(0);
    await expect(card.getByRole('link', { name: 'Voir le planning' }).first()).toHaveAttribute('href', '/planning');

    await expect(card.getByRole('checkbox')).toHaveCount(0);
});

test('a design moved out of its collection stops following its release and plans its own', async ({ page, request }) => {
    await defineTemplate(request, [{ label: 'Croquis', days: 1 }]);
    const collection = await createCollection(request);
    await planRelease(request, { collectionId: collection.id, day: uniqueDay(), steps: [{ label: 'Dessins', days: 3 }] });
    const design = await createDesign(request, collection.id);

    await page.goto(`/designs/${design.id}`);
    await expect(page.getByText(`Sortie de la collection ${collection.name}`)).toBeVisible();
    await page.getByRole('button', { name: 'Modifier', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Modifier le design' });
    await choose(page, dialog.getByRole('combobox', { name: 'Collection' }), 'Sans collection');
    await dialog.getByRole('button', { name: 'Enregistrer le design', exact: true }).click();

    await expect(page.getByText(`Sortie de la collection ${collection.name}`)).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Planning de sortie' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Planifier la sortie' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Planifier ce design à part' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Planifier la sortie' }).click();
    const release = page.getByRole('dialog', { name: 'Planifier la sortie' });
    const day = uniqueDay();
    await fillDate(release.getByRole('group', { name: 'Date de sortie' }), day);
    await release.getByRole('button', { name: 'Planifier la sortie', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Sortie de « ${design.name} » planifiée.`);

    const timeline = page.getByRole('region', { name: 'Planning de sortie' });
    await expect(timeline.getByRole('listitem').filter({ hasText: 'Croquis' })).toContainText(span(day, 1, 1));
});

test('the release form shows a domain error and keeps a past event when editing', async ({ page, request }) => {
    const event = await createEvent(request, { startDate: inDays(-30) });
    const design = await createDesign(request);
    await planRelease(request, { designId: design.id, eventId: event.id, steps: [{ label: 'Croquis', days: 1 }] });

    await page.goto(`/designs/${design.id}`);
    await page.getByRole('region', { name: 'Planning de sortie' }).getByRole('button', { name: 'Modifier la sortie' }).click();
    const dialog = page.getByRole('dialog', { name: 'Modifier la sortie' });
    await expect(dialog.getByRole('radio', { name: new RegExp(`^${event.name} `) })).toBeChecked();

    await dialog.getByRole('button', { name: 'Ajouter une étape' }).click();
    await dialog.getByRole('textbox', { name: "Nom de l'étape 2" }).fill('Croquis');
    await dialog.getByRole('button', { name: 'Enregistrer la sortie', exact: true }).click();
    await expect(dialog).toContainText('L\'étape « Croquis » est en double.');
});

test('the planning page says when there is nothing to do', async ({ page }) => {
    await page.goto('/planning');

    await expect(page.getByRole('group', { name: 'Résumé du planning' })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Cette semaine' })).toContainText('Rien à faire cette semaine.');
    await expect(page.getByRole('region', { name: 'En retard' })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Plus tard' })).toHaveCount(0);
    await expect(page.getByRole('region', { name: "Vue d'ensemble" })).toContainText('Aucun événement ni sortie à venir.');
});

test('when « Tout est fait » fails partway, the steps already ticked leave the late list', async ({ page, request }) => {
    const collection = await createCollection(request);
    const data = { day: inDays(-20), steps: [{ label: 'Encrage', days: 1 }, { label: 'Vernis', days: 1 }] };
    const planned = await request.post(`/api/design-collections/${collection.id}/release`, { data });
    const { id } = await readJson(planned, hasId);

    await page.goto('/planning');
    const item = page.getByRole('region', { name: /Plus de 3 jours de retard/ }).getByRole('listitem').filter({ hasText: collection.name }).first();
    await expect(item).toContainText('Vernis');
    expect((await request.put(`/api/releases/${id}`, { data: { ...data, steps: [data.steps[0], { label: 'Dorure', days: 1 }] } })).ok()).toBe(true);
    await item.getByRole('button', { name: 'Tout est fait' }).click();

    await expect(item).not.toContainText('Encrage');
    await expect(item).toContainText('Dorure');
});
