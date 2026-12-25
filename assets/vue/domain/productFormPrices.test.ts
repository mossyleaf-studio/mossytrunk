import { describe, expect, it } from 'vitest';
import { toCents } from './cents.ts';
import { channelPriceOf, channelPricesWith, formPriceRows, pricePayload, type PriceContext, type PricedForm } from './productFormPrices.ts';

const channels = [{ id: 'main', main: true }, { id: 'stand', main: false }, { id: 'shop', main: false }];
const format = (name: string, price: number, channelPrices = {}) => ({ name, price: toCents(price), channelPrices });

function context({ form = {}, ...rest }: Partial<Omit<PriceContext, 'form'>> & { form?: Partial<PricedForm> } = {}): PriceContext {
    return {
        form: { kind: 'article', sellingPrice: undefined, formatPrices: {}, variants: [], channelPrices: {}, ...form },
        product: null,
        category: null,
        formats: [],
        channels,
        ...rest,
    };
}

const category = { usualPrices: { '': toCents(3), A5: toCents(5) } };
const priceOfFormat = (options: Parameters<typeof context>[0]) => pricePayload(context({ formats: ['A5'], ...options, form: { variants: ['a5 · Bleu'], ...options?.form } })).formatPrices['A5'];

describe('price without format', () => {
    it('is the typed one, else the usual price of the category, else none', () => {
        expect(pricePayload(context({ category, form: { sellingPrice: toCents(7) } })).sellingPrice).toBe(700);
        expect(pricePayload(context({ category })).sellingPrice).toBe(300);
        expect(pricePayload(context({ category, form: { sellingPrice: null } })).sellingPrice).toBeNull();
        expect(pricePayload(context()).sellingPrice).toBeNull();
    });
});

describe('price of a format', () => {
    const product = { sellingPrice: toCents(2), formats: [format('a5', 9)] };

    it('is the typed one, a cleared field staying empty', () => {
        expect(priceOfFormat({ product, category, form: { formatPrices: { A5: toCents(8) } } })).toBe(800);
        expect(priceOfFormat({ product, category, form: { formatPrices: { A5: null } } })).toBeNull();
    });

    it('falls back on the held price, the usual one, the price without format, then the one of the product', () => {
        expect(priceOfFormat({ product, category })).toBe(900);
        expect(priceOfFormat({ product: { ...product, formats: [] }, category })).toBe(500);
        expect(priceOfFormat({ product, category: null, form: { sellingPrice: toCents(4) } })).toBe(900);
        expect(priceOfFormat({ product: { ...product, formats: [] }, category: null, form: { sellingPrice: toCents(4) } })).toBe(400);
        expect(priceOfFormat({ product: { ...product, formats: [] } })).toBe(200);
        expect(priceOfFormat({})).toBeNull();
    });
});

describe('channel prices', () => {
    it('are carried over when a product gets its first format', () => {
        const held = context({ product: { sellingPrice: toCents(3), formats: [] }, form: { variants: ['A5'], channelPrices: { '': { stand: toCents(7) } } }, formats: ['A5'] });
        expect(channelPriceOf(held, 'A5', 'stand')).toBe(700);
    });

    it('are taken from the cheapest format when the last one goes', () => {
        const held = context({
            product: { sellingPrice: toCents(3), formats: [format('A4', 5), format('A5', 3)] },
            form: { channelPrices: { A4: { stand: toCents(9) }, A5: { stand: toCents(4) } } },
        });
        expect(channelPriceOf(held, '', 'stand')).toBe(400);
    });

    it('keep the other channels of the format when one is typed', () => {
        const held = context({ form: { channelPrices: { A5: { stand: toCents(7), shop: toCents(8) } } } });
        expect(channelPricesWith(held, 'A5', 'stand', toCents(6))).toEqual({ stand: 600, shop: 800 });
    });
});

describe('supply', () => {
    it('has no price of any sort', () => {
        const supply = context({ category, formats: ['A5'], form: { kind: 'supply', variants: ['A5'] } });
        expect(pricePayload(supply)).toEqual({ sellingPrice: null, formatPrices: {}, channelPrices: [] });
        expect(formPriceRows(supply)).toEqual([]);
    });
});

describe('price payload', () => {
    it('has no selling price with a format, and one channel price per row and secondary channel, in order', () => {
        const held = context({ category, formats: ['A5', 'A4'], form: { variants: ['A5', 'A4'], sellingPrice: toCents(1) } });
        const payload = pricePayload(held);

        expect(payload.sellingPrice).toBeNull();
        expect(payload.channelPrices.map((entry) => [entry.format, entry.channelId])).toEqual([['A5', 'stand'], ['A5', 'shop'], ['A4', 'stand'], ['A4', 'shop']]);
        expect(formPriceRows(held).map((row) => row.first)).toEqual([0, 2]);
    });
});
