export default async ({ page, shot, choose, ports }) => {
    page.setDefaultTimeout(30000);
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
    };
    const onMock = () => page.locator('input[name="username"]').waitFor();
    const openAccountMenu = () => page.getByRole('button', { name: /^(Compte|Account) / }).click();
    const signOut = async () => {
        await page.goto('/dashboard');
        await Promise.all([
            page.waitForURL(new RegExp(`localhost:${ports[2]}|/login`), { waitUntil: 'commit' }),
            openAccountMenu().then(() => page.getByRole('menuitem', { name: 'Se déconnecter' }).click({ noWaitAfter: true })),
        ]);
        await onMock();
    };
    const signInOnMock = async (account, claims = null) => {
        await page.locator('input[name="username"]').fill(account);
        if (claims) await page.locator('textarea[name="claims"]').fill(JSON.stringify(claims));
        await page.getByRole('button', { name: 'Sign-in' }).click();
    };
    const link = (name) => page.getByRole('link', { name, exact: true }).first();

    await page.goto('/');
    await page.waitForURL(/\/dashboard$/);
    await page.getByRole('heading', { name: 'Carnet de bord', exact: true }).first().waitFor();
    await page.getByText('demo@mossytrunk.local').waitFor();
    await page.getByText('Atelier Mousse', { exact: true }).first().waitFor();
    await shot('signed-in-demo');
    console.log('proof: / lands on /dashboard, account block shows demo@mossytrunk.local and Atelier Mousse');

    await link('Paramètres').click();
    await page.getByRole('heading', { name: 'Paramètres', exact: true }).first().waitFor();
    await page.getByRole('link', { name: 'mossytrunk', exact: true }).click();
    await page.waitForURL(/\/dashboard$/);
    console.log('proof: brand link goes back to /');

    await shot('language-before');
    await openAccountMenu();
    await page.getByRole('menuitemradio', { name: 'English' }).click();
    await link('Orders').waitFor();
    check((await page.locator('html').getAttribute('lang')) === 'en', 'html lang is not en');
    await shot('language-english');
    await page.context().clearCookies({ name: 'locale' });
    await page.reload();
    await link('Orders').waitFor();
    console.log('proof: English survives a reload without the locale cookie, so the account holds it');
    await openAccountMenu();
    await page.getByRole('menuitemradio', { name: 'Français' }).click();
    await link('Commandes').waitFor();
    check((await page.locator('html').getAttribute('lang')) === 'fr', 'html lang is not fr');
    await shot('language-back-to-french');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    const menu = page.getByRole('navigation', { name: 'Navigation principale' });
    await menu.waitFor();
    const scrolls = await menu.evaluate((element) => element.scrollWidth > element.clientWidth);
    await shot('phone-menu');
    console.log(`proof: phone menu scrolls sideways = ${scrolls}`);
    await page.setViewportSize({ width: 1360, height: 900 });

    const missing = await page.goto('/no-such-page');
    check(missing.status() === 404, `unknown page answered ${missing.status()}`);
    await shot('not-found');
    console.log('proof: /no-such-page answers 404');

    await signOut();
    await shot('after-sign-out');
    const forged = await page.goto('/login/check?state=forged&code=forged');
    await page.getByRole('heading', { name: 'Connexion', exact: true }).waitFor();
    await page.getByText('MossyTrunk utilise votre compte mossyleaf').waitFor();
    console.log(`proof: failed sign-in page (${forged.status()}) says: ${await page.getByRole('alert').innerText()}`);
    await shot('login-error');
    await page.getByRole('link', { name: 'Se connecter avec mossyleaf' }).click();
    await onMock();
    await signInOnMock('autre');
    await page.waitForURL(/\/dashboard$/);
    await page.getByText('Autre atelier', { exact: true }).first().waitFor();
    await page.getByText('autre@mossytrunk.local').waitFor();
    await shot('signed-in-as-autre');
    await page.goto('/products');
    await page.getByRole('heading', { name: 'Produits', exact: true }).first().waitFor();
    await page.waitForLoadState('networkidle');
    check((await page.getByRole('link', { name: 'Sticker Brume' }).count()) === 0, 'autre sees a product of Atelier Mousse');
    await shot('autre-products-isolated');
    console.log('proof: autre sees Autre atelier and none of Atelier Mousse products');

    await signOut();
    await page.goto('/products');
    await page.waitForURL(new RegExp(`localhost:${ports[2]}.*authorize`));
    await onMock();
    await signInOnMock('demo');
    await page.waitForURL(/\/products$/);
    await page.getByRole('link', { name: 'Sticker Brume' }).first().waitFor();
    await shot('back-on-requested-page');
    console.log('proof: signed-out /products went to the mock and came back to /products as demo');

    await signOut();
    await page.goto('/login');
    await onMock();
    const suffix = Date.now().toString(36);
    const email = `fern-${suffix}@verify.test`;
    await signInOnMock(`fern-${suffix}`, { email, name: `Fern ${suffix}` });
    await page.waitForURL(/\/dashboard$/);
    await page.getByText(email).waitFor();
    await page.getByText(`Fern ${suffix}`, { exact: true }).first().waitFor();
    await page.getByRole('heading', { name: 'Pas encore de ventes' }).waitFor();
    const create = page.getByRole('link', { name: 'Créer un événement' });
    await create.waitFor();
    check((await create.getAttribute('href')) === '/events?new', 'welcome link does not go to /events?new');
    await shot('new-account-welcome');
    console.log(`proof: new account ${email} opened workspace "Fern ${suffix}" and sees the welcome block`);
};
