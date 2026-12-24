export default async ({ page, shot, widths, choose }) => {
    page.setDefaultTimeout(30000);
    const oneLine = async (locator) => (await locator.first().innerText()).replace(/\s+/g, ' ').trim();
    const summary = async () => oneLine(page.locator('.sales-overview__figures, .product-reports__empty'));
    const categoryTotal = async () => oneLine(page.locator('.sales-by-category__total'));
    const settled = async () => {
        await page.waitForLoadState('networkidle');
        await page.locator('.product-reports:not(.product-reports--busy)').waitFor();
    };
    const view = async (name) => {
        await page.locator('.product-reports__view').filter({ hasText: new RegExp(`^${name}$`) }).click();
        await settled();
    };
    const seen = async (text) => page.getByText(text).first().waitFor();
    const period = page.getByRole('combobox', { name: 'Période' });
    const sheetOf = (name) => page.getByRole('button', { name: `Voir le détail de ${name}` });

    await page.goto('/reports/products');
    await page.getByRole('heading', { name: 'Bilan produits', exact: true }).first().waitFor();
    await settled();
    await shot('report-default-period');
    console.log(`proof: 12 derniers mois: ${await summary()}`);
    console.log(`proof: total des catégories: ${await categoryTotal()}`);
    await page.getByRole('region', { name: "Vue d'ensemble" }).getByRole('button', { name: /Comment c.est calculé/ }).click();
    await seen(/Panier moyen : /);
    await widths('report-overview');

    await choose(period, /^Année \d{4}$/);
    await settled();
    await shot('report-period-year');
    console.log(`proof: année: ${await summary()}`);
    await choose(period, 'Depuis le début');
    await settled();
    await shot('report-period-all');
    console.log(`proof: depuis le début: ${await summary()}`);
    console.log(`proof: depuis le début, total des catégories: ${await categoryTotal()}`);

    await view('Palmarès');
    await page.getByRole('radio', { name: 'Articles vendus' }).or(page.getByRole('button', { name: 'Articles vendus' })).first().click();
    await page.getByRole('radio', { name: 'Marge', exact: true }).or(page.getByRole('button', { name: 'Marge', exact: true })).first().click();
    await page.getByRole('searchbox', { name: 'Rechercher un produit' }).fill('Brume');
    await sheetOf('Sticker Brume').waitFor();
    await shot('report-palmares-search');
    await page.getByRole('searchbox', { name: 'Rechercher un produit' }).fill('');
    const first = page.getByRole('button', { name: /^Voir le détail de / }).first();
    const firstName = (await first.getAttribute('aria-label')).replace('Voir le détail de ', '');
    await first.click();
    await page.getByRole('heading', { name: firstName, exact: true }).waitFor();
    await seen("D'où vient la marge");
    await seen("Où il s'est vendu");
    console.log(`proof: sheet ${firstName} -> ${await page.getByRole('link', { name: 'Page du produit' }).getAttribute('href')}`);
    await shot('report-sheet-from-palmares');
    await page.getByRole('button', { name: 'Fermer le détail' }).click();

    await view('Décisions');
    await seen('Tous');
    await seen(/Comment c.est calculé/);
    await page.getByRole('searchbox', { name: 'Rechercher un produit' }).fill('Brume');
    await sheetOf('Sticker Brume').click();
    await seen('Pourquoi ce verdict');
    await seen('Temps en vente');
    await shot('report-decisions-sheet');
    await page.getByRole('button', { name: 'Fermer le détail' }).click();
    await page.getByRole('searchbox', { name: 'Rechercher un produit' }).fill('');

    await view('Concentration');
    await seen('Marge cumulée');
    await seen(/produits? sur \d+ apporte/);
    await shot('report-concentration');

    await view('Matrice');
    await seen(/Vedette|Cheval de trait|Énigme|Poids mort/);
    await shot('report-matrix');

    await view('Stock');
    await seen('Vendus sur la période');
    await seen('Encore en stock');
    await page.getByRole('radio', { name: 'Stock le plus long' }).or(page.getByRole('button', { name: 'Stock le plus long' })).first().click();
    await shot('report-stock');

    await view('Événements');
    await seen(/Teinte : unités vendues pour 100 commandes/);
    await shot('report-events');

    await page.reload();
    await settled();
    await page.locator('.product-reports__view[data-state="on"]').filter({ hasText: 'Événements' }).waitFor();
    await choose(period, '12 derniers mois');
    await settled();
    await shot('report-back-to-default');
    console.log('proof: view Événements kept after a reload');
};
