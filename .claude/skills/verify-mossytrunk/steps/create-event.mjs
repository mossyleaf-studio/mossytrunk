export default async ({ page, shot, fillDate }) => {
    await page.goto('/events');
    await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click();
    const dialog = page.getByRole('dialog', { name: 'Nouveau marché ou salon' });
    await dialog.getByLabel('Nom').fill('Verify Market');
    await dialog.getByLabel('Lieu').fill('Lille');
    const spinbuttons = dialog.getByRole('group', { name: 'Dates' }).getByRole('spinbutton');
    for (const [offset, [day, month, year]] of [[0, ['20', '03', '2027']], [3, ['21', '03', '2027']]]) {
        for (const index of [2, 1, 0]) {
            const segment = spinbuttons.nth(offset + index);
            await segment.click();
            await segment.pressSequentially([day, month, year][index]);
        }
    }
    await shot('event-filled');
    await dialog.getByRole('button', { name: "Créer l'événement" }).click();
    const toast = page.getByTestId('toast');
    await toast.waitFor();
    console.log(await toast.textContent());
    await shot('event-created');
};
