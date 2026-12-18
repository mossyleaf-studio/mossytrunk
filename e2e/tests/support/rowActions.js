export async function rowAction(page, name, action, scope = page) {
    await scope.getByRole('button', { name: `Actions : ${name}`, exact: true }).click();
    await page.getByRole('menuitem', { name: action, exact: true }).click();
}
