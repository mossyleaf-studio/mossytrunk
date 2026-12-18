const trigger = (page, label) => page.locator('button.multi-select__trigger').filter({ hasText: new RegExp(`^${label}`) });

export async function pickOption(page, label, option) {
    await trigger(page, label).click();
    await page.getByRole('option', { name: option }).click();
    await page.keyboard.press('Escape');
}

export async function clearFilter(page, label) {
    await trigger(page, label).click();
    await page.getByRole('button', { name: 'Effacer', exact: true }).click();
    await page.keyboard.press('Escape');
}
