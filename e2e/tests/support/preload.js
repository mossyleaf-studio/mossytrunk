export async function withoutPreload(page) {
    await page.addInitScript(() => {
        new MutationObserver(() => document.getElementById('app-preload')?.remove())
            .observe(document, { childList: true, subtree: true });
    });
}
