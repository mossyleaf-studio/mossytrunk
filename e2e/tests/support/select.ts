import type { Locator, Page } from '@playwright/test';

export async function choose(page: Page, combobox: Locator, option: string | RegExp) {
    await combobox.click();
    await page.getByRole('option', { name: option, exact: true }).click();
}
