const SIZES = [{ width: 390, height: 844 }, { width: 1280, height: 900 }, { width: 1440, height: 900 }];

const inspect = () => {
    const OVERFLOW = { visible: 'spills', auto: 'scrolls sideways', scroll: 'scrolls sideways' };
    const flagged = [];
    const flag = (kind, element, detail) => flagged.push({ kind, element, detail });
    const lines = (node) => {
        const range = document.createRange();
        range.selectNodeContents(node);
        return new Set([...range.getClientRects()].map((rect) => Math.round(rect.top))).size;
    };
    const textPassesEdge = (element) => {
        const edge = element.getBoundingClientRect().right + 1;
        const texts = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        while (texts.nextNode()) {
            const range = document.createRange();
            range.selectNodeContents(texts.currentNode);
            if (texts.currentNode.data.trim() && range.getBoundingClientRect().right > edge) return true;
        }
        return false;
    };
    const dialogs = [...document.querySelectorAll('[role=dialog], [role=alertdialog]')];
    const roots = dialogs.length ? dialogs : [document.querySelector('main')];
    for (const element of roots.flatMap((root) => [...root.querySelectorAll('*')])) {
        const box = element.getBoundingClientRect();
        if (!element.checkVisibility({ visibilityProperty: true, opacityProperty: true }) || (box.width <= 1 && box.height <= 1) || !element.innerText?.trim()) continue;
        const style = getComputedStyle(element);
        if (style.display !== 'inline' && element.scrollWidth > element.clientWidth + 1 && (style.overflowX !== 'visible' || textPassesEdge(element))) {
            flag(OVERFLOW[style.overflowX] ?? (style.textOverflow === 'ellipsis' ? 'ends in …' : 'cut'), element, `needs ${element.scrollWidth}px, has ${element.clientWidth}px`);
        }
        for (const node of element.childNodes) {
            const short = node.nodeType === Node.TEXT_NODE && node.data.trim().length > 0 && node.data.trim().length <= 25;
            if (short && lines(node) > 1) flag('wraps', element, `on ${lines(node)} lines`);
        }
    }
    const reported = new Map();
    if (document.documentElement.scrollWidth > window.innerWidth) {
        reported.set('page', { kind: 'page wider than the screen', name: 'html', text: '', detail: `needs ${document.documentElement.scrollWidth}px, has ${window.innerWidth}px`, count: 1 });
    }
    for (const { kind, element, detail } of flagged) {
        if (kind === 'spills' && flagged.some((other) => other.element !== element && element.contains(other.element))) continue;
        const name = element.classList.length ? `.${element.classList[0]}` : element.tagName.toLowerCase();
        const known = reported.get(`${kind} ${name}`);
        if (known) known.count += 1;
        else reported.set(`${kind} ${name}`, { kind, name, text: element.innerText.trim().replace(/\s+/g, ' ').slice(0, 40), detail, count: 1 });
    }
    return [...reported.values()];
};

export const widthsOf = (page, shot) => async (name) => {
    const before = page.viewportSize();
    for (const size of SIZES) {
        await page.setViewportSize(size);
        await page.waitForTimeout(400);
        await shot(`${name}-${size.width}`, { fullPage: true });
        const found = await page.evaluate(inspect);
        for (const { kind, name: element, text, detail, count } of found) {
            console.log(`${size.width} ${kind}: ${element} « ${text} » ${detail}${count > 1 ? `, ${count} times` : ''}`);
        }
        if (!found.length) console.log(`${size.width} nothing cut, spilling or wrapped`);
    }
    await page.setViewportSize(before);
};
