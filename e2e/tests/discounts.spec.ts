import { isNumber, listOf, readJson, shaped, isRecord } from './support/json.ts';
import { test, expect } from './support/test.ts';
import { condition, pickTarget } from './support/discount.ts';
import { fillDate } from './support/date.ts';
import { unique } from './support/unique.ts';
import { createEvent, createProduct, createCategory } from './support/api.ts';

const isPreview = shaped({ discounts: listOf(isRecord), total: isNumber });

test('create "2 prints and 1 sticker for 15 €", start it today and delete it', async ({ page, request }) => {
    const printCategory = await createCategory(request, unique('Print'));
    const stickerCategory = await createCategory(request, unique('Sticker'));
    const foret = await createProduct(request, { name: 'Forêt', sellingPrice: 1_500, category: printCategory });
    const riviere = await createProduct(request, { name: 'Rivière', sellingPrice: 1_500, category: printCategory });
    const mousse = await createProduct(request, { name: 'Mousse', sellingPrice: 400, category: stickerCategory });
    const event = await createEvent(request);
    const name = unique('2 prints et 1 sticker pour 15 €');

    await page.goto('/discounts');
    await page.getByRole('button', { name: 'Nouvelle remise' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle remise' }).locator('form');
    await form.getByLabel('Nom').fill(name);
    await form.getByLabel('Quantité de la condition 1').fill('2');
    await pickTarget(page, condition(form, 1), printCategory.name);
    await form.getByRole('button', { name: 'Ajouter une condition' }).click();
    await expect(condition(form, 2).getByRole('combobox')).toBeFocused();
    await pickTarget(page, condition(form, 2), stickerCategory.name);
    await expect(form.getByTestId('discount-rule-summary')).toHaveCount(0);
    await form.getByRole('spinbutton', { name: 'Prix', exact: true }).fill('15');
    await form.getByRole('button', { name: /^Période/ }).click();
    await fillDate(form.getByRole('group', { name: /^Début/ }), event.startDate);
    await fillDate(form.getByRole('group', { name: /^Fin/ }), event.startDate);
    await expect(form.getByTestId('discount-rule-pricing')).toContainText('Prix normal 34,00');
    await expect(form.getByTestId('discount-rule-pricing')).toContainText('économie 19,00');
    await expect(form.getByTestId('discount-rule-summary')).toHaveText(`2 ${printCategory.name} et 1 ${stickerCategory.name} → pour 15,00 €`);
    await form.getByRole('button', { name: 'Créer la remise' }).click();

    await expect(page.getByTestId('toast')).toContainText(`Remise « ${name} » créée.`);
    const item = page.getByTestId(`discount-rule-${name}`);
    await expect(item).toContainText(`2 × ${printCategory.name}`);
    await expect(item).toContainText(`1 × ${stickerCategory.name}`);
    await expect(item).toContainText('pour 15,00');
    await expect(item).toContainText('19,00');

    const preview = async (placedAt: string) => readJson(await request.post('/api/orders/preview', {
        data: { placedAt, lines: [foret, riviere, mousse].map((p) => ({ productId: p.id, variant: null, quantity: 1 })) },
    }), isPreview);
    const during = await preview(`${event.startDate}T12:00`);
    expect(during.discounts).toContainEqual({ label: name, amount: 1_900, ruleId: expect.any(String) });
    expect(during.total).toBe(1_500);

    await expect(item).toContainText('À venir');
    await item.getByRole('switch').click();
    await expect(item.getByRole('switch')).toBeChecked();
    expect((await preview(`${event.startDate}T12:00`)).total).toBe(1_500);

    await item.getByRole('switch').click();
    await expect(page.getByTestId('toast').last()).toContainText('commence aujourd\'hui');
    await expect(item.getByRole('switch')).toBeChecked();

    await item.getByRole('button', { name: 'Supprimer' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer la remise' }).click();
    await expect(item).toHaveCount(0);
});

test('a product variant condition and an amount off, edited afterwards', async ({ page, request }) => {
    const tshirt = await createProduct(request, { name: unique('T-shirt'), sellingPrice: 2_500, variants: ['S', 'M'] });
    const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400 });
    const name = unique('T-shirt −5 €');

    await page.goto('/discounts');
    await page.getByRole('button', { name: 'Nouvelle remise' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle remise' }).locator('form');
    await form.getByLabel('Nom').fill(name);
    const first = condition(form, 1);
    await pickTarget(page, first, sticker.displayName);
    await expect(first.getByRole('button', { name: /^Préciser/ })).toHaveCount(0);
    await pickTarget(page, first, tshirt.displayName);
    await page.keyboard.press('Escape');
    await first.getByRole('button', { name: `Retirer ${sticker.displayName}` }).click();
    await expect(first.getByRole('button', { name: `Retirer ${tshirt.displayName}` })).toBeFocused();
    await first.getByRole('button', { name: `Préciser ${tshirt.displayName}` }).click();
    const variants = page.getByRole('dialog', { name: `Préciser ${tshirt.displayName}` }).getByRole('group', { name: 'Variante' });
    await expect(variants.getByRole('button', { name: 'Toutes les variantes' })).toHaveAttribute('data-state', 'on');
    await variants.getByRole('button', { name: 'M', exact: true }).click();
    await page.keyboard.press('Escape');
    await expect(first.getByRole('button', { name: `Préciser ${tshirt.displayName} · M` })).toBeFocused();
    await form.getByRole('group', { name: 'Type d\'action' }).getByRole('button', { name: 'Remise en €' }).click();
    await form.getByRole('spinbutton', { name: 'Montant', exact: true }).fill('5');
    await form.getByRole('button', { name: 'Créer la remise' }).click();

    const item = page.getByTestId(`discount-rule-${name}`);
    await expect(item).toContainText(`1 × ${tshirt.displayName} · M`);
    await expect(item).toContainText('−5,00');

    await item.getByRole('button', { name: `Modifier ${name}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la remise' }).locator('form');
    await condition(edit, 1).getByRole('button', { name: `Préciser ${tshirt.displayName} · M` }).click();
    await expect(page.getByRole('dialog', { name: /^Préciser/ }).getByRole('button', { name: 'M', exact: true })).toHaveAttribute('data-state', 'on');
    await page.keyboard.press('Escape');
    await edit.getByRole('group', { name: 'Type d\'action' }).getByRole('button', { name: 'Remise en %' }).click();
    await edit.getByRole('spinbutton', { name: 'Pourcentage' }).fill('20');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(item).toContainText(`1 × ${tshirt.displayName} · M`);
    await expect(item).toContainText('−20 %');
    await expect(item).toContainText('5,00');
});

test('stopping a running discount ends it yesterday; an expired discount has no switch', async ({ page, request }) => {
    const sticker = await createProduct(request, { name: unique('Sticker'), sellingPrice: 400 });
    const name = unique('Sticker −1 €');
    const response = await request.post('/api/discount-rules', {
        data: { name, conditions: [{ quantity: 1, targets: [{ kind: 'product', id: sticker.id }] }], action: { kind: 'amountOff', value: 100 }, startsOn: '2026-01-01', endsOn: null },
    });
    expect(response.status()).toBe(201);

    await page.goto('/discounts');
    const item = page.getByTestId(`discount-rule-${name}`);
    await expect(item.getByRole('switch')).toBeChecked();
    await item.getByRole('switch').click();

    const trigger = page.getByRole('button', { name: /^Passées/ });
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await trigger.click();
    const past = page.getByTestId(`discount-rule-${name}`);
    await expect(past).toContainText('Expirée');
    await expect(past.getByRole('switch')).toHaveCount(0);
});

test('three items picked among several products are reduced by 2 €', async ({ page, request }) => {
    const mossy = await createProduct(request, { name: unique('Mossy'), sellingPrice: 600 });
    const eevee = await createProduct(request, { name: unique('Évoli'), sellingPrice: 400 });
    const event = await createEvent(request);
    const name = unique('3 prints Mossy ou Évoli');

    await page.goto('/discounts');
    await page.getByRole('button', { name: 'Nouvelle remise' }).click();
    const form = page.getByRole('dialog', { name: 'Nouvelle remise' }).locator('form');
    await form.getByLabel('Nom').fill(name);
    await form.getByLabel('Quantité de la condition 1').fill('3');
    const first = condition(form, 1);
    await pickTarget(page, first, mossy.displayName);
    await pickTarget(page, first, eevee.displayName);
    await expect(page.getByRole('listbox')).toBeVisible();
    await expect(first.getByRole('button', { name: /^Retirer (?!la condition)/ })).toHaveCount(2);
    await pickTarget(page, first, eevee.displayName);
    await expect(first.getByRole('button', { name: /^Retirer (?!la condition)/ })).toHaveCount(1);
    await pickTarget(page, first, eevee.displayName);
    await expect(first.getByRole('button', { name: /^Retirer (?!la condition)/ })).toHaveCount(2);
    await form.getByRole('button', { name: 'Remise en €' }).click();
    await form.getByLabel('Montant').fill('2');
    await form.getByLabel('Montant').press('Tab');
    await expect(form.getByTestId('discount-rule-pricing')).toContainText('12,00');
    await form.getByRole('button', { name: 'Créer la remise' }).click();

    const item = page.getByTestId(`discount-rule-${name}`);
    await expect(item).toContainText(`3 × ${mossy.displayName} ou ${eevee.displayName}`);

    const preview = await readJson(await request.post('/api/orders/preview', {
        data: { placedAt: `${event.startDate}T12:00`, lines: [{ productId: mossy.id, variant: null, quantity: 2 }, { productId: eevee.id, variant: null, quantity: 1 }] },
    }), isPreview);
    expect(preview.discounts).toContainEqual({ label: name, amount: 200, ruleId: expect.any(String) });

    await item.getByRole('button', { name: `Modifier ${name}` }).click();
    const edit = page.getByRole('dialog', { name: 'Modifier la remise' });
    await edit.getByRole('button', { name: `Retirer ${eevee.displayName}` }).click();
    await edit.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(item).not.toContainText(eevee.displayName);
});

test('an expired discount shows the regular price and saving of its own days', async ({ page, request }) => {
    const print = await createProduct(request, { name: unique('Tirage'), sellingPrice: 500 });
    expect((await request.post(`/api/products/${print.id}/prices`, { data: { price: 400, since: '2026-07-01' } })).status()).toBe(204);
    const name = unique('Ancien lot');
    const response = await request.post('/api/discount-rules', {
        data: { name, conditions: [{ quantity: 3, targets: [{ kind: 'product', id: print.id }] }], action: { kind: 'fixedPrice', value: 1_000 }, startsOn: '2026-07-08', endsOn: '2026-07-14' },
    });
    expect(response.status()).toBe(201);

    await page.goto('/discounts');
    await page.getByRole('button', { name: /^Passées/ }).click();
    const rule = page.getByTestId(`discount-rule-${name}`);
    await expect(rule).toContainText('12,00');
    await expect(rule).toContainText('2,00');
    await expect(rule).toContainText('prix du 14 juil. 2026');
});
