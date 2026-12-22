import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { widthsOf } from './widths.mjs';

const { chromium, selectors } = createRequire(`${process.cwd()}/`)('@playwright/test');
selectors.setTestIdAttribute('data-test');
const app = process.env.VERIFY_APP;
const ports = process.env.VERIFY_HOST_PORTS.split(',');
const runDir = path.join(process.env.VERIFY_EVIDENCE, new Date().toISOString().replace(/[:.]/g, '-'));
fs.mkdirSync(runDir, { recursive: true });

const browser = await chromium.launch({
    args: [`--host-resolver-rules=MAP localhost host.docker.internal,EXCLUDE host.docker.internal`],
});
const context = await browser.newContext({ baseURL: app, locale: 'fr-FR', timezoneId: 'Europe/Paris', viewport: { width: 1360, height: 900 } });
await context.route('**/_wdt/**', (route) => route.fulfill({ status: 204 }));
const page = await context.newPage();
const log = [];
page.on('console', (m) => m.type() === 'error' && log.push(`console error: ${m.text()}`));
page.on('pageerror', (e) => log.push(`page error: ${e.message}`));
page.on('response', (r) => r.status() >= 400 && log.push(`${r.status()} ${r.request().method()} ${r.url()}`));

let count = 0;
const shot = async (name, { fullPage = false } = {}) => {
    const file = path.join(runDir, `${String(++count).padStart(2, '0')}-${name}.png`);
    await page.screenshot({ path: file, fullPage });
    console.log(`shot ${path.relative('/app', file)} at ${page.url()}`);
};

const fillDate = async (group, iso) => {
    const [date, time = ''] = iso.split('T');
    const [year, month, day] = date.split('-');
    const [hour, minute] = time.split(':');
    const values = [day, month, year, hour, minute];
    const segments = group.getByRole('spinbutton');
    for (const index of [2, 1, 0, 3, 4].filter((i) => values[i])) {
        await segments.nth(index).click();
        await segments.nth(index).pressSequentially(values[index]);
    }
};

const choose = async (combobox, option) => {
    await combobox.click();
    await page.getByRole('option', { name: option }).first().click();
};

let failure = null;
try {
    await page.goto('/login');
    await page.locator('input[name="username"]').fill(process.env.VERIFY_ACCOUNT);
    await Promise.all([page.waitForURL(/\/dashboard$/, { waitUntil: 'commit', timeout: 90000 }), page.getByRole('button', { name: 'Sign-in' }).click({ noWaitAfter: true })]);
    await page.getByRole('navigation').first().waitFor({ timeout: 90000 });
    const steps = (await import(process.env.VERIFY_STEPS)).default;
    await steps({ page, shot, widths: widthsOf(page, shot), fillDate, choose, app, ports });
} catch (error) {
    failure = error;
    await shot('failure').catch(() => {});
}
fs.writeFileSync(path.join(runDir, 'log.txt'), `${log.join('\n')}\n${failure ? `FAILED: ${failure.stack}` : 'OK'}\n`);
console.log(log.length ? `browser log:\n${log.join('\n')}` : 'browser log: clean');
await browser.close();
if (failure) {
    console.error(failure.message);
    process.exit(1);
}
