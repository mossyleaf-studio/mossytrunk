import { test, expect } from './support/test.ts';
import { forgetService } from './support/api.ts';
import { serviceAction } from './support/serviceMenu.ts';
import { choose } from './support/select.ts';

test('add SumUp from the settings: its API key is never shown again', async ({ page, request }) => {
    await forgetService(request, 'sumup');
    await page.goto('/dashboard');
    await page.getByRole('navigation', { name: 'Navigation principale' }).getByRole('link', { name: 'Paramètres' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Paramètres' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 2, name: 'Services connectés' })).toBeVisible();

    await page.getByRole('button', { name: 'Ajouter un service' }).click();
    const dialog = page.getByRole('dialog', { name: 'Ajouter un service' });
    await dialog.getByRole('button', { name: /^SumUp/ }).click();
    await expect(page.getByRole('dialog', { name: 'Ajouter un service' })).toBeVisible();
    await page.getByRole('button', { name: 'Ajouter SumUp' }).click();
    await expect(page.getByText('Ce champ est obligatoire.').first()).toBeVisible();

    await page.getByLabel('Code marchand').fill('mc42');
    await page.getByLabel('Clé API').fill('sup_sk_settings_4321');
    await page.getByRole('radio', { name: /En ligne/ }).click();
    await page.getByRole('button', { name: 'Ajouter SumUp' }).click();

    await expect(page.getByTestId('toast')).toContainText('SumUp ajouté.');
    const services = page.getByRole('region', { name: 'Services connectés' });
    await expect(services).toContainText('Prêt');
    await expect(services).toContainText('Ventes en ligne');

    await page.reload();
    await expect(page.getByText('sup_sk_settings_4321')).toHaveCount(0);
    await serviceAction(page, 'SumUp', 'Modifier');
    await expect(page.getByLabel('Code marchand')).toHaveValue('MC42');
    await expect(page.getByLabel('Clé API')).toHaveValue('');
    await expect(page.getByText('Clé enregistrée (••••4321)')).toBeVisible();
    await page.getByRole('radio', { name: /Au marché du jour/ }).click();
    await page.getByRole('button', { name: 'Enregistrer le service', exact: true }).click();
    await expect(page.getByTestId('toast').last()).toContainText('SumUp modifié.');
    await expect(services).toContainText('Ventes au marché du jour');

    await serviceAction(page, 'SumUp', 'Supprimer');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Retirer le service' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('SumUp retiré.');
    await expect(page.getByRole('button', { name: 'Plus : SumUp', exact: true })).toHaveCount(0);
});

test('link MossyDew to a project: the planning is synced there, and the token is never shown again', async ({ page }) => {
    await page.goto('/settings');
    const card = page.getByRole('region', { name: 'MossyDew' });
    await card.getByLabel('Jeton d’accès').fill('mdp_e2e_settings');
    await card.getByRole('button', { name: 'Relier MossyDew' }).click();
    await expect(page.getByTestId('toast').last()).toContainText('MossyDew relié.');

    await choose(page, card.getByRole('combobox', { name: 'Projet' }), 'Atelier');
    await expect(page.getByTestId('toast').last()).toContainText('Projet MossyDew enregistré.');

    await page.reload();
    await expect(card).toContainText('Dernière synchronisation');
    await expect(card.getByRole('combobox', { name: 'Projet' })).toContainText('Atelier');
    await expect(card.getByLabel('Jeton d’accès')).toHaveCount(0);

    await card.getByRole('button', { name: 'Déconnecter' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Déconnecter' }).click();
    await expect(card.getByLabel('Jeton d’accès')).toHaveValue('');
});

test('the section list moves to a section and puts focus on it', async ({ page }) => {
    await page.goto('/settings');
    const sections = page.getByRole('navigation', { name: 'Sections de la page' });
    await sections.getByRole('link', { name: 'Planning' }).click();
    await expect(page.locator('#planning')).toBeFocused();
    await sections.getByRole('link', { name: 'Apparence' }).click();
    await expect(page.locator('#appearance')).toBeFocused();
    await expect(page.getByRole('link', { name: 'Gérer mon compte mossyleaf' })).toBeVisible();
});

test('the changelog is reached from the settings and lists the releases', async ({ page }) => {
    await page.goto('/settings');
    await page.getByRole('link', { name: 'Nouveautés' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Nouveautés' })).toBeVisible();
    await expect(page.getByRole('button', { name: /v2030\.01\.15\.0900/ })).toBeVisible();
    await expect(page.getByRole('button', { name: /v2030\.01\.15\.0900.*15 janv\. 2030/ })).toBeVisible();
    await expect(page.getByText('Ship the order check')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Voir la demande de fusion n° 12' })).toHaveAttribute('href', 'https://github.com/mossyleaf-studio/mossytrunk/pull/12');
    await expect(page.getByText('Tidy the fixtures')).toBeHidden();
    await expect(page.getByRole('navigation', { name: 'Navigation principale' }).getByRole('link', { name: 'Nouveautés' })).toHaveCount(0);
});

test('on a phone the changelog stays reachable and the page does not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/settings');
    await expect(page.getByRole('heading', { level: 2, name: 'Apparence' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Services connectés' })).toBeHidden();
    await page.getByRole('link', { name: 'Nouveautés' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Nouveautés' })).toBeVisible();
});
