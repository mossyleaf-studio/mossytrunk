export default async ({ page, shot, choose }) => {
    page.setDefaultTimeout(30000);
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
    };
    const open = async () => {
        await page.goto('/dashboard');
        await page.getByRole('heading', { name: 'Carnet de bord', exact: true }).first().waitFor();
        await page.getByText(/^Résultat \d{4}$/).first().waitFor();
        await page.waitForLoadState('networkidle');
    };

    await open();
    const receipt = page.getByRole('region', { name: /^Résultat \d{4}$/ });
    console.log(`proof: receipt reads ${(await receipt.innerText()).replace(/\s+/g, ' ')}`);
    console.log(`proof: summary reads ${await page.getByText(/^\d+ commandes? sur \d+ événements?$/).first().innerText()}`);
    await shot('dashboard');

    for (const [label, address] of [
        ["Voir les produits sans coût d'achat", 'purchase-price=missing'],
        ['Voir les produits à réapprovisionner', 'stock=low'],
    ]) {
        const warning = page.getByRole('link', { name: label });
        if (await warning.count()) {
            await warning.click();
            await page.waitForURL(new RegExp(address));
            await page.getByRole('heading', { name: 'Produits', exact: true }).first().waitFor();
            await shot(`warning-${address.split('=')[0]}`);
            console.log(`proof: warning link "${label}" opens /products?${address}`);
            await open();
        } else {
            console.log(`skip: no warning "${label}" on this data`);
        }
    }

    const year = page.getByRole('combobox', { name: 'Année' });
    await year.click();
    const years = await page.getByRole('option').allInnerTexts();
    if (years.length > 1) {
        await page.getByRole('option', { name: years[years.length - 1] }).click();
        await page.getByText(`Résultat ${years[years.length - 1]}`, { exact: true }).waitFor();
        await shot(`year-${years[years.length - 1]}`);
        await choose(year, years[0]);
        await page.getByText(`Résultat ${years[0]}`, { exact: true }).waitFor();
        console.log(`proof: year select switched between ${years.join(', ')} and back`);
    } else {
        await page.keyboard.press('Escape');
        console.log(`skip: the year select offers only ${years.join(', ')}`);
    }

    const slot = page.getByRole('figure', { name: 'Résultat par mois' }).getByRole('listitem').first();
    await slot.hover();
    const tooltip = page.getByRole('tooltip');
    await tooltip.waitFor();
    console.log(`proof: chart tooltip reads ${(await tooltip.innerText()).replace(/\s+/g, ' ')}`);
    await shot('chart-tooltip');

    const rows = page.getByRole('table').first().locator('tbody tr');
    const before = await rows.count();
    const showAll = page.getByRole('button', { name: /^Afficher les \d+ mois$/ });
    if (await showAll.count()) {
        await showAll.click();
        await page.getByRole('button', { name: 'Masquer les mois sans activité' }).waitFor();
        const after = await rows.count();
        check(after > before, `rows did not grow: ${before} then ${after}`);
        await shot('months-all');
        await page.getByRole('button', { name: 'Masquer les mois sans activité' }).click();
        await showAll.waitFor();
        check((await rows.count()) === before, 'rows did not shrink back');
        console.log(`proof: monthly table ${before} rows, ${after} with the empty months`);
    } else {
        console.log('skip: every month has activity, no toggle');
    }

    const planning = page.getByRole('region', { name: 'Planning', exact: true });
    if (await planning.count()) {
        await shot('planning-card');
        check((await planning.getByRole('link', { name: 'Voir le planning' }).getAttribute('href')) === '/planning', 'planning link is off');
        const row = planning.getByRole('listitem').first();
        const text = (await row.innerText()).replace(/\s+/g, ' ');
        const [saved] = await Promise.all([
            page.waitForResponse((response) => response.request().method() === 'PUT' && /\/api\/(releases|restocks)\//.test(response.url())),
            row.getByRole('checkbox').click(),
        ]);
        check(saved.ok(), `tick answered ${saved.status()}`);
        await page.waitForLoadState('networkidle');
        await shot('planning-card-ticked');
        console.log(`proof: ticked "${text}" (${saved.request().method()} ${new URL(saved.url()).pathname}, ${saved.status()})`);
    } else {
        console.log('skip: no planning card, nothing late or due this week');
    }
};
