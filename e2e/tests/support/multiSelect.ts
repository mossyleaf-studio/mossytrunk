import type { Page } from '@playwright/test';

const trigger = (page: Page, label: string) => page.locator('button.multi-select__trigger').filter({ hasText: new RegExp(`^${label}`) });

const panel = (page: Page, label: string) => page.getByRole('dialog', { name: new RegExp(`^${label}`) });

export async function pickOption(page: Page, label: string, option: string) {
    await trigger(page, label).click();
    await panel(page, label).getByRole('option', { name: option }).click();
    await page.keyboard.press('Escape');
}

export async function clearFilter(page: Page, label: string) {
    await trigger(page, label).click();
    await panel(page, label).getByRole('button', { name: 'Effacer', exact: true }).click();
    await page.keyboard.press('Escape');
}
