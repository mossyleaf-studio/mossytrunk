import { measureLayout, WIDTHS } from '../../../e2e/tests/support/measure.ts';

const observe = () => {
    const found = new Map();
    const report = (kind, element, detail) => {
        const name = element.classList.length ? `.${element.classList[0]}` : element.tagName.toLowerCase();
        const known = found.get(`${kind} ${name}`);
        if (known) known.count += 1;
        else found.set(`${kind} ${name}`, { kind, element: name, text: element.innerText.trim().replace(/\s+/g, ' ').slice(0, 40), detail, count: 1 });
    };
    const dialogs = [...document.querySelectorAll('[role=dialog], [role=alertdialog]')];
    const roots = dialogs.length ? dialogs : [document.body];
    for (const element of roots.flatMap((root) => [...root.querySelectorAll('*')])) {
        if (!element.checkVisibility({ visibilityProperty: true, opacityProperty: true }) || !element.innerText?.trim()) continue;
        if (['auto', 'scroll'].includes(getComputedStyle(element).overflowX) && element.scrollWidth > element.clientWidth + 1) {
            report('scrolls sideways', element, `needs ${element.scrollWidth}px, has ${element.clientWidth}px`);
        }
        for (const node of element.childNodes) {
            if (node.nodeType !== Node.TEXT_NODE || !node.data.trim() || node.data.trim().length > 25) continue;
            const range = document.createRange();
            range.selectNodeContents(node);
            const lines = new Set([...range.getClientRects()].map((rect) => Math.round(rect.top))).size;
            if (lines > 1) report('wraps', element, `on ${lines} lines`);
        }
    }
    return [...found.values()];
};

export const widthsOf = (page, shot) => async (name) => {
    const before = page.viewportSize();
    for (const size of WIDTHS) {
        await page.setViewportSize(size);
        await page.waitForTimeout(400);
        await shot(`${name}-${size.width}`, { fullPage: true });
        const found = [...await page.evaluate(measureLayout), ...await page.evaluate(observe)];
        for (const { kind, element, text, detail, count } of found) {
            console.log(`${size.width} ${kind}: ${element} « ${text} » ${detail}${count > 1 ? `, ${count} times` : ''}`);
        }
        if (!found.length) console.log(`${size.width} nothing cut, spilling or wrapped`);
    }
    await page.setViewportSize(before);
};
