import { describe, expect, it } from 'vitest';
import fixture from '../../../tests/Fixtures/channel-price.json';
import { channelPriceChangePayload, previewChannelPrice } from './useChannelPrices.js';

const derived = (unit: string, adjustment: number) => ({ target: 'c1', mode: 'derived', price: null, source: null, adjustment, unit });

describe('derived channel price', () => {
    it.each(fixture.derived)('adds $adjustment ($unit) to $base', ({ base, unit, adjustment, sent, expected }) => {
        const change = derived(unit, adjustment);

        expect(previewChannelPrice({ sellingPrice: base }, change, null)).toBe(expected);
        expect(channelPriceChangePayload(change)?.adjustment).toBe(sent);
    });
});

describe('other channel price modes', () => {
    it('keeps the fixed price', () => {
        expect(previewChannelPrice({ sellingPrice: 900 }, { ...derived('cents', 0), mode: 'fixed', price: 750 }, null)).toBe(750);
    });

    it('follows the selling price', () => {
        expect(previewChannelPrice({ sellingPrice: 900 }, { ...derived('cents', 0), mode: 'selling_price' }, null)).toBe(900);
    });
});
