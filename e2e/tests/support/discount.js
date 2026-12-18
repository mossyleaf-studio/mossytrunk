export const condition = (form, number) => form.getByRole('group', { name: `Condition ${number}`, exact: true });

const exactly = (name) => new RegExp(`^\\s*${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`);

export async function pickTarget(page, box, name) {
    await box.getByRole('combobox').fill(name);
    await page.getByRole('option').filter({ has: page.locator('.target-search__option').filter({ hasText: exactly(name) }) }).click();
}
