import type { Page, APIRequestContext } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { choose } from './support/select.ts';
import { createProduct, forgetService } from './support/api.ts';
import { serviceAction } from './support/serviceMenu.ts';

async function connectEtsyAndImportItsSales(page: Page, request: APIRequestContext) {
    await forgetService(request, 'etsy');
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Ajouter un service' }).click();
    await page.getByRole('dialog', { name: 'Ajouter un service' }).getByRole('button', { name: /^Etsy/ }).click();
    const form = page.getByRole('dialog', { name: 'Ajouter un service' });
    await expect(form.locator('code')).toContainText('/settings/etsy/callback');
    await form.getByRole('textbox', { name: 'Keystring', exact: true }).fill('keystring123');
    await form.locator('input[type="password"]').fill('shared-secret');
    await form.getByRole('button', { name: 'Ajouter Etsy' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Etsy ajouté.');

    const services = page.getByRole('region', { name: 'Services connectés' });
    await expect(services).toContainText('À connecter');
    await services.getByRole('link', { name: 'Connecter', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Etsy connecté');
    await expect(services).toContainText('Atelier Mousse sur Etsy');

    await serviceAction(page, 'Etsy', 'Importer le catalogue');
    await expect(page.getByTestId('toast').last()).toContainText('Catalogue Etsy importé');
    await serviceAction(page, 'Etsy', 'Écrire les références sur Etsy');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Écrire les références' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Etsy :');

    await services.getByRole('button', { name: 'Importer les ventes' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('1 commande importée');

    return services;
}

test('connect the Etsy shop, import its orders and link an unknown listing to a bundle of products', async ({ page, request }) => {
    await createProduct(request, { name: 'Sticker Mousse', sellingPrice: 400 });
    const print = await createProduct(request, { name: 'Print Forêt Etsy', sellingPrice: 1_800, variants: ['A4', 'A3'] });
    const pin = await createProduct(request, { name: 'Pin Lichen Etsy', sellingPrice: 600, variants: ['Doré'] });

    const services = await connectEtsyAndImportItsSales(page, request);

    const orders = await page.context().newPage();
    await orders.goto('/orders');
    await expect(orders.getByText(/articles? Etsy à associer/)).toBeVisible();
    await expect(orders.getByRole('link', { name: 'Associer les articles' })).toHaveAttribute('href', '/settings');
    await orders.close();

    await services.getByRole('button', { name: /articles? à associer/ }).click();

    const linker = page.getByRole('dialog', { name: 'Articles' });
    const a4 = linker.getByRole('listitem').filter({ hasText: /^Illustration forêt/ }).filter({ has: page.getByText('A4', { exact: true }) });
    await a4.getByRole('button', { name: 'Associer', exact: true }).click();
    await choose(page, a4.getByRole('combobox', { name: 'Produit' }), `${pin.name} — 6,00 €`);
    await expect(a4.getByRole('group', { name: 'Variante' }).getByRole('button', { name: 'Doré' })).toHaveAttribute('data-state', 'on');
    await choose(page, a4.getByRole('combobox', { name: 'Produit' }), `${print.name} — 18,00 €`);
    await expect(a4.getByRole('group', { name: 'Variante' }).getByRole('button', { name: 'A4' })).toHaveAttribute('data-state', 'on');
    await a4.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await choose(page, a4.getByRole('combobox', { name: 'Produit' }), 'Sticker Mousse — 4,00 €');
    await a4.getByLabel('Quantité', { exact: true }).fill('2');
    await a4.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await a4.getByRole('button', { name: "Enregistrer l'association" }).click();
    await expect(page.getByTestId('toast').last()).toContainText('associé');

    await linker.getByRole('button', { name: "Relancer l'import Etsy" }).click();
    await expect(page.getByTestId('toast').last()).toContainText('1 commande importée, 1 déjà importée');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Importer les ventes' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('0 commande importée, 2 déjà importées');

    await page.getByLabel('Rechercher une commande').fill('ETSY-3100000001');
    await page.getByRole('row').filter({ hasText: 'ETSY-3100000001' }).getByRole('link', { name: /^CMD-/ }).click();
    await expect(page.getByText('Boutique Etsy · importée depuis Etsy')).toBeVisible();
    await expect(page.getByText('Frais de port')).toBeVisible();
    await expect(page.getByTestId('order-total')).toContainText('27,50');
});

test('an Etsy listing the seller does not stock is saved outside the catalogue and its order comes in without product', async ({ page, request }) => {
    await createProduct(request, { name: 'Sticker Mousse', sellingPrice: 400 });
    const services = await connectEtsyAndImportItsSales(page, request);

    await services.getByRole('button', { name: /articles? à associer/ }).click();
    const linker = page.getByRole('dialog', { name: 'Articles' });
    const a4 = linker.getByRole('listitem').filter({ hasText: /^Illustration forêt/ }).filter({ has: page.getByText('A4', { exact: true }) });
    await a4.getByRole('button', { name: 'Associer', exact: true }).click();
    await a4.getByRole('checkbox', { name: 'Article hors catalogue' }).click();
    await expect(a4.getByRole('combobox', { name: 'Produit' })).toHaveCount(0);
    await a4.getByRole('button', { name: "Enregistrer l'association" }).click();
    await expect(page.getByTestId('toast').last()).toContainText('marqué hors catalogue');

    await linker.getByText(/Articles déjà associés/).click();
    await expect(linker.getByRole('listitem').filter({ hasText: /^Illustration forêt/ }).filter({ has: page.getByText('A4', { exact: true }) })).toContainText('Article hors catalogue');
    await linker.getByRole('button', { name: "Relancer l'import Etsy" }).click();
    await expect(page.getByTestId('toast').last()).toContainText('1 commande importée, 1 déjà importée');
    await page.keyboard.press('Escape');

    await page.goto('/orders');
    await page.getByLabel('Rechercher une commande').fill('ETSY-3100000001');
    await page.getByRole('row').filter({ hasText: 'ETSY-3100000001' }).getByRole('link', { name: /^CMD-/ }).click();
    const line = page.getByRole('row').filter({ hasText: 'Illustration forêt' });
    await expect(line).toContainText('Hors catalogue');
    await expect(line).toContainText('18,00');
    await expect(page.getByRole('button', { name: /^Marquer .* hors catalogue/ })).toHaveCount(0);
});
