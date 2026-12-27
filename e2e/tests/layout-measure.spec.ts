import { test, expect } from './support/test.ts';
import { expectCleanLayout } from './support/layout.ts';
import { measureLayout } from './support/measure.ts';

const LONG = 'Anticonstitutionnellement_autocollants_holographiques';
const sample = (body: string) => `<!doctype html><meta name="viewport" content="width=device-width"><style>body { margin: 0; font: 16px/20px monospace; } p, h1 { margin: 0; } div { box-sizing: border-box; }</style><body>${body}</body>`;
const ELLIPSIS = 'overflow: hidden; white-space: nowrap; text-overflow: ellipsis';

const FAULTS: [string, string, string][] = [
    ['a text cut by a box that hides it', 'cut', `<div style="width: 100px; overflow: hidden"><p>${LONG}</p></div>`],
    ['a text sticking out of its box', 'spills', `<div style="width: 100px; border: 1px solid">${LONG}</div>`],
    ['a text over another text', 'overlap', '<p>Premier texte</p><p style="margin-top: -20px">Second texte</p>'],
    ['a text over a control', 'overlap', '<p>Un texte assez long</p><input style="display: block; margin-top: -20px">'],
    ['a column a few letters wide', 'collapsed', `<p style="width: 3ch; overflow-wrap: anywhere">Catégories</p>`],
    ['an ellipsis without a title', 'ellipsis', `<p style="width: 100px; ${ELLIPSIS}">${LONG}</p>`],
    ['an ellipsis that leaves nothing to read', 'collapsed', `<p style="width: 12px; ${ELLIPSIS}" title="${LONG}">${LONG}</p>`],
    ['a page wider than the screen', 'wide', '<div style="width: 3000px; height: 1px"></div>'],
    ['a button cut off', 'cut', '<div style="width: 50px; overflow: hidden"><button style="width: 200px">OK</button></div>'],
    ['a table that scrolls sideways on a computer', 'sideways', `<div style="width: 100px; overflow-x: auto"><table><tr><td style="white-space: nowrap">${LONG}</td></tr></table></div>`],
    ['a pop-in that scrolls sideways', 'sideways', `<div role="dialog" style="width: 100px; overflow-y: auto"><p style="white-space: nowrap">${LONG}</p></div>`],
    ['an ellipsis in a pop-in, even with a title', 'ellipsis', `<div role="dialog"><p style="width: 100px; ${ELLIPSIS}" title="${LONG}">${LONG}</p></div>`],
];

for (const [title, kind, body] of FAULTS) {
    test(`the layout check finds ${title}`, async ({ page }) => {
        await page.setContent(sample(body));
        expect((await page.evaluate(measureLayout)).map((fault) => fault.kind)).toContain(kind);
    });
}

const SILENT: [string, string][] = [
    ['an ellipsis whose title holds the text', `<div title="Stock : ${LONG}"><p style="width: 100px; ${ELLIPSIS}">${LONG}</p></div>`],
    ['text out of view in an area that scrolls sideways', `<div style="width: 100px; overflow-x: auto; border: 1px solid; white-space: nowrap">${LONG}</div>`],
    ['text for screen readers only', `<span style="position: absolute; width: 1px; height: 1px; overflow: hidden; white-space: nowrap">${LONG}</span><p>Visible</p>`],
    ['hidden elements', `<div style="width: 10px; overflow: hidden; visibility: hidden">${LONG}</div><div style="display: none">${LONG}</div><div style="opacity: 0">${LONG}</div>`],
    ['bars, sticky headers and messages that float over the page', '<p>Sous les barres</p><div style="position: fixed; top: 0; background: white">Barre fixe</div><div style="position: sticky; top: 0; margin-top: -20px">En-tête</div><div style="position: absolute; top: 0">Message</div>'],
];

for (const [title, body] of SILENT) {
    test(`the layout check says nothing of ${title}`, async ({ page }) => {
        await page.setContent(sample(body));
        expect(await page.evaluate(measureLayout)).toEqual([]);
    });
}

test('the layout check finds a row action out of view in a table meant to fit, on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.setContent(sample('<div class="data-table--fit"><div style="width: 100px; overflow-x: auto"><table><tr><td style="min-width: 200px"><div style="width: 200px"></div></td><td class="data-table__cell--actions"><button>OK</button></td></tr></table></div></div>'));
    expect((await page.evaluate(measureLayout)).map((fault) => fault.kind)).toContain('sideways');
});

test('the layout check reads what is scrolled out of the window', async ({ page }) => {
    await page.setContent(sample(`<div style="width: 100px; overflow: hidden"><p>${LONG}</p></div><div style="width: 50px; overflow: hidden"><button style="width: 200px"></button></div><div style="height: 3000px"></div>`));
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    expect((await page.evaluate(measureLayout)).map((fault) => `${fault.kind} ${fault.element}`)).toEqual(['cut p', 'cut button']);
});

test('the layout check reads the pop-in and not the page behind it', async ({ page }) => {
    await page.setContent(sample(`<div style="width: 50px; overflow: hidden">${LONG}</div><div role="dialog" style="position: fixed; top: 100px; width: 50px; overflow: hidden"><p class="pop-in__line">${LONG}</p></div>`));
    expect((await page.evaluate(measureLayout)).map((fault) => fault.element)).toEqual(['p.pop-in__line']);
});

test('a known exception silences its fault, and fails once nothing matches it', async ({ page }) => {
    await page.route('**/sample', (route) => route.fulfill({ contentType: 'text/html', body: sample('<h1>Page</h1><div class="deliberate" style="width: 100px; border: 1px solid">Anticonstitutionnellement</div>') }));
    const exception = { element: 'div.deliberate', kind: 'spills', reason: 'sample' };
    await expectCleanLayout(page, '/sample', [exception]);
    await expect(expectCleanLayout(page, '/sample', [exception, { ...exception, element: 'div.gone' }])).rejects.toThrow('spills div.gone is no longer found on /sample: remove it from layout-known.json');
});

test('a page that never stops loading fails by name and is not measured', async ({ page }) => {
    await page.route('**/never', () => {});
    await page.route('**/sample', (route) => route.fulfill({ contentType: 'text/html', body: sample(`<h1>Page</h1><p style="margin-top: -20px">Par-dessus</p><script>fetch('/never')</script>`) }));
    await expect(expectCleanLayout(page, '/sample', [])).rejects.toThrow('/sample never became ready');
    await page.goto('about:blank');
});
