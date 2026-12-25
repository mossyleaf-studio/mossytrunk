import { present, isNumber, listOf, readJson, shaped, hasId } from './support/json.ts';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from './support/test.ts';
import { addService, createCategory, forgetService, restock } from './support/api.ts';
import { serviceAction } from './support/serviceMenu.ts';

async function createShopProducts(request: APIRequestContext) {
    const category = await createCategory(request, 'Papeterie du site', { prefixesNames: false });
    const ids: string[] = [];
    for (const product of [{ name: 'Sticker Mousse du site', reference: 'WEB-STICKER', variants: [] }, { name: 'Print Forêt du site', reference: 'WEB-PRINT', variants: ['A4', 'A3'] }]) {
        const response = await request.post('/api/products', { data: { ...product, sellingPrice: 400, categoryId: category.id } });
        expect(response.status()).toBe(201);
        ids.push((await readJson(response, hasId)).id);
    }
    const [sticker, print] = ids;
    return { sticker: { id: present(sticker, 'the sticker') }, print: { id: present(print, 'the print') } };
}

test('add the website in the connected services and import the orders of its shop', async ({ page, request }) => {
    await createShopProducts(request);

    await forgetService(request, 'website');
    await page.goto('/settings');
    await expect(page.getByText('Aucun service. Ajoutez Etsy, SumUp ou Site web pour importer vos ventes.')).toBeVisible();
    await page.getByRole('button', { name: 'Ajouter un service' }).click();
    await page.getByRole('dialog', { name: 'Ajouter un service' }).getByRole('button', { name: /^Site web/ }).click();
    const form = page.getByRole('dialog', { name: 'Ajouter un service' });
    await expect(form.getByRole('radio', { name: /En ligne/ })).toBeChecked();
    await expect(form.getByRole('radio', { name: /Me demander/ })).toBeChecked();

    await form.getByRole('textbox', { name: 'Adresse du site' }).fill('https://boutique.exemple.fr/admin');
    await form.locator('input[type="password"]').fill('jeton-du-site-0123456789abcdef');
    await form.getByRole('button', { name: 'Ajouter Site web' }).click();
    await expect(form).toContainText("Indiquez seulement l'adresse https du site, comme https://exemple.fr.");

    await form.getByRole('textbox', { name: 'Adresse du site' }).fill('https://boutique.exemple.fr');
    await form.getByRole('button', { name: 'Ajouter Site web' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Site web ajouté.');

    const services = page.getByRole('region', { name: 'Services connectés' });
    await expect(services).toContainText('Prêt');
    await services.getByRole('button', { name: 'Importer les ventes' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('2 commandes importées');
    await services.getByRole('button', { name: 'Importer les ventes' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('0 commande importée, 2 déjà importées');

    await page.goto('/orders');
    await page.getByLabel('Rechercher une commande').fill('ML-3D8H-4TNC');
    await expect(page.getByRole('row').filter({ hasText: 'ML-3D8H-4TNC' })).toContainText('Annulée');
    await page.getByLabel('Rechercher une commande').fill('ML-7K2P-9QXA');
    await page.getByRole('row').filter({ hasText: 'ML-7K2P-9QXA' }).getByRole('link', { name: /^CMD-/ }).click();
    await expect(page.getByText('Boutique Site web · importée depuis Site web')).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'Print Forêt du site — A4' })).toContainText('18,00');
    await expect(page.getByText('Frais de port')).toBeVisible();
    await expect(page.getByTestId('order-total')).toContainText('30,50');
    await expect(page.getByRole('button', { name: 'Rembourser' })).toHaveCount(0);
    await expect(page.getByText('Cette commande se rembourse sur le site')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Commandes du site' })).toHaveAttribute('href', 'https://boutique.exemple.fr/admin/orders');
});

test('publish the catalogue to the website after importing the sales of its shop', async ({ page, request }) => {
    const { sticker } = await createShopProducts(request);
    await restock(request, sticker, { quantity: 10, totalPaid: 1000 });
    await addService(request, 'website', { address: 'https://boutique.exemple.fr', token: 'jeton-du-site-0123456789abcdef' });

    await page.goto('/settings');
    await serviceAction(page, 'Site web', 'Publier le catalogue');
    const confirmation = page.getByRole('alertdialog', { name: 'Publier le catalogue' });
    await expect(confirmation).toContainText('Le catalogue de Site web est remplacé par celui de MossyTrunk');
    await expect(confirmation).toContainText('arrivent masqués');
    await expect(confirmation).toContainText('Les événements à venir sont envoyés aussi.');
    await confirmation.getByRole('button', { name: 'Publier le catalogue' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Catalogue publié sur Site web : 2 nouveaux produits, 0 mis à jour, 0 retiré de la boutique.');
    await expect(page.getByTestId('toast').last()).toContainText('2 commandes du site importées avant l\'envoi');

    await serviceAction(page, 'Site web', 'Publier le catalogue');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Publier le catalogue' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('Catalogue publié sur Site web : 0 nouveau produit, 2 mis à jour, 0 retiré de la boutique.');

    const stock = await readJson(await request.get(`/api/products/${sticker.id}/stock`), listOf(shaped<{ onHand: number }>({ onHand: isNumber })));
    expect(stock.map((item) => item.onHand)).toEqual([8]);
});
