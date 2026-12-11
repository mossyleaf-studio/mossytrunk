export default async ({ page, shot, fillDate, choose }) => {
    const day = new Date(Date.now() - 12 * 86_400_000).toISOString().slice(0, 10);
    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle commande' }).locator('form');
    await fillDate(form.getByRole('group', { name: 'Date', exact: true }), `${day}T19:30`);
    await choose(form.getByRole('combobox', { name: 'Produit' }), /^Sticker Brume/);
    await form.getByLabel('Quantité', { exact: true }).fill('2');
    await form.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await form.getByTestId('order-total').filter({ hasText: '24,00' }).waitFor();
    await shot('order-filled');
    await form.getByRole('button', { name: 'Enregistrer la commande' }).click();
    const toast = page.getByTestId('toast');
    await toast.waitFor();
    console.log(await toast.textContent());
    await shot('order-saved');
};
