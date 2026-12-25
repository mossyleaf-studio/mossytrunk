import type { Page } from '@playwright/test';

export const E2E_ACCOUNT = 'e2e';
export const E2E_EMAIL = 'e2e@mossytrunk.local';
export const E2E_WORKSPACE = 'E2E';
export const LANE_SESSIONS = '.auth';

export const urlOfLane = (lane: number) => `${process.env['BASE_URL'] ?? 'http://localhost'}:${8000 + lane}`;
export const sessionOfLane = (lane: number) => `${LANE_SESSIONS}/lane-${lane}.json`;

export async function signInWithAccount(page: Page, account: string, claims: Record<string, string> | null = null) {
    await page.locator('input[name="username"]').fill(account);
    if (claims) await page.locator('textarea[name="claims"]').fill(JSON.stringify(claims));
    await page.getByRole('button', { name: 'Sign-in' }).click();
}

export async function signIn(page: Page, account = E2E_ACCOUNT, claims: Record<string, string> = { email: E2E_EMAIL, mossytrunk_workspace: E2E_WORKSPACE }) {
    await page.goto('/login');
    await signInWithAccount(page, account, claims);
    await page.waitForURL(/\/dashboard$/);
}
