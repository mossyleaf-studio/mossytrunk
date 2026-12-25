import type { Locator, Page } from '@playwright/test';

export async function rowAction(page: Page, name: string, action: string, scope: Page | Locator = page) {
    await scope.getByRole('button', { name: `Actions : ${name}`, exact: true }).click();
    await page.getByRole('menuitem', { name: action, exact: true }).click();
}
