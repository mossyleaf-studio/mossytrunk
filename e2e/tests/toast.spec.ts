import type { Page } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { closeToast } from './support/toast.ts';

const URL = 'http://sample.test/page';
const MESSAGE = 'Client « Camille » ajouté.';

const show = (page: Page, message: string) => page.evaluate((text) => {
    const toast = document.body.appendChild(document.createElement('div'));
    toast.dataset['test'] = 'toast';
    toast.innerHTML = '<span></span><button type="button" aria-label="Fermer">x</button>';
    const [label, close] = [toast.querySelector('span'), toast.querySelector('button')];
    if (!label || !close) throw new Error('The toast has no text or no button');
    label.textContent = text;
    close.addEventListener('click', () => toast.remove());
}, message);

const expire = (page: Page) => page.getByTestId('toast').evaluateAll((toasts) => toasts.forEach((toast) => toast.remove()));

test.beforeEach(async ({ context, page }) => {
    await context.route('http://sample.test/**', (route) => route.fulfill({ contentType: 'text/html', body: '<!doctype html><meta charset="utf-8"><body></body>' }));
    await page.goto(URL);
});

test('a message still on screen is closed', async ({ page }) => {
    await show(page, MESSAGE);
    await closeToast(page, MESSAGE);
    await expect(page.getByTestId('toast')).toHaveCount(0);
});

test('a message that went away by itself passes, even after a navigation', async ({ page }) => {
    await show(page, MESSAGE);
    await expire(page);
    await page.goto(`${URL}?next`);
    await closeToast(page, MESSAGE);
});

test('a message never shown again fails', async ({ page }) => {
    await show(page, MESSAGE);
    await closeToast(page, MESSAGE);
    await expect(closeToast(page, MESSAGE, { timeout: 500 })).rejects.toThrow('Timeout');
});
