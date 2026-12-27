import { describe, expect, it } from 'vitest';
import { toCents } from './cents.ts';
import type { Product, ProductPriceHistoryEntry } from './product.ts';
import { priceRowsOf } from './productPriceRows.ts';

const detail = (product: Partial<Product>, priceHistory: ProductPriceHistoryEntry[] = []) => ({
    product: { kind: 'article', sellingPrice: toCents(5), stockUnitCost: toCents(2), formats: [], channelPrices: {}, ...product },
    priceHistory,
});

const change = (id: string, format: string | null): ProductPriceHistoryEntry => ({ id, format, price: toCents(5), since: '2026-01-01T00:00', sinceDay: '2026-01-01' });

const formats = [{ name: 'A5', price: toCents(6), channelPrices: {} }, { name: 'A4', price: toCents(9), channelPrices: {} }];

describe('priceRowsOf', () => {
    it('has one row with its margin for a product without format', () => {
        expect(priceRowsOf(detail({}))).toEqual([{ format: null, suffix: '', price: 500, margin: 300, history: [] }]);
    });

    it('has one row per format, with its own history whatever the case', () => {
        const history = [change('1', 'a5'), change('2', 'A4'), change('3', null)];
        const rows = priceRowsOf(detail({ formats }, history));

        expect(rows.map((row) => [row.suffix, row.price, row.margin])).toEqual([[' — A5', 600, 400], [' — A4', 900, 700]]);
        expect(rows.map((row) => row.history.map((entry) => entry.id))).toEqual([['1'], ['2']]);
    });

    it('has no margin for a product never bought', () => {
        expect(priceRowsOf(detail({ stockUnitCost: toCents(0) }))[0]?.margin).toBeNull();
    });

    it('has no row for a supply or before the product is loaded', () => {
        expect(priceRowsOf(detail({ kind: 'supply' }))).toEqual([]);
        expect(priceRowsOf(null)).toEqual([]);
    });
});
