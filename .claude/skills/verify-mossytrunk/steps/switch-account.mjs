export default async ({ page, shot }) => {
    await page.goto('/dashboard');
    await Promise.all([
        page.waitForURL(/localhost:21012|\/login/, { waitUntil: 'commit' }),
        page.getByRole('button', { name: 'Se déconnecter' }).click({ noWaitAfter: true }),
    ]);
    await page.locator('input[name="username"]').waitFor();
    await shot('after-sign-out');
    await page.goto('/login');
    await page.locator('input[name="username"]').fill('autre');
    await page.getByRole('button', { name: 'Sign-in' }).click();
    await page.waitForURL(/\/dashboard$/);
    await page.getByText('Autre atelier').waitFor();
    await shot('signed-in-as-autre');
};
