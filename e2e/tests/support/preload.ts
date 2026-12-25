import type { Page } from '@playwright/test';

export async function withoutPreload(page: Page) {
    await page.addInitScript(() => {
        new MutationObserver(() => document.getElementById('app-preload')?.remove())
            .observe(document, { childList: true, subtree: true });
    });
}
