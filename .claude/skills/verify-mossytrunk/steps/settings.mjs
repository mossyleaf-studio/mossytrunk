export default async ({ page, shot }) => {
    page.setDefaultTimeout(30000);
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
    };
    const toast = (text) => page.getByTestId('toast').filter({ hasText: text }).first().waitFor();
    const open = async () => {
        await page.goto('/settings');
        await page.getByRole('heading', { name: 'Paramètres', exact: true }).first().waitFor();
        await page.getByRole('heading', { name: 'Services connectés' }).waitFor();
        await page.waitForLoadState('networkidle');
    };

    await open();
    await page.getByText('Atelier Mousse', { exact: true }).first().waitFor();
    const account = page.getByRole('link', { name: 'Gérer mon compte mossyleaf' });
    console.log(`proof: account link goes to ${await account.getAttribute('href')}`);
    await shot('settings');

    await page.getByRole('button', { name: 'Ajouter un service' }).click();
    const picker = page.getByRole('dialog', { name: 'Ajouter un service' });
    await picker.getByRole('button', { name: /^SumUp/ }).click();
    const sumup = page.getByRole('dialog', { name: 'Ajouter un service' });
    await sumup.getByLabel('Clé API').fill('sup_verify_typed_never_saved');
    await page.keyboard.press('Escape');
    const guard = page.getByRole('alertdialog', { name: 'Abandonner la saisie ?' });
    await guard.waitFor();
    await shot('service-discard-guard');
    await guard.getByRole('button', { name: 'Continuer la saisie' }).click();
    check((await sumup.getByLabel('Clé API').inputValue()) === 'sup_verify_typed_never_saved', 'typed key lost after "Continuer la saisie"');
    await sumup.getByRole('button', { name: 'Annuler', exact: true }).click();
    await sumup.waitFor({ state: 'hidden' });
    console.log('proof: "Ajouter SumUp" typed, guarded with Esc, left with "Annuler"');

    await page.getByRole('button', { name: 'Plus : Etsy', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Modifier', exact: true }).click();
    const etsy = page.getByRole('dialog', { name: 'Modifier le service' });
    await etsy.getByText('Adresse de retour').first().waitFor();
    await etsy.getByRole('button', { name: "Copier l'adresse de retour" }).waitFor();
    await shot('service-form-etsy');
    await etsy.getByRole('button', { name: 'Annuler', exact: true }).click();
    await etsy.waitFor({ state: 'hidden' });
    console.log('proof: "Plus" > "Modifier" opened on Etsy and cancelled, nothing typed');

    await page.getByRole('button', { name: 'Plus : Etsy', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Articles', exact: true }).click();
    await page.getByRole('dialog').first().waitFor();
    await shot('items-linker');
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').first().waitFor({ state: 'hidden' });

    const references = page.getByRole('region', { name: 'Références' });
    const editFormat = async (template) => {
        await references.getByRole('button', { name: 'Modifier le format des commandes', exact: true }).click();
        const dialog = page.getByRole('dialog', { name: 'Modifier le format des commandes' });
        if (template === null) {
            await dialog.getByRole('button', { name: /^Revenir au format d'origine/ }).click();
        } else {
            await dialog.getByLabel('Format').fill(template);
            await dialog.getByText(new RegExp(`Exemple ${template.slice(0, 3)}-`)).waitFor();
        }
        const future = dialog.getByRole('radio', { name: /Prochaines créations seulement/ });
        if (await future.count()) await future.click();
        await shot(template === null ? 'reference-format-restoring' : 'reference-format-edited');
        await dialog.getByRole('button', { name: 'Enregistrer le format', exact: true }).click();
        await toast('Format des commandes enregistré.');
        await dialog.waitFor({ state: 'hidden' });
    };
    await editFormat('VRF-{date}-{random}');
    await references.getByText('VRF-{date}-{random}').waitFor();
    await shot('reference-format-saved');
    console.log('proof: order format saved as VRF-{date}-{random}, future creations only');
    await editFormat(null);
    await references.getByText('CMD-{date}-{random}').first().waitFor();
    await shot('reference-format-restored');
    console.log('proof: order format restored to CMD-{date}-{random}');

    const planning = page.getByRole('region', { name: 'Planning', exact: true });
    const margin = planning.getByRole('spinbutton', { name: "Jours de marge avant l'événement" });
    const original = Number.parseInt(await margin.inputValue(), 10);
    const setMargin = async (days) => {
        await margin.fill(String(days));
        await margin.press('Tab');
        await shot(`planning-margin-${days}-before-save`);
        await planning.getByRole('button', { name: 'Enregistrer', exact: true }).click();
        await toast('Réglages du planning enregistrés.');
        await page.reload();
        await page.getByRole('spinbutton', { name: "Jours de marge avant l'événement" }).waitFor();
        const stored = Number.parseInt(await margin.inputValue(), 10);
        check(stored === days, `margin reads ${stored} after reload, expected ${days}`);
        await shot(`planning-margin-${days}-saved`);
    };
    await setMargin(original + 2);
    console.log(`proof: planning margin ${original} saved as ${original + 2} and read back after reload`);
    await setMargin(original);
    console.log(`proof: planning margin restored to ${original}`);

    await page.getByRole('radio', { name: 'Fjord' }).click();
    await toast('Apparence enregistrée.');
    await shot('theme-fjord');
    await page.reload();
    await page.getByRole('radio', { name: 'Fjord' }).waitFor();
    check((await page.getByRole('radio', { name: 'Fjord' }).getAttribute('aria-checked')) === 'true', 'Fjord not checked after reload');
    check(/--theme-accent: #2f6a8f/.test((await page.locator('html').getAttribute('style')) ?? ''), 'html style does not carry the Fjord accent');
    console.log('proof: Fjord saved and applied after reload');
    await page.getByRole('radio', { name: 'Mousse' }).click();
    await toast('Apparence enregistrée.');
    await page.reload();
    await page.getByRole('radio', { name: 'Mousse' }).waitFor();
    check((await page.getByRole('radio', { name: 'Mousse' }).getAttribute('aria-checked')) === 'true', 'Mousse not checked after reload');
    await shot('theme-mousse-restored');
    console.log('proof: Mousse restored');
};
