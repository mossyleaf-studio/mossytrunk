export default async ({ page, shot }) => {
    await page.goto('/products?search=Brume');
    await page.getByRole('button', { name: 'Réapprovisionner Sticker Brume' }).click();
    const dialog = page.getByRole('dialog', { name: 'Réapprovisionner Sticker Brume' });
    await dialog.getByRole('spinbutton', { name: 'Quantité reçue' }).fill('5');
    await dialog.getByRole('spinbutton', { name: 'Total payé' }).fill('15');
    await shot('restock-filled');
    await dialog.getByRole('button', { name: 'Ajouter au stock' }).click();
    const toast = page.getByTestId('toast');
    await toast.waitFor();
    console.log(await toast.textContent());
    await shot('restocked');
};
