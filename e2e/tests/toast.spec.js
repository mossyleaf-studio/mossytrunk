import { test, expect } from './support/test.js';
import { closeToast } from './support/toast.js';

const URL = 'http://sample.test/page';
const MESSAGE = 'Client « Camille » ajouté.';

const show = (page, message) => page.evaluate((text) => {
    const toast = document.body.appendChild(document.createElement('div'));
    toast.dataset.test = 'toast';
    toast.innerHTML = '<span></span><button type="button" aria-label="Fermer">x</button>';
    toast.querySelector('span').textContent = text;
    toast.querySelector('button').addEventListener('click', () => toast.remove());
}, message);

const expire = (page) => page.getByTestId('toast').evaluateAll((toasts) => toasts.forEach((toast) => toast.remove()));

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
