import type { Locator, Page } from '@playwright/test';

export const condition = (form: Locator, number: number) => form.getByRole('group', { name: `Condition ${number}`, exact: true });

const exactly = (name: string) => new RegExp(`^\\s*${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`);

export async function pickTarget(page: Page, box: Locator, name: string) {
    await box.getByRole('combobox').fill(name);
    await page.locator('.target-search__content[data-state="open"]').getByRole('option').filter({ has: page.locator('.target-search__option').filter({ hasText: exactly(name) }) }).click();
}
