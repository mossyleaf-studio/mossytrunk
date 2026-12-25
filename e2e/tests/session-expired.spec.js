import { test, expect } from './support/test.js';
import { choose } from './support/select.js';
import { createEvent } from './support/api.js';
import { fillDateRange } from './support/date.js';
import { uniqueDay } from './support/unique.js';

test('a read after the session expired goes to sign-in without showing an error', async ({ page, request }) => {
    const event = await createEvent(request);
    await page.goto('/orders');
    await page.route('**/login', () => {});
    const signIn = page.waitForRequest((sent) => new URL(sent.url()).pathname === '/login');

    await page.context().clearCookies();
    await choose(page, page.getByRole('combobox', { name: 'Événement' }), event.name);
    await signIn;

    await expect(page.getByRole('alert')).toHaveCount(0);
    await expect(page.getByTestId('toast')).toHaveCount(0);
});

test('a write after the session expired keeps the page and the input, with a link to sign in', async ({ page }) => {
    await page.goto('/events');
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    const form = page.getByRole('dialog', { name: 'Nouveau marché ou salon' }).locator('form');
    await form.getByLabel('Nom').fill('Salon sans session');
    await form.getByLabel('Lieu').fill('Villepinte');
    await fillDateRange(form.getByRole('group', { name: 'Dates', exact: true }), uniqueDay(), uniqueDay(2));
    await page.context().clearCookies();

    await form.getByRole('button', { name: "Créer l'événement" }).click();

    await expect(form.getByText('Session expirée, reconnectez-vous.')).toBeVisible();
    await expect(form.getByLabel('Nom')).toHaveValue('Salon sans session');
    await expect(page.getByTestId('toast').locator('a', { hasText: 'Se connecter' })).toHaveAttribute('href', '/login');
    await expect(page).toHaveURL(/\/events$/);
});
