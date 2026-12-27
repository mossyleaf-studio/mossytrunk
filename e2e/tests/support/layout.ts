import { readFileSync } from 'node:fs';
import { expect, type Locator, type Page } from '@playwright/test';
import { measureLayout, WIDTHS, type Fault } from './measure.ts';
import { checked, isText, listOf, recordOf, shaped } from './json.ts';

export type Allowed = { element: string; kind: string };

const known = checked(
    JSON.parse(readFileSync(new URL('./layout-known.json', import.meta.url), 'utf8')),
    recordOf(listOf(shaped<Allowed>({ element: isText, kind: isText }))),
    'layout-known.json',
);

export const SIZES = { phone: WIDTHS[0], desktop: WIDTHS[3] };

const FIXES = {
    wide: 'give the widest element min-width: 0 with overflow-wrap: anywhere, or stack earlier',
    cut: 'give it min-width: 0 with overflow-wrap: anywhere',
    spills: 'give it min-width: 0 with overflow-wrap: anywhere',
    overlap: 'give it a flexible track, or stack earlier',
    collapsed: 'give its column a flexible track, or stack earlier',
    ellipsis: 'give it a title holding the full text, or let it wrap in a pop-in',
    sideways: 'let its content wrap, or stack its rows from the width of their container',
};

const describe = (fault: Fault, path: string, width: number) => `${path} at ${width}px: ${fault.kind} ${fault.element} « ${fault.text} » ${fault.detail}${fault.count > 1 ? `, ${fault.count} times` : ''}. Fix: ${FIXES[fault.kind]}.`;

const knownOn = (path: string): Allowed[] => known[path.replace(/[0-9A-HJKMNP-TV-Z]{26}/g, ':id')] ?? [];

export async function ready(page: Page) {
    const settled = await page.evaluate(async () => {
        await document.fonts.ready;
        return window.__focusSettled?.(5000);
    });
    expect(settled, `${page.url()} never became ready`).toBe(true);
}

export async function load(page: Page, path: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { level: 1 }).first(), `${path} never became ready`).toBeVisible();
    await ready(page);
}

export async function expectCleanLayout(page: Page, path: string, allowed = knownOn(path)) {
    await load(page, path);
    await expect(page, path).toHaveURL((url) => url.pathname === path);
    await expectCleanWidths(page, path, allowed);
}

export async function expectCleanWidths(page: Page, path: string, allowed = knownOn(path)) {
    const matched = new Set<Allowed>();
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

export async function expectReadableDraftLine(line: Locator, total: Locator, otherInputs: Locator[] = []) {
    await expect(total).toBeVisible();
    for (const field of [line.locator('input'), ...otherInputs]) {
        expect(await field.evaluate((input) => input.scrollWidth - input.clientWidth)).toBeLessThanOrEqual(0);
    }
    const boxes = await Promise.all([line.locator('input'), total, line.getByRole('button', { name: /^Supprimer/ })].map((locator) => locator.boundingBox()));
    for (const [index, box] of boxes.entries()) {
        for (const other of boxes.slice(index + 1)) {
            if (!box || !other) throw new Error('A field of the draft line has no box');
            expect(box.x + box.width <= other.x || other.x + other.width <= box.x || box.y + box.height <= other.y || other.y + other.height <= box.y).toBe(true);
        }
    }
    expect(await total.evaluate((span) => span.scrollWidth - span.clientWidth)).toBeLessThanOrEqual(0);
}

export async function expectNothingUnderSelectionBar(page: Page, steps: number) {
    const underBar = () => page.evaluate(() => {
        const bar = document.querySelector('.selection-bar');
        const focused = document.activeElement;
        if (!bar || !focused || focused === document.body || bar.contains(focused)) return null;
        const barBox = bar.getBoundingClientRect();
        const box = focused.getBoundingClientRect();
        const covered = barBox.top < box.bottom && box.top < barBox.bottom && barBox.left < box.right && box.left < barBox.right;
        return covered ? `${focused.tagName.toLowerCase()} ${focused.getAttribute('aria-label') ?? ''} at ${Math.round(box.top)}-${Math.round(box.bottom)} under the bar at ${Math.round(barBox.top)}-${Math.round(barBox.bottom)}` : null;
    });
    for (let step = 0; step < steps; step += 1) {
        await page.keyboard.press('Tab');
        expect(await underBar()).toBeNull();
    }
}
