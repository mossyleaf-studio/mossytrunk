import { toCents, type Cents } from './cents.ts';
import { describe, expect, it } from 'vitest';
import fixture from '../../../tests/Fixtures/channel-price.json';
import { NO_FORMAT, channelPriceChangePayload, concernedBy, ownPriceOn, previewChannelPrice, priceFormatsOf, priceOn, severalPrices } from './useChannelPrices.ts';

const derived = (unit: string, adjustment: number) => ({ target: 'c1', mode: 'derived', price: null, source: null, adjustment, unit });

describe('derived channel price', () => {
    it.each(fixture.derived)('adds $adjustment ($unit) to $base', ({ base, unit, adjustment, sent, expected }) => {
        const change = derived(unit, adjustment);

        expect(previewChannelPrice({ sellingPrice: toCents(base / 100) }, change, null)).toBe(expected);
        expect(channelPriceChangePayload(change)?.adjustment).toBe(sent);
    });
});

describe('other channel price modes', () => {
    it.each(['fixed', 'selling_price'])('leaves behind the adjustment typed before switching to %s', (mode) => {
        expect(channelPriceChangePayload({ ...derived('percent', 20_000), mode })?.adjustment).toBe(0);
    });

    it('keeps the fixed price', () => {
        expect(previewChannelPrice({ sellingPrice: toCents(9) }, { ...derived('cents', 0), mode: 'fixed', price: toCents(7.5) }, null)).toBe(750);
    });

    it('follows the selling price', () => {
        expect(previewChannelPrice({ sellingPrice: toCents(9) }, { ...derived('cents', 0), mode: 'selling_price' }, null)).toBe(900);
    });
});

describe('prices per format', () => {
    const print = {
        sellingPrice: toCents(3),
        channelPrices: {} as Record<string, Cents>,
        formats: [
            { name: '15x15', price: toCents(5), channelPrices: { etsy: toCents(7) } as Record<string, Cents> },
            { name: '8x8', price: toCents(3), channelPrices: {} as Record<string, Cents> },
        ],
    };
    const etsy = { id: 'etsy', main: false };
    const zine = { sellingPrice: toCents(9), channelPrices: { etsy: toCents(9.5) } as Record<string, Cents>, formats: [] };

    it('prices a variant by its format, on the channel or on its own', () => {
        expect(priceOn(print, etsy, '15x15 · vert')).toBe(700);
        expect(priceOn(print, etsy, '8x8 · vert')).toBe(300);
        expect(priceOn(print, null, '15x15')).toBe(500);
        expect(ownPriceOn(print, etsy, '8x8')).toBeNull();
        expect(priceOn(zine, etsy, null)).toBe(950);
        expect(severalPrices(print)).toBe(true);
        expect(severalPrices(zine)).toBe(false);
    });

    it('lists the formats to price and the products each concerns', () => {
        expect(priceFormatsOf([print, zine])).toEqual(['15x15', '8x8', NO_FORMAT]);
        expect(concernedBy([print, zine], '8X8')).toEqual([print]);
        expect(concernedBy([print, zine], NO_FORMAT)).toEqual([zine]);
    });
});
