import type { BrowserContext } from '@playwright/test';
import type { Page } from '@playwright/test';
import { test, expect } from '@playwright/test';
import { watchFocus } from './support/focus.ts';

const URL = 'http://sample.test/page';
const ACT = 'document.getElementById("act")';
const sample = (body: string, script: string) => `<!doctype html><meta charset="utf-8"><body><p id="text">Du texte</p>${body}<input id="other" aria-label="Autre"><script>const act = ${ACT}; const other = document.getElementById("other");${script}</script></body>`;
const BUTTON = '<button id="act">Enregistrer</button>';
const onClick = (code: string) => `act.addEventListener('click', () => { ${code} });`;
const saving = (then: string) => onClick(`act.disabled = true; fetch('/save').then(() => { ${then} });`);
const DIALOG = '<button id="act">Ouvrir</button><div role="dialog" id="pop"><button id="close">Fermer</button></div>';
const closing = (then: string) => `const pop = document.getElementById('pop'); const close = document.getElementById('close'); close.addEventListener('click', () => { pop.remove(); ${then} });`;

async function lossesAfter(context: BrowserContext, body: string, script: string, act: (page: Page) => Promise<unknown> = (page) => page.locator('#act').click()) {
    const focus = await watchFocus(context);
    await context.route('http://sample.test/**', (route) => route.fulfill({ contentType: 'text/html', body: sample(body, script) }));
    const page = await context.newPage();
    await page.goto(URL);
    await act(page);
    return focus.take();
}

type Act = (page: Page) => Promise<unknown>;

const close = (page: Page) => page.locator('#close').click();

const LOSSES: [string, string, string, string, Act?][] = [
    ['a pop-in that closes on nothing', 'button "Fermer" lost it when its pop-in closed', DIALOG, closing(''), close],
    ['a focused control that is removed', 'button "Enregistrer" was removed', BUTTON, onClick('act.remove()')],
    ['a row removed with its focused control', 'button "Enregistrer" was removed', `<ul><li id="row">${BUTTON}</li></ul>`, onClick("document.getElementById('row').remove()")],
    ['a focused control that is disabled', 'button "Enregistrer" was disabled', BUTTON, onClick('act.disabled = true')],
    ['a fieldset disabled around the focused control', 'button "Enregistrer" was disabled', `<fieldset id="lock">${BUTTON}</fieldset>`, onClick("document.getElementById('lock').disabled = true")],
    ['a control enabled again once the save ends', 'button "Enregistrer" was disabled', BUTTON, saving('act.disabled = false')],
    ['a control without a name', 'button.icon.icon--save was removed', '<button id="act" class="icon icon--save" style="width: 20px; height: 20px"></button>', onClick('act.remove()')],
    ['focus put on a hidden control out of the Tab order', 'textbox "Fichier" got focus while out of the Tab order and invisible', `${BUTTON}<input id="file" type="file" tabindex="-1" aria-label="Fichier" style="position: absolute; width: 1px; height: 1px; clip-path: inset(50%)">`, onClick("document.getElementById('file').focus()")],
];

for (const [title, loss, body, script, act] of LOSSES) {
    test(`the focus check reports ${title}`, async ({ context }) => {
        expect(await lossesAfter(context, body, script, act)).toEqual([`${loss} on ${URL}`]);
    });
}

const SILENT: [string, string, string, Act?][] = [
    ['a pop-in that gives focus back to its opener', DIALOG, closing('setTimeout(() => act.focus())'), close],
    ['a locked form that gives focus back once saved', `<fieldset id="lock">${BUTTON}</fieldset>`, onClick("const lock = document.getElementById('lock'); lock.disabled = true; fetch('/save').then(() => { lock.disabled = false; act.focus(); });")],
    ['a link to another page', '<a id="act" href="/next">Suite</a>', ''],
    ['a redirect after a save', BUTTON, saving("location.assign('/next')")],
    ['a reload', BUTTON, onClick('act.disabled = true; location.reload()')],
    ['a Turbo visit', BUTTON, onClick("document.dispatchEvent(new Event('turbo:visit')); act.remove()")],
    ['a Turbo visit that waits before it draws the page', BUTTON, onClick("document.dispatchEvent(new Event('turbo:before-render')); setTimeout(() => { act.remove(); document.dispatchEvent(new Event('turbo:render')); }, 300)")],
    ['a goto', BUTTON, '', async (page: Page) => { await page.locator('#act').focus(); await page.goto(`${URL}?next`); }],
    ['a click on text', BUTTON, '', async (page: Page) => { await page.locator('#act').focus(); await page.locator('#text').click(); }],
    ['focus put on a heading out of the Tab order', `${BUTTON}<h2 id="title" tabindex="-1">Titre</h2>`, onClick("document.getElementById('title').focus()")],
    ['code that takes focus off a control still there', BUTTON, onClick('act.blur()')],
    ['a control removed when nothing had focus', BUTTON, 'act.remove();', async () => {}],
];

for (const [title, body, script, act] of SILENT) {
    test(`the focus check says nothing of ${title}`, async ({ context }) => {
        expect(await lossesAfter(context, body, script, act)).toEqual([]);
    });
}

test('the focus check lists each loss, of every page, and says how to fix them', async ({ context }) => {
    const focus = await watchFocus(context);
    await context.route('http://sample.test/**', (route) => route.fulfill({ contentType: 'text/html', body: sample(BUTTON, onClick('act.remove()')) }));
    for (const name of ['first', 'second']) {
        const page = await context.newPage();
        await page.goto(`http://sample.test/${name}`);
        await page.locator('#act').click();
    }
    const message = await focus.expectKept().then(() => '', (error: unknown) => (error instanceof Error ? error.message : String(error)));
    const [heading, ...lines] = message.split('\n');
    expect([heading, lines.pop()]).toEqual(['Keyboard focus was lost to the page:', 'Fix: keep the button enabled and ignore the second click, or give focus to the control that replaces it.']);
    expect(lines.sort()).toEqual(['first', 'second'].map((name) => `- button "Enregistrer" was removed on http://sample.test/${name}`));
});

test('the focus check does not wait for other requests to report a removed control', async ({ context }) => {
    const losses = await lossesAfter(context, BUTTON, onClick("fetch('/slow'); act.remove()"), async (page) => {
        await page.locator('#act').click();
        await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(resolve)))));
        await page.locator('#other').click();
    });
    expect(losses).toEqual([`button "Enregistrer" was removed on ${URL}`]);
});
