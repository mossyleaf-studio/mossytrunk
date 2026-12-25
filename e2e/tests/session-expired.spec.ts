import { test, expect } from './support/test.ts';
import { choose } from './support/select.ts';
import { createEvent } from './support/api.ts';
import { fillDateRange } from './support/date.ts';
import { uniqueDay } from './support/unique.ts';
import { E2E_ACCOUNT, E2E_EMAIL, E2E_WORKSPACE, signInWithAccount } from './support/account.ts';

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

    const signIn = page.getByRole('dialog').getByRole('link', { name: 'Se connecter' });
    await page.setViewportSize({ width: 390, height: 844 });
    expect(await page.getByRole('dialog').evaluate((panel) => [...panel.querySelectorAll('*'), panel].every((node) => node.getBoundingClientRect().right <= 390))).toBe(true);
    for (const height of [844, 667]) {
        await page.setViewportSize({ width: 390, height });
        expect(await signIn.evaluate((link) => {
            const { x, y, width, height: tall } = link.getBoundingClientRect();
            return [0.1, 0.5, 0.9].every((at) => document.elementFromPoint(x + width * at, y + tall / 2) === link);
        })).toBe(true);
    }

    await form.getByRole('button', { name: "Créer l'événement" }).focus();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await expect(signIn).toBeFocused();
    await form.getByLabel('Nom').focus();
    await page.keyboard.press('Shift+Tab');
    await expect(signIn).toBeFocused();
    const opened = page.context().waitForEvent('page');
    await page.keyboard.press('Enter');
    const tab = await opened;
    await signInWithAccount(tab, E2E_ACCOUNT, { email: E2E_EMAIL, mossytrunk_workspace: E2E_WORKSPACE });
    await tab.waitForURL(/\/dashboard$/);
    await tab.close();

    await expect(form.getByLabel('Lieu')).toHaveValue('Villepinte');
    await form.getByRole('button', { name: "Créer l'événement" }).press('Enter');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Salon sans session' }).first()).toBeVisible();
});
