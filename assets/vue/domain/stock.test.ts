import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import { countedLines, countedPayload, countKey, lastCheckedAt, lineRefusals, soldOrCounted, startsSoldOnly, type StockSheetLine } from './stock.ts';

const line = (productId: string, over: Partial<StockSheetLine> = {}): StockSheetLine => ({ productId, variant: null, label: productId, categoryName: null, onHand: 5, soldAtEvent: 0, supply: false, ...over });
const sold = line('sold', { soldAtEvent: 2 });
const supply = line('supply', { supply: true });
const idle = line('idle');
const variant = line('idle', { variant: 'A4' });

describe('a line of the sheet', () => {
    it('is counted by its product and variant', () => {
        expect(countKey(idle)).toBe('idle|');
        expect(countKey(variant)).toBe('idle|A4');
    });
});

describe('the counted lines', () => {
    it('take 0 as a count and an emptied field as none', () => {
        expect(countedLines([sold, supply, idle], { 'sold|': 0, 'supply|': null })).toEqual([sold]);
    });

    it('send what was counted of each, and nothing of a line that left the sheet', () => {
        expect(countedPayload([sold, variant], { 'sold|': 0, 'idle|A4': 3, 'gone|': 4 })).toEqual([{ productId: 'sold', variant: null, counted: 0 }, { productId: 'idle', variant: 'A4', counted: 3 }]);
    });
});

describe('« sold at the event only »', () => {
    it('keeps the lines sold, the supplies and those already counted', () => {
        expect(soldOrCounted([sold, supply, idle, variant], { 'idle|A4': 0 })).toEqual([sold, supply, variant]);
    });

    it('starts on when a line was sold, off otherwise', () => {
        expect(startsSoldOnly([idle, sold])).toBe(true);
        expect(startsSoldOnly([idle, supply])).toBe(false);
    });
});

describe('a refused inventory', () => {
    it('gives each sent line its own refusal', () => {
        expect(lineRefusals([sold, variant], { 'items[1].counted': 'Too big.', form: 'other' })).toEqual({ 'sold|': undefined, 'idle|A4': 'Too big.' });
    });
});

describe('the last inventory of an event', () => {
    it('is the latest, whatever the order', () => {
        const check = (checkedAt: string) => ({ id: checkedAt, checkedAt, unexplainedUnits: 0, missedSales: 0 as Cents, lines: [] });

        expect(lastCheckedAt([check('2026-05-02T10:00:00+02:00'), check('2026-05-01T10:00:00+02:00')])).toBe('2026-05-02T10:00:00+02:00');
        expect(lastCheckedAt([])).toBeNull();
    });
});
