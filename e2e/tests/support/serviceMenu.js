export async function serviceAction(page, service, action) {
    await page.getByRole('button', { name: `Plus : ${service}`, exact: true }).click();
    await page.getByRole('menuitem', { name: action, exact: true }).click();
}
