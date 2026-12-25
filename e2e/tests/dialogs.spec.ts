import type { Locator } from '@playwright/test';
import { boxOf } from './support/box.ts';
import type { Page, APIRequestContext } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { createCategory, createEvent } from './support/api.ts';

async function openExpense(page: Page, request: APIRequestContext) {
    const event = await createEvent(request);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/events/${event.id}`);
    const trigger = page.getByRole('button', { name: 'Ajouter une dépense' });
    await trigger.click();
    return { event, trigger, dialog: page.getByRole('dialog', { name: 'Nouvelle dépense' }) };
}

test('a form dialog names the event it is about, at the width of its size', async ({ page, request }) => {
    const { event, dialog } = await openExpense(page, request);

    await expect(dialog).toHaveAccessibleDescription(event.name);
    await expect.poll(async () => Math.round((await boxOf(dialog)).width)).toBe(576);
    const close = dialog.getByRole('button', { name: 'Fermer' });
    await expect.poll(async () => Math.round((await boxOf(close)).width)).toBe(40);
    await expect.poll(async () => Math.round((await boxOf(close)).height)).toBe(40);
});

test('a long form scrolls its body while the title bar and the primary stay in view', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 420 });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau produit' });

    await expect(dialog.getByRole('button', { name: 'Ajouter le produit' })).toBeInViewport();
    await expect(dialog.getByRole('button', { name: 'Fermer' })).toBeInViewport();
    const scrolls = await dialog.locator('.modal__body').evaluate((body) => body.scrollHeight > body.clientHeight);
    expect(scrolls).toBe(true);
});

test('focus goes to the first field and returns to the trigger when the dialog closes', async ({ page, request }) => {
    const { trigger, dialog } = await openExpense(page, request);

    await expect(dialog.getByLabel('Libellé')).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(trigger).toBeFocused();
});

test('Esc, the cross and the backdrop close a clean dialog', async ({ page, request }) => {
    const { trigger, dialog } = await openExpense(page, request);

    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);

    await trigger.click();
    await dialog.getByRole('button', { name: 'Fermer' }).click();
    await expect(dialog).toHaveCount(0);

    await trigger.click();
    await expect(dialog).toBeVisible();
    await expect(async () => {
        await page.mouse.click(4, 4);
        await expect(dialog).toHaveCount(0, { timeout: 500 });
    }).toPass({ timeout: 5000 });
});

test('a dirty dialog ignores the backdrop and asks before Esc discards the input', async ({ page, request }) => {
    const { dialog } = await openExpense(page, request);
    await dialog.getByLabel('Libellé').fill('Stand');

    await page.mouse.click(4, 4);
    await expect(dialog).toBeVisible();
    await expect(page.getByRole('alertdialog')).toHaveCount(0);

    await page.keyboard.press('Escape');
    const confirm = page.getByRole('alertdialog', { name: 'Abandonner la saisie ?' });
    const discard = confirm.getByRole('button', { name: 'Abandonner la saisie' });
    await expect(discard).toHaveClass(/button--danger/);
    await discard.click();
    await expect(dialog).toHaveCount(0);
});

test('Esc closes what is open on top of a dialog first, then the dialog, even from a date field', async ({ page }) => {
    await page.goto('/supplier-orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouvelle commande fournisseur' });

    const add = dialog.getByRole('button', { name: 'Nouveau fournisseur' });
    await add.click();
    await expect(dialog.getByRole('textbox', { name: 'Nom du nouveau fournisseur' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(add).toBeFocused();

    const supplier = dialog.getByRole('combobox', { name: 'Fournisseur' });
    await supplier.click();
    await expect(page.getByRole('listbox')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('listbox')).toHaveCount(0);
    await expect(supplier).toBeFocused();

    const calendar = dialog.getByRole('button', { name: 'Ouvrir le calendrier' }).first();
    await calendar.click();
    await expect(page.locator('.date-picker__content')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.locator('.date-picker__content')).toHaveCount(0);
    await expect(calendar).toBeFocused();
    await expect(dialog).toBeVisible();

    await dialog.getByRole('group', { name: 'Commandée le' }).getByRole('spinbutton').first().focus();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
});

test('a refused submission keeps the dialog open with the error under the field', async ({ page, request }) => {
    const { dialog } = await openExpense(page, request);
    await dialog.getByLabel('Montant').fill('10');
    await dialog.getByRole('button', { name: 'Ajouter la dépense' }).click();

    await expect(dialog).toBeVisible();
    await expect(dialog.getByText('Le libellé est obligatoire.')).toBeVisible();
    await expect(dialog.getByText('1 champ à corriger.')).toBeVisible();
});

test('a variant typed in a new product is kept by a click beside the dialog', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/products');
    await page.getByRole('button', { name: 'Nouveau produit' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau produit' });
    const field = dialog.locator('.variants-input__field');
    await field.fill('Holographique');

    await page.mouse.click(4, 4);

    await expect(dialog).toBeVisible();
    await expect(field).toHaveValue('Holographique');
    await field.press('Tab');
    await expect(dialog.locator('.variants-input__chip')).toHaveText('Holographique');
    await expect(field).toHaveValue('');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('alertdialog', { name: 'Abandonner la saisie ?' })).toBeVisible();
});

async function failToArchiveOverCategories(page: Page, request: APIRequestContext) {
    const category = await createCategory(request);
    await page.route('**/api/categories/**', (route) => (route.request().method() === 'GET' ? route.continue() : route.fulfill({ status: 500, json: { detail: 'Archivage refusé' } })));
    await page.goto('/products');
    await page.getByRole('button', { name: 'Catégories' }).click();
    const dialog = page.getByRole('dialog', { name: 'Catégories' });
    await dialog.getByRole('button', { name: `Archiver la catégorie ${category.name}` }).click();
    const toast = page.getByTestId('toast');
    await expect(toast).toContainText('Archivage refusé');
    return { dialog, toast };
}

const DEVICES: [string, { viewport: { width: number; height: number }; hasTouch?: boolean }, (target: Locator) => Promise<void>][] = [
    ['the mouse', { viewport: { width: 1440, height: 900 } }, (target) => target.click()],
    ['a finger on a phone', { viewport: { width: 390, height: 844 }, hasTouch: true }, (target) => target.tap()],
];

for (const [device, use, press] of DEVICES) {
    test.describe(`a message above a dialog, with ${device}`, () => {
        test.use(use);

        test('is read and closed without closing the dialog', async ({ page, request }) => {
            const { dialog, toast } = await failToArchiveOverCategories(page, request);

            await press(toast.getByText('Archivage refusé'));
            await expect(dialog).toBeVisible();

            await press(toast.locator('.toast__close'));
            await expect(toast).toHaveCount(0);
            await expect(dialog).toBeVisible();

            await press(dialog.getByRole('button', { name: 'Fermer' }));
            await expect(dialog).toHaveCount(0);
        });
    });
}
