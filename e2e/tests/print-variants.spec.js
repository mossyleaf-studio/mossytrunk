import { test, expect } from './support/test.js';
import { choose } from './support/select.js';
import { condition, pickTarget } from './support/discount.js';
import { fillDate } from './support/date.js';
import { unique } from './support/unique.js';
import { createEvent, createCategory } from './support/api.js';

test('a design drops A4 from its Print rendition, and a discount on A3 prints only applies to A3 lines', async ({ page, request }) => {
    const printCategory = await createCategory(request, unique('Print'), { variants: ['A5', 'A4', 'A3'] });
    const format = unique('Tirage');
    const design = unique('Clairière');
    const rule = unique('10 % sur les prints A3');
    const event = await createEvent(request);

    await page.goto('/designs');
    await page.getByRole('button', { name: 'Formats' }).click();
    const formats = page.getByRole('dialog', { name: 'Formats' });
    await formats.getByLabel('Nom du format').fill(format);
    await choose(page, formats.getByRole('combobox', { name: 'Catégorie', exact: true }), printCategory.name);
    await formats.getByLabel('Prix de vente').fill('20');
    const offered = formats.getByRole('group', { name: 'Variantes proposées' });
    for (const variant of ['A5', 'A4', 'A3']) {
        await offered.getByRole('button', { name: variant, exact: true }).click();
    }
    await formats.getByRole('button', { name: 'Ajouter le format' }).click();
    await expect(formats.getByRole('listitem').filter({ hasText: format })).toContainText('A5, A4, A3');
    await formats.getByRole('button', { name: 'Fermer' }).click();

    await page.getByRole('button', { name: 'Nouveau design' }).click();
    const designForm = page.getByRole('dialog', { name: 'Nouveau design' }).locator('form');
    await designForm.getByLabel('Nom du design').fill(design);
    await designForm.getByRole('button', { name: format }).click();
    await designForm.getByRole('button', { name: 'Commencer le design' }).click();

    await expect(page.getByRole('heading', { level: 1, name: design })).toBeVisible();
    const card = page.getByRole('article', { name: format });
    await card.getByRole('button', { name: /Modifier le produit/ }).click();
    const a4 = card.getByRole('button', { name: 'A4', exact: true });
    await expect(a4).toHaveAttribute('aria-pressed', 'true');
    await a4.click();
    await expect(a4).toHaveAttribute('aria-pressed', 'false');
    await card.getByRole('button', { name: 'Enregistrer la déclinaison' }).click();
    await expect(page.getByTestId('toast').last()).toContainText(`Déclinaison « ${format} » enregistrée.`);

    await page.getByRole('button', { name: "Sortir de l'atelier" }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Créer 1 produit' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('1 produit créé');
    await expect(card).toContainText('A5 / A3');

    const product = (await (await request.get('/api/products')).json()).find((candidate) => candidate.name === design);
    expect(product.categoryId).toBe(printCategory.id);
    expect(product.variants).toEqual(['A5', 'A3']);

    await page.goto('/discounts');
    await page.getByRole('button', { name: 'Nouvelle remise' }).click();
    const ruleForm = page.getByRole('dialog', { name: 'Nouvelle remise' }).locator('form');
    await ruleForm.getByLabel('Nom').fill(rule);
    await pickTarget(page, condition(ruleForm, 1), printCategory.name);
    await condition(ruleForm, 1).getByRole('button', { name: `Préciser ${printCategory.name}` }).click();
    await page.getByRole('dialog', { name: `Préciser ${printCategory.name}` }).getByRole('button', { name: 'A3', exact: true }).click();
    await page.keyboard.press('Escape');
    await expect(condition(ruleForm, 1)).toContainText(`${printCategory.name} · A3`);
    await ruleForm.getByRole('group', { name: 'Type d\'action' }).getByRole('button', { name: 'Remise en %' }).click();
    await ruleForm.getByRole('spinbutton', { name: 'Pourcentage' }).fill('10');
    await ruleForm.getByRole('spinbutton', { name: 'Pourcentage' }).press('Tab');
    await expect(ruleForm.getByTestId('discount-rule-pricing')).toContainText('20,00');
    await expect(ruleForm.getByTestId('discount-rule-pricing')).toContainText('économie 2,00');
    await ruleForm.getByRole('button', { name: 'Créer la remise' }).click();
    await expect(page.getByTestId(`discount-rule-${rule}`)).toContainText(`1 × ${printCategory.name} · A3`);
    await expect(page.getByTestId(`discount-rule-${rule}`)).toContainText('−10 %');

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    const orderForm = page.getByRole('dialog', { name: 'Nouvelle commande' }).locator('form');
    await fillDate(orderForm.getByRole('group', { name: 'Date', exact: true }), `${event.startDate}T14:30`);
    for (const variant of ['A3', 'A5']) {
        await choose(page, orderForm.getByRole('combobox', { name: 'Produit' }), `${product.displayName} — 20,00 €`);
        await orderForm.getByRole('group', { name: 'Variante' }).getByRole('button', { name: variant, exact: true }).click();
        await orderForm.getByRole('button', { name: 'Ajouter', exact: true }).click();
    }

    await expect(orderForm.getByText(rule)).toBeVisible();
    await expect(orderForm.getByTestId('order-form-total')).toHaveText(/38,00/);
});
