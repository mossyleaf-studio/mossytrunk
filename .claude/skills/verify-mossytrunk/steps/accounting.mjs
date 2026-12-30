import fs from 'node:fs';

export default async ({ page, shot, widths, choose }) => {
    page.setDefaultTimeout(30000);
    const toast = async (text) => {
        const found = page.getByTestId('toast').filter({ hasText: text }).first();
        await found.waitFor();
        console.log(`toast: ${(await found.textContent()).trim()}`);
        await found.waitFor({ state: 'detached' });
    };
    const slip = page.getByRole('region', { name: /^Déclaration (?!artiste)/ });
    const periodOfSlip = async () => (await slip.getByRole('heading').first().textContent()).trim();
    const declareButton = () => slip.getByRole('button', { name: /^Marquer comme déclarée/ });
    const download = async (label) => {
        const pending = page.waitForEvent('download');
        await page.getByRole('link', { name: 'Télécharger le CSV' }).click();
        const file = await pending;
        const lines = fs.readFileSync(await file.path(), 'utf8').split('\n').filter((line) => line.trim() !== '');
        console.log(`proof: csv ${label} ${file.suggestedFilename()} orders=${lines.length - 1}`);
    };
    const iso = (days) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);

    await page.goto('/accounting');
    await page.getByRole('heading', { name: 'Comptabilité', exact: true }).first().waitFor();
    await page.getByText('Déclarations URSSAF', { exact: true }).waitFor();
    await page.getByRole('combobox', { name: 'Année', exact: true }).waitFor();
    await page.getByText('Stock à vendre', { exact: true }).waitFor();
    await shot('accounting-page');

    await page.getByRole('button', { name: 'Chaque trimestre' }).click();
    await toast('Vous déclarez désormais chaque trimestre.');
    await shot('accounting-quarterly');
    await page.reload();
    await page.getByRole('button', { name: 'Chaque trimestre', pressed: true }).waitFor();
    await page.getByRole('button', { name: 'Chaque mois' }).click();
    await toast('Vous déclarez désormais chaque mois.');
    await page.reload();
    await page.getByRole('button', { name: 'Chaque mois', pressed: true }).waitFor();
    await shot('accounting-monthly');

    await slip.waitFor();
    const first = await periodOfSlip();
    console.log(`proof: first pending period ${first}`);
    await shot('accounting-declare-before');
    await declareButton().click();
    await toast('marquée comme déclarée');
    await shot('accounting-declared-first');

    let second = null;
    if (await declareButton().count()) {
        second = await periodOfSlip();
        await declareButton().click();
        await toast('marquée comme déclarée');
        await shot('accounting-declared-second');
    }
    console.log(`proof: declared ${first}${second ? ` and ${second}` : ''}`);

    await choose(page.getByRole('combobox', { name: 'Année', exact: true }), first.match(/\d{4}/)[0]);
    await page.getByRole('button', { name: new RegExp(`^${first} :`) }).click();
    await slip.getByText(/Déclarée le/).waitFor();
    await shot('accounting-withdraw-before');
    await slip.getByRole('button', { name: 'Annuler la déclaration' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler la déclaration' }).click();
    await toast(/^Déclaration .* annulée/);
    await shot('accounting-withdrawn');
    console.log(`proof: withdrawn ${first}, still declared ${second ?? 'none'}`);

    await page.getByText('Toutes les commandes du').waitFor();
    await download('Mois dernier');
    await page.getByRole('button', { name: 'Cette année' }).click();
    await shot('accounting-export-year');
    await download('Cette année');
    await page.getByRole('button', { name: 'Trimestre dernier' }).click();
    await download('Trimestre dernier');
    await page.getByRole('button', { name: 'Période personnalisée' }).click();
    const segments = page.locator('.orders-export__custom').getByRole('spinbutton');
    for (const [offset, day] of [[0, iso(-30)], [3, iso(0)]]) {
        const [year, month, date] = day.split('-');
        for (const [index, value] of [[2, year], [1, month], [0, date]]) {
            await segments.nth(offset + index).click();
            await segments.nth(offset + index).pressSequentially(value);
        }
    }
    await page.getByText(/^Toutes les commandes du/).waitFor();
    await shot('accounting-export-custom');
    await download(`${iso(-30)} to ${iso(0)}`);

    const year = new Date().getFullYear() - 1;
    await page.evaluate(async (paidYear) => {
        const post = async (url, data) => (await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })).json();
        const customer = await post('/api/customers', { kind: 'private', name: 'Camille Roux-Lafontaine de la Clairière' });
        const commission = await post('/api/commissions', { customerId: customer.id, title: 'Fresque de la grande salle, seize panneaux peints à la main', date: `${paidYear}-11-02`, lines: [{ name: 'Fresque', quantity: 1, unitPrice: 45000 }] });
        await post(`/api/commissions/${commission.id}/payment`, { paidOn: `${paidYear}-12-31` });
    }, year);
    await page.reload();

    const artist = page.getByRole('region', { name: `Déclaration artiste-auteur ${year}` });
    const declareYear = artist.getByRole('button', { name: "Marquer l'année comme déclarée" });
    await declareYear.scrollIntoViewIfNeeded();
    await shot('accounting-artist-due');
    await widths('artist');
    await declareYear.click();
    await toast(`Déclaration artiste-auteur ${year} marquée comme déclarée.`);
    await artist.getByRole('button', { name: 'Annuler la déclaration' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Annuler la déclaration' }).click();
    await toast(`Déclaration artiste-auteur ${year} annulée.`);
    await declareYear.click();
    await toast(`Déclaration artiste-auteur ${year} marquée comme déclarée.`);
    await artist.getByText(/Déclarée le/).waitFor();
    await shot('accounting-artist-declared');
    console.log(`proof: artist-author ${year} declared`);
    await choose(page.getByRole('combobox', { name: 'Année artiste-auteur' }), String(year + 1));
    const current = page.getByRole('region', { name: `Déclaration artiste-auteur ${year + 1}` });
    await current.scrollIntoViewIfNeeded();
    await shot('accounting-artist-current');
};
