import { expect } from '@playwright/test';

export const SIZES = {
    phone: { width: 390, height: 844 },
    tablet: { width: 820, height: 1180 },
    desktop: { width: 1440, height: 900 },
};

const findFaults = () => {
    const root = document.documentElement;
    const faults = [];
    const name = (element) => `${element.tagName.toLowerCase()}.${[...element.classList].join('.')}`;
    const ancestors = function* (element) {
        for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) yield parent;
    };
    const visible = (element) => element.checkVisibility({ opacityProperty: true, visibilityProperty: true });

    if (root.scrollWidth > root.clientWidth + 1) faults.push(`the page is ${root.scrollWidth - root.clientWidth}px wider than the screen`);

    for (const element of document.querySelectorAll('button, a[href], input, select, textarea, h1, h2')) {
        const box = element.getBoundingClientRect();
        if (box.width < 2 || box.height < 2 || box.right < 0 || box.bottom < 0 || !visible(element)) continue;
        let left = 0;
        let right = root.clientWidth;
        let scrolls = false;
        for (const parent of ancestors(element)) {
            const { overflowX } = getComputedStyle(parent);
            if (overflowX === 'visible') continue;
            if (overflowX === 'auto' || overflowX === 'scroll') {
                scrolls = true;
                break;
            }
            const frame = parent.getBoundingClientRect();
            if (frame.width < 2) scrolls = true;
            left = Math.max(left, frame.left);
            right = Math.min(right, frame.right);
        }
        if (!scrolls && (box.right > right + 1 || box.left < left - 1)) faults.push(`${name(element)} is cut off (${Math.round(box.left)}-${Math.round(box.right)} in ${Math.round(left)}-${Math.round(right)})`);
    }
    return faults;
};

export async function expectCleanLayout(page, path) {
    await page.goto(path);
    await expect(page).toHaveURL((url) => url.pathname === path);
    await page.waitForLoadState('networkidle');
    for (const [size, viewport] of Object.entries(SIZES)) {
        await page.setViewportSize(viewport);
        await expect.poll(() => page.evaluate(findFaults), { message: `${path} at ${size} size`, timeout: 5000 }).toEqual([]);
    }
}

export async function expectReadableDraftLine(line, total, otherInputs = []) {
    await expect(total).toBeVisible();
    for (const field of [line.locator('input'), ...otherInputs]) {
        expect(await field.evaluate((input) => input.scrollWidth - input.clientWidth)).toBeLessThanOrEqual(0);
    }
    const boxes = await Promise.all([line.locator('input'), total, line.getByRole('button', { name: /^Supprimer/ })].map((locator) => locator.boundingBox()));
    for (const [index, box] of boxes.entries()) {
        for (const other of boxes.slice(index + 1)) {
            expect(box.x + box.width <= other.x || other.x + other.width <= box.x || box.y + box.height <= other.y || other.y + other.height <= box.y).toBe(true);
        }
    }
    expect(await total.evaluate((span) => span.scrollWidth - span.clientWidth)).toBeLessThanOrEqual(0);
}

export async function expectNothingUnderSelectionBar(page, steps) {
    const underBar = () => page.evaluate(() => {
        const bar = document.querySelector('.selection-bar');
        const focused = document.activeElement;
        if (!bar || !focused || focused === document.body || bar.contains(focused)) return null;
        const [barBox, box] = [bar, focused].map((element) => element.getBoundingClientRect());
        const covered = barBox.top < box.bottom && box.top < barBox.bottom && barBox.left < box.right && box.left < barBox.right;
        return covered ? `${focused.tagName.toLowerCase()} ${focused.getAttribute('aria-label') ?? ''} at ${Math.round(box.top)}-${Math.round(box.bottom)} under the bar at ${Math.round(barBox.top)}-${Math.round(barBox.bottom)}` : null;
    });
    for (let step = 0; step < steps; step += 1) {
        await page.keyboard.press('Tab');
        expect(await underBar()).toBeNull();
    }
}
