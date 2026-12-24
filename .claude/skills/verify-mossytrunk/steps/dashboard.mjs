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
        ["Voir les articles sans coût d'achat", 'purchase-price=missing'],
        ["Voir les fournitures sans coût d'achat", 'purchase-price=missing&kind=supply'],
        ['Voir les articles à réapprovisionner', 'stock=low'],
        ['Voir les fournitures à réapprovisionner', 'stock=low&kind=supply'],
    ]) {
        const warning = page.getByRole('region', { name: 'À traiter', exact: true }).getByRole('link', { name: label });
        if (await warning.count()) {
            await warning.click();
            await page.waitForURL(new RegExp(address));
            await page.getByRole('heading', { name: 'Produits', exact: true }).first().waitFor();
            await shot(`warning-${address.replace(/[=&]/g, '-')}`);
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

    const rows = page.getByRole('region', { name: 'Détail par mois' }).getByRole('table').locator('tbody tr');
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

    const todo = page.getByRole('region', { name: 'À traiter', exact: true });
    if (await todo.count()) {
        await shot('todo-card');
        const rows = await todo.getByRole('listitem').allInnerTexts();
        const planningLink = todo.getByRole('link', { name: 'Voir le planning' }).first();
        if (await planningLink.count()) check((await planningLink.getAttribute('href')) === '/planning', 'planning link is off');
        check((await todo.getByRole('checkbox').count()) === 0, 'the to-do card must not hold tick boxes');
        console.log(`proof: to-do card ${rows.length} rows: ${rows.map((row) => row.replace(/\s+/g, ' ')).join(' | ')}`);
    } else {
        console.log('skip: no to-do card, nothing due, no product without cost, no low stock');
    }
};
