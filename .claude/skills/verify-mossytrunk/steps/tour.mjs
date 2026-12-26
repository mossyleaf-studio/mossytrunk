export default async ({ page, shot, ports }) => {
    page.setDefaultTimeout(30000);
    const failures = [];
    const step = async (label, fn) => {
        try {
            await fn();
            console.log(`ok   ${label}`);
        } catch (error) {
            failures.push(label);
            console.log(`FAIL ${label}: ${String(error.message).split('\n').slice(0, 3).join(' | ')}`);
            await shot(`fail-${label.replace(/\W+/g, '-')}`).catch(() => {});
            await page.keyboard.press('Escape').catch(() => {});
        }
    };
    const visit = async (label, path, heading) => {
        await page.goto(path);
        await page.getByRole('heading', { name: heading, exact: true }).first().waitFor();
        await page.waitForLoadState('networkidle');
        await shot(label);
    };
    const dialog = async (label, opener, name) => {
        await opener.click();
        const box = page.locator('[role=dialog], [role=alertdialog]').filter({ hasText: name });
        await box.first().waitFor();
        await page.waitForTimeout(500);
        await shot(label);
        const close = box.first().getByRole('button', { name: 'Fermer', exact: true });
        if (await close.count()) await close.click();
        else await page.keyboard.press('Escape');
        await box.first().waitFor({ state: 'hidden' });
    };
    const inline = async (label, opener, text) => {
        await opener.click();
        await page.getByText(text).first().waitFor();
        await shot(label);
        await page.getByRole('button', { name: 'Annuler', exact: true }).first().click();
    };
    const button = (name, exact = true) => page.getByRole('button', { name, exact });
    const menuAction = (name, action) => ({
        click: async () => {
            await button(`Actions : ${name}`).click();
            await page.getByRole('menuitem', { name: action, exact: true }).click();
        },
    });

    await step('menu', async () => {
        await visit('menu-dashboard', '/dashboard', 'Carnet de bord');
        const menu = [
            ['Commandes', 'Commandes'],
            ['Marchés & salons', 'Marchés & salons'],
            ['Remises', 'Remises'],
            ['Canaux de vente', 'Canaux de vente'],
            ['Créations', 'Créations'],
            ['Planning', 'Planning'],
            ['Produits', 'Produits'],
            ['Fournisseurs', 'Commandes fournisseurs'],
            ['Bilan produits', 'Bilan produits'],
            ['Comptabilité', 'Comptabilité'],
            ['Paramètres', 'Paramètres'],
            ['Carnet de bord', 'Carnet de bord'],
        ];
        for (const [entry, heading] of menu) {
            await page.getByRole('link', { name: entry, exact: true }).first().click();
            await page.getByRole('heading', { name: heading, exact: true }).first().waitFor();
        }
    });

    await step('language', async () => {
        await page.getByRole('button', { name: /^Compte / }).click();
        await page.getByRole('menuitemradio', { name: 'English' }).click();
        await page.getByRole('link', { name: 'Orders', exact: true }).first().waitFor();
        await shot('language-english');
        await page.getByRole('button', { name: /^Account / }).click();
        await page.getByRole('menuitemradio', { name: 'Français' }).click();
        await page.getByRole('link', { name: 'Commandes', exact: true }).first().waitFor();
    });

    await step('dashboard', async () => {
        await visit('dashboard', '/dashboard', 'Carnet de bord');
        await page.getByText(/^Résultat \d{4}$/).first().waitFor();
        await page.getByText('Détail par mois').first().waitFor();
        await page.getByText('Meilleures ventes').first().waitFor();
        await page.getByText('Catégories', { exact: true }).first().waitFor();
        await button('Afficher les 12 mois').click();
        await shot('dashboard-all-months');
        await page.getByRole('region', { name: 'À traiter', exact: true }).waitFor();
    });

    await step('orders-list', async () => {
        await visit('orders', '/orders', 'Commandes');
        await page.getByRole('combobox', { name: 'Événement' }).first().waitFor();
        await page.getByRole('searchbox', { name: 'Rechercher une commande' }).or(page.getByLabel('Rechercher une commande')).first().waitFor();
    });
    await step('orders-new', async () => {
        await dialog('orders-new', button('Nouvelle commande'), 'Nouvelle commande');
    });
    await step('orders-detail', async () => {
        await page.goto('/orders');
        await page.getByRole('row').filter({ hasNotText: 'Site web' }).locator('a[href^="/orders/"]').first().click();
        await page.getByRole('heading', { name: /^Commande CMD-/ }).waitFor();
        for (const card of ['Articles', 'Fournitures']) {
            await page.getByRole('heading', { name: card, exact: true }).waitFor();
        }
        await page.getByRole('region', { name: 'Récapitulatif' }).waitFor();
        await shot('order-detail');
        await dialog('order-merge', page.getByRole('button', { name: 'Fusionner avec…' }), /Fusionner/);
        await dialog('order-discount', page.getByRole('button', { name: 'Ajouter une remise' }), /remise/i);
        await dialog('order-postage', page.getByRole('button', { name: /^Modifier l.affranchissement$/ }), 'Affranchissement');
        await dialog('order-note', page.getByRole('button', { name: /^(Ajouter un|Modifier le) commentaire$/ }), 'Commentaire');
        await button('Rembourser').click();
        await page.getByRole('button', { name: /^Rembourser \d/ }).waitFor();
        await shot('order-refund-confirm');
        await page.keyboard.press('Escape');
    });

    let eventPath;
    await step('events', async () => {
        await visit('events', '/events', 'Marchés & salons');
        await dialog('events-new', button('Nouveau marché ou salon'), 'Nouveau marché ou salon');
        await page.getByRole('link', { name: /Salon fantastique/ }).first().click();
        await page.getByRole('heading', { name: /Salon fantastique/ }).first().waitFor();
        eventPath = new URL(page.url()).pathname;
        await page.getByRole('heading', { name: 'Préparation', exact: true }).waitFor();
        await button('Plus').click();
        await page.getByRole('menuitem', { name: 'Vérifier les commandes' }).waitFor();
        await page.keyboard.press('Escape');
        await page.getByRole('link', { name: "Faire l'inventaire" }).waitFor();
        await shot('event-detail');
        await dialog('event-edit', button('Modifier'), "Modifier l'événement");
        await dialog('event-expense', button('Ajouter une dépense'), /dépense/i);
        await button('Plus').click();
        await dialog('event-donation', page.getByRole('menuitem', { name: 'Ajouter un don' }), /don/i);
        await dialog('event-restock', button('Préparer un réassort'), /réassort/i);
        await page.getByRole('button', { name: 'Modifier le réassort' }).first().waitFor();
    });
    await step('event-past', async () => {
        await page.goto('/events');
        await page.getByRole('link', { name: /Marché des créateurs/ }).first().click();
        await page.getByRole('heading', { name: /Marché des créateurs/ }).first().waitFor();
        await page.getByRole('heading', { name: 'Résultat', exact: true }).waitFor();
        await page.getByText(/^Chiffre d.affaires/).first().waitFor();
        await shot('event-past-detail');
        eventPath = new URL(page.url()).pathname;
    });
    await step('event-order-check', async () => {
        await page.goto(`${eventPath}/check`);
        await page.getByRole('heading', { name: 'Vérification des commandes', exact: true }).waitFor();
        await shot('event-order-check');
    });
    await step('event-stock-check', async () => {
        await page.goto(`${eventPath}/stock-check`);
        await page.getByRole('heading', { name: 'Inventaire', exact: true }).waitFor();
        await page.getByRole('button', { name: "Enregistrer l'inventaire" }).waitFor();
        await shot('event-stock-check');
    });

    await step('discounts', async () => {
        await visit('discounts', '/discounts', 'Remises');
        await dialog('discounts-new', button('Nouvelle remise'), 'Nouvelle remise');
        await page.getByRole('button', { name: /^Modifier / }).first().click();
        await page.getByRole('dialog', { name: 'Modifier la remise' }).waitFor();
        await shot('discounts-edit');
        await page.keyboard.press('Escape');
    });

    await step('channels', async () => {
        await visit('channels', '/channels', 'Canaux de vente');
        await dialog('channels-add', button('Ajouter un canal'), /canal/i);
        await page.getByRole('link', { name: /^Ouvrir / }).or(page.locator('main a[href^="/channels/"]')).first().click();
        await page.getByText('Frais par commande', { exact: true }).waitFor();
        await page.getByText('Prix', { exact: true }).first().waitFor();
        await shot('channel-detail');
        await dialog('channel-cost', button('Ajouter un frais'), /frais/i);
        await dialog('channel-batch-price', button('Modifier les prix affichés'), /prix/i);
    });

    await step('commissions', async () => {
        await visit('commissions', '/commissions', 'Commissions');
        await dialog('commissions-new', button('Nouvelle commission'), 'Nouvelle commission');
        await page.getByRole('link', { name: 'Portrait de famille' }).click();
        await page.getByRole('heading', { name: 'Portrait de famille' }).waitFor();
        await shot('commission-detail');
    });

    await step('customers', async () => {
        await visit('customers', '/customers', 'Clients');
        await dialog('customers-add', button('Ajouter un client'), 'Ajouter un client');
    });

    await step('designs', async () => {
        await visit('designs', '/designs', 'Créations');
        await dialog('designs-new-collection', button('Nouvelle collection'), 'Nouvelle collection');
        await dialog('designs-new-design', button('Nouveau design'), 'Nouveau design');
        await page.getByRole('link', { name: /Voir|Ouvrir/ }).first().waitFor({ timeout: 2000 }).catch(() => {});
    });
    await step('design-detail', async () => {
        await page.goto('/designs');
        await page.locator('a[href^="/designs/"]').first().click();
        await page.getByText(/Décliner sur|Décliné dans toutes/).first().waitFor();
        await shot('design-detail');
        await dialog('design-edit', button('Modifier'), 'Modifier le design');
    });

    await step('planning', async () => {
        await visit('planning', '/planning', 'Planning');
        await page.getByText("Vue d'ensemble").or(page.getByText('Vue d’ensemble')).first().waitFor();
        await page.getByText('À faire', { exact: true }).first().waitFor();
        await dialog('planning-restock', button('Préparer un réassort'), /réassort/i);
    });

    await step('products', async () => {
        await visit('products', '/products', 'Produits');
        await page.getByRole('link', { name: 'Sticker Brume' }).first().waitFor();
        await dialog('products-new', button('Nouveau produit'), 'Nouveau produit');
        await button('Fournitures').click();
        await dialog('products-new-supply', button('Nouvelle fourniture'), /fourniture/i);
        await button('Articles').click();
        await dialog('products-restock', menuAction('Sticker Brume', 'Réapprovisionner'), /Réapprovisionner/);
        await dialog('products-stock-history', button(/^Historique de la réserve de Sticker Brume :/), /Réserve/);
        await dialog('products-edit', menuAction('Sticker Brume', 'Modifier'), 'Modifier le produit');
        await dialog('products-move-variant', menuAction('Print Forêt', 'Déplacer une variante'), /variante/i);
        await dialog('products-make-variant', menuAction('Pin\'s Escargot', 'Faire une variante'), /variante/i);
        await page.getByRole('checkbox', { name: 'Sélectionner Sticker Brume' }).check();
        await dialog('products-batch', button('Modifier les produits'), 'Modifier la sélection');
        await page.getByRole('checkbox', { name: 'Sélectionner Sticker Brume' }).uncheck();
        await page.goto('/products?search=Brume');
        await page.getByRole('link', { name: 'Sticker Brume' }).first().waitFor();
    });
    await step('products-categories', async () => {
        await page.goto('/products');
        await dialog('products-categories', button('Catégories'), /Catégories/);
    });
    await step('product-detail', async () => {
        await page.goto('/products?search=Brume');
        await page.getByRole('link', { name: 'Sticker Brume' }).first().click();
        await page.getByRole('heading', { name: 'Sticker Brume' }).first().waitFor();
        for (const card of ['Ce qui est vendu', 'Ventes et mouvements']) {
            await page.getByText(card, { exact: true }).first().waitFor();
        }
        await shot('product-detail');
        await dialog('product-restock', button('Réapprovisionner', true), /Réapprovisionner/);
    });

    await step('supplier-orders', async () => {
        await visit('supplier-orders', '/supplier-orders', 'Commandes fournisseurs');
        await dialog('supplier-orders-new', button('Nouvelle commande'), 'Nouvelle commande fournisseur');
        await dialog('suppliers', button('Fournisseurs'), /Fournisseurs/);
        await button('Reçues').click();
        await button('Toutes').click();
    });
    await step('supplier-order-detail', async () => {
        await page.goto('/supplier-orders');
        await page.getByRole('link', { name: /^CMF-/ }).first().click();
        await page.getByRole('heading', { name: /^CMF-/ }).waitFor();
        await shot('supplier-order-detail');
        await dialog('supplier-order-edit', button('Modifier'), 'Modifier la commande fournisseur');
        await button('Déballer le colis').click();
        await page.getByText(/Ligne 1 sur/).waitFor();
        await shot('supplier-order-unpack');
        await page.goto('/supplier-orders');
    });

    await step('product-report', async () => {
        await visit('report-palmares', '/reports/products', 'Bilan produits');
        for (const view of ['Décisions', 'Concentration', 'Matrice', 'Stock', 'Événements', 'Palmarès']) {
            await page.getByRole('tab', { name: view }).or(page.getByRole('radio', { name: view })).or(page.getByRole('button', { name: view, exact: true })).first().click();
            await page.waitForLoadState('networkidle');
            await shot(`report-${view.toLowerCase()}`);
        }
        await page.getByRole('button', { name: /^Voir le détail de / }).first().click();
        await page.getByText('Pourquoi ce verdict').or(page.getByText("D'où vient la marge")).first().waitFor();
        await shot('report-sheet');
    });

    await step('accounting', async () => {
        await visit('accounting', '/accounting', 'Comptabilité');
        await page.getByText('Déclarations URSSAF', { exact: true }).waitFor();
        await page.getByText('Exporter les commandes', { exact: true }).waitFor();
        const download = page.waitForEvent('download');
        await page.getByRole('link', { name: 'Télécharger le CSV' }).click();
        const file = await download;
        console.log(`csv ${file.suggestedFilename()}`);
    });

    await step('settings', async () => {
        await visit('settings', '/settings', 'Paramètres');
        await page.getByRole('heading', { name: 'Services connectés' }).waitFor();
        await page.getByText('Références', { exact: true }).first().waitFor();
        await page.getByText('Apparence', { exact: true }).first().waitFor();
        await dialog('settings-add-service', button('Ajouter un service'), 'Ajouter un service');
        await page.getByRole('button', { name: /^Modifier le format des / }).first().click();
        await shot('settings-reference-format');
        await page.keyboard.press('Escape');
    });

    await step('orders-selection', async () => {
        await page.goto('/orders');
        await page.getByRole('checkbox', { name: /^Sélectionner la commande / }).first().check();
        await page.getByText(/1 commande sélectionnée/).waitFor();
        await button('Recalculer les frais du canal').waitFor();
        await button('Ajouter une fourniture').waitFor();
        await button('Supprimer les commandes').waitFor();
        await shot('orders-selection');
        await page.getByRole('checkbox', { name: /^Sélectionner la commande / }).first().uncheck();
        await page.getByRole('combobox', { name: 'Événement' }).first().click();
        await page.getByRole('option').nth(1).waitFor();
        await shot('orders-event-filter');
        await page.keyboard.press('Escape');
    });
    await step('event-discrepancy', async () => {
        await page.goto('/events');
        await page.getByRole('link', { name: /Marché des créateurs/ }).first().click();
        await dialog('event-discrepancy', button('Classer l’écart').or(button("Classer l'écart")), /écart|Classer/i);
        await dialog('event-expense-edit', page.getByRole('button', { name: /^Modifier Emplacement/ }), /dépense/i);
    });
    await step('design-plan', async () => {
        await page.goto('/designs');
        await page.locator('a[href^="/designs/"]').first().click();
        await dialog('design-plan', page.getByRole('button', { name: 'Planifier ce design à part' }), /sortie/i);
    });
    await step('product-dialogs', async () => {
        await page.goto('/products?search=Brume');
        await page.getByRole('link', { name: 'Sticker Brume' }).first().click();
        await button('Historique des prix').click();
        const history = page.getByRole('dialog', { name: /Historique des prix/ });
        await history.waitFor();
        await inline('product-price-edit', history.getByRole('button', { name: /^Modifier le prix du / }), /Corriger le prix actuel/);
        await inline('product-price-past', history.getByRole('button', { name: 'Ajouter un prix passé' }), /Depuis le/);
        await history.getByRole('button', { name: 'Fermer' }).click();
        await history.waitFor({ state: 'hidden' });
        await dialog('product-channel-price', page.getByRole('button', { name: 'Modifier le prix Boutique Etsy' }), /prix/i);
        await button('Créer son design').click();
        await page.getByRole('button', { name: 'Créer le design' }).waitFor();
        await shot('product-design-create');
    });
    await step('channel-dialogs', async () => {
        await page.goto('/channels');
        await page.locator('main a[href^="/channels/"]').first().click();
        await dialog('channel-edit', button('Modifier'), /canal|Modifier/i);
        await dialog('channel-price-edit', page.getByRole('button', { name: /^Modifier le prix de / }).first(), /prix/i);
    });
    await step('settings-dialogs', async () => {
        await page.goto('/settings');
        const fromMenu = async (service, item) => {
            await page.getByRole('button', { name: `Plus : ${service}`, exact: true }).click();
            return page.getByRole('menuitem', { name: item, exact: true });
        };
        await dialog('settings-edit-etsy', await fromMenu('Etsy', 'Modifier'), /Etsy/);
        await dialog('settings-edit-website', await fromMenu('Site web', 'Modifier'), /Site web/);
        await dialog('settings-items-linker', await fromMenu('Etsy', 'Articles'), /Articles/);
        await dialog('settings-reference-orders', page.getByRole('button', { name: 'Modifier le format des commandes', exact: true }), /format|Commandes/i);
        await page.getByText('Jour de repos', { exact: true }).waitFor();
        await shot('settings-planning');
        await page.getByRole('radio', { name: 'Fjord' }).click();
        await page.getByTestId('toast').getByText('Apparence enregistrée.').waitFor();
        await shot('settings-theme-fjord');
        await page.getByRole('radio', { name: 'Mousse' }).click();
        await page.getByTestId('toast').getByText('Apparence enregistrée.').waitFor();
    });
    await step('accounting-periods', async () => {
        await page.goto('/accounting');
        await button('Chaque trimestre').click();
        await page.getByTestId('toast').getByText('Vous déclarez désormais chaque trimestre.').waitFor();
        await page.getByTestId('toast').waitFor({ state: 'detached' });
        await shot('accounting-quarterly');
        await button('Chaque mois').click();
        await page.getByTestId('toast').getByText('Vous déclarez désormais chaque mois.').waitFor();
        await page.getByRole('button', { name: /^Octobre 2026 :/ }).click();
        await shot('accounting-october');
    });
    await step('unknown-page', async () => {
        const response = await page.goto('/no-such-page');
        if (response.status() !== 404) throw new Error(`status ${response.status()}`);
        await shot('not-found');
    });
    await step('sign-out', async () => {
        await page.goto('/dashboard');
        await Promise.all([
            page.waitForURL(new RegExp(`localhost:${ports[2]}|/login`), { waitUntil: 'commit' }),
            page.getByRole('button', { name: /^Compte / }).click().then(() => page.getByRole('menuitem', { name: 'Se déconnecter' }).click({ noWaitAfter: true })),
        ]);
        await page.locator('input[name="username"]').waitFor();
        await shot('signed-out');
    });

    if (failures.length) {
        throw new Error(`tour failures: ${failures.join(', ')}`);
    }
};
