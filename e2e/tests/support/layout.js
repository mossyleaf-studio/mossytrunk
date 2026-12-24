import { readFileSync } from 'node:fs';
import { expect } from '@playwright/test';
import { measureLayout, WIDTHS } from './measure.js';

const known = JSON.parse(readFileSync(new URL('./layout-known.json', import.meta.url), 'utf8'));

export const SIZES = { phone: WIDTHS[0], desktop: WIDTHS.at(-1) };

const FIXES = {
    wide: 'give the widest element min-width: 0 with overflow-wrap: anywhere, or stack earlier',
    cut: 'give it min-width: 0 with overflow-wrap: anywhere',
    spills: 'give it min-width: 0 with overflow-wrap: anywhere',
    overlap: 'give it a flexible track, or stack earlier',
    collapsed: 'give its column a flexible track, or stack earlier',
    ellipsis: 'give it a title holding the full text, or let it wrap in a pop-in',
    sideways: 'let its content wrap, or stack its rows from the width of their container',
};

const describe = (fault, path, width) => `${path} at ${width}px: ${fault.kind} ${fault.element} « ${fault.text} » ${fault.detail}${fault.count > 1 ? `, ${fault.count} times` : ''}. Fix: ${FIXES[fault.kind]}.`;

const knownOn = (path) => known[path.replace(/[0-9A-HJKMNP-TV-Z]{26}/g, ':id')] ?? [];

export async function expectCleanLayout(page, path, allowed = knownOn(path)) {
    await page.goto(path);
    await expect(page).toHaveURL((url) => url.pathname === path);
    await page.waitForLoadState('networkidle');
    await expectCleanWidths(page, path, allowed);
}

export async function expectCleanWidths(page, path, allowed = knownOn(path)) {
    const matched = new Set();
    for (const viewport of WIDTHS) {
        await page.setViewportSize(viewport);
        await expect.poll(async () => (await page.evaluate(measureLayout)).flatMap((fault) => {
            const exception = allowed.find((entry) => entry.element === fault.element && entry.kind === fault.kind);
            if (!exception) return [describe(fault, path, viewport.width)];
            matched.add(exception);
            return [];
        }), { message: `layout of ${path} at ${viewport.width}px`, timeout: 5000 }).toEqual([]);
    }
    const stale = allowed.filter((entry) => !matched.has(entry)).map((entry) => `${entry.kind} ${entry.element} is no longer found on ${path}: remove it from layout-known.json`);
    expect(stale).toEqual([]);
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
