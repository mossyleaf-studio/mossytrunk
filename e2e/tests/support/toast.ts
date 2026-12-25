import { expect, type BrowserContext, type Page } from '@playwright/test';

const SHOWN = 'e2e:toasts';

export function recordToastsInPage(key: string) {
    const recorded = (): string[] => {
        const value: unknown = JSON.parse(sessionStorage.getItem(key) ?? '[]');
        return Array.isArray(value) ? value.filter((text) => typeof text === 'string') : [];
    };
    const seen = new WeakSet();
    new MutationObserver(() => {
        for (const toast of document.querySelectorAll('[data-test="toast"]')) {
            const text = (toast.textContent ?? '').replace(/\s+/g, ' ').trim();
            if (seen.has(toast) || !text) continue;
            seen.add(toast);
            sessionStorage.setItem(key, JSON.stringify([...recorded(), text]));
        }
    }).observe(document, { subtree: true, childList: true, characterData: true });
}

export const watchToasts = (context: BrowserContext) => context.addInitScript(recordToastsInPage, SHOWN);

export async function closeToast(page: Page, message: string, { timeout = 0 }: { timeout?: number } = {}) {
    const wantedToast: [string, string] = [SHOWN, message.replace(/\s+/g, ' ')];
    await page.waitForFunction(([key, wanted]) => {
        const matches = (text: string) => text.replace(/\s+/g, ' ').includes(wanted);
        const value: unknown = JSON.parse(sessionStorage.getItem(key) ?? '[]');
        const shown = Array.isArray(value) ? value.filter((text) => typeof text === 'string') : [];
        const index = shown.findIndex(matches);
        if (index === -1) return false;
        shown.splice(index, 1);
        sessionStorage.setItem(key, JSON.stringify(shown));
        for (const toast of document.querySelectorAll('[data-test="toast"]')) {
            if (matches(toast.textContent ?? '')) toast.querySelector<HTMLButtonElement>('button[aria-label="Fermer"]')?.click();
        }
        return true;
    }, wantedToast, { timeout });
    await expect(page.getByTestId('toast').filter({ hasText: message })).toHaveCount(0);
}
