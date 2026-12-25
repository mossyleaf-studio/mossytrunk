import { expect } from '@playwright/test';

const SHOWN = 'e2e:toasts';

export function recordToastsInPage(key) {
    const seen = new WeakSet();
    new MutationObserver(() => {
        for (const toast of document.querySelectorAll('[data-test="toast"]')) {
            const text = toast.textContent.replace(/\s+/g, ' ').trim();
            if (seen.has(toast) || !text) continue;
            seen.add(toast);
            sessionStorage.setItem(key, JSON.stringify([...JSON.parse(sessionStorage.getItem(key) ?? '[]'), text]));
        }
    }).observe(document, { subtree: true, childList: true, characterData: true });
}

export const watchToasts = (context) => context.addInitScript(recordToastsInPage, SHOWN);

export async function closeToast(page, message, { timeout = 0 } = {}) {
    await page.waitForFunction(([key, wanted]) => {
        const matches = (text) => text.replace(/\s+/g, ' ').includes(wanted);
        const shown = JSON.parse(sessionStorage.getItem(key) ?? '[]');
        const index = shown.findIndex(matches);
        if (index === -1) return false;
        shown.splice(index, 1);
        sessionStorage.setItem(key, JSON.stringify(shown));
        for (const toast of document.querySelectorAll('[data-test="toast"]')) {
            if (matches(toast.textContent)) toast.querySelector('button[aria-label="Fermer"]').click();
        }
        return true;
    }, [SHOWN, message.replace(/\s+/g, ' ')], { timeout });
    await expect(page.getByTestId('toast').filter({ hasText: message })).toHaveCount(0);
}
