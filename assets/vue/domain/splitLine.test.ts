import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import { amountPaid, linePrice, settleableWith, worthOf } from './splitLine.ts';

const line = (id: string, productId: string | null = null, outsideCatalogue = false) => ({ id, productId, outsideCatalogue });
const print = {
    id: 'print',
    sellingPrice: 1000 as Cents,
    channelPrices: {},
    formats: [{ name: 'A3', price: 1800 as Cents, channelPrices: {} }],
};

describe('settleableWith', () => {
    it('offers the other lines without a product that are not hors catalogue', () => {
        const lines = [line('split'), line('other'), line('outside', null, true), line('linked', 'print')];

        expect(settleableWith(lines, 'split').map(({ id }) => id)).toEqual(['other']);
    });
});

describe('amountPaid', () => {
    const others = [{ id: 'a', total: 300 }, { id: 'b', total: 200 }];

    it('adds the ticked lines to the split one', () => {
        expect(amountPaid({ total: 1000 }, others, [])).toBe(1000);
        expect(amountPaid({ total: 1000 }, others, ['b'])).toBe(1200);
    });
});

describe('worth of the chosen products', () => {
    it('takes the price of the format when it has its own', () => {
        expect(linePrice(print, null)).toBe(1000);
        expect(linePrice(print, 'A3')).toBe(1800);
    });

    it('counts an unknown product for nothing', () => {
        expect(linePrice(undefined, null)).toBe(0);
        expect(worthOf([{ productId: 'print', variant: 'A3', quantity: 2 }, { productId: 'gone', variant: null, quantity: 1 }], [print])).toBe(3600);
    });
});
