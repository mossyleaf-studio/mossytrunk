import type { Page } from '@playwright/test';

export async function serviceAction(page: Page, service: string, action: string) {
    await page.getByRole('button', { name: `Plus : ${service}`, exact: true }).click();
    await page.getByRole('menuitem', { name: action, exact: true }).click();
}
