export default async ({ page, shot }) => {
    await page.goto('/supplier-orders');
    await shot('to-receive');
    const link = page.getByRole('row').getByRole('link', { name: /^CMF-/ }).first();
    console.log(`unpacking ${await link.textContent()}`);
    await link.click();
    await page.getByRole('button', { name: 'Déballer le colis' }).click();
    for (let line = 0; line < 4; line++) {
        await page.getByRole('button', { name: /^Tout est arrivé/ }).click();
    }
    await shot('review');
    await page.getByRole('button', { name: 'Valider le déballage' }).click();
    const toast = page.getByTestId('toast');
    await toast.waitFor();
    console.log(await toast.textContent());
    await shot('unpacked');
};
