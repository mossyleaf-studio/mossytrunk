import { describe, expect, it } from 'vitest';
import type { SupplierOrderForm } from './supplierOrderPayload.ts';
import { moveLines } from './supplierOrderGroups.ts';
import { toPayload } from './supplierOrderPayload.ts';
import { fromCents, toCents } from './cents.ts';

const cents = (value: number) => toCents(fromCents(value));

const form = (overrides: Partial<SupplierOrderForm> = {}): SupplierOrderForm => ({
    supplierId: 's1',
    orderedOn: '2026-01-02',
    receivedOn: '2026-01-09',
    supplierReference: '  REF-1 ',
    lines: [{ productId: 'p1', variant: 'M', label: 'Shirt', quantity: 3, totalPrice: cents(900), received: 2, group: null }],
    groups: [],
    discount: null,
    deliveryFees: null,
    currency: 'EUR',
    exchangeRate: 0.9,
    ...overrides,
});

describe('toPayload', () => {
    it('maps an ordered form, dropping received data', () => {
        expect(toPayload(form(), { received: false, discount: 50 })).toEqual({
            supplierId: 's1',
            orderedOn: '2026-01-02',
            receivedOn: null,
            supplierReference: 'REF-1',
            lines: [{ productId: 'p1', variant: 'M', quantity: 3, totalPrice: cents(900), received: null, group: null }],
            discount: 50,
            deliveryFees: 0,
            currency: 'EUR',
            exchangeRate: 1,
        });
    });

    it('keeps received quantities and date on a received order', () => {
        const payload = toPayload(form(), { received: true, discount: 0 });
        expect(payload.receivedOn).toBe('2026-01-09');
        expect(payload.lines[0]?.received).toBe(2);
    });

    it('sends null for a received line left blank', () => {
        const blank = form({ lines: [{ productId: 'p1', variant: null, label: 'Shirt', quantity: null, totalPrice: null, received: null, group: null }] });
        expect(toPayload(blank, { received: true, discount: 0 }).lines[0]).toEqual({ productId: 'p1', variant: null, quantity: 0, totalPrice: cents(0), received: null, group: null });
    });

    it('sends the exchange rate in dollars and an empty reference as null', () => {
        const payload = toPayload(form({ currency: 'USD', supplierReference: ' ' }), { received: false, discount: 0 });
        expect(payload.exchangeRate).toBe(0.9);
        expect(payload.supplierReference).toBeNull();
    });

    it('sends the computed price of each line and the key of its group, in display order', () => {
        const grouped = form({
            lines: [
                { productId: 'c', variant: null, label: 'C', quantity: 1, totalPrice: cents(70), received: null, group: null },
                { productId: 'a', variant: null, label: 'A', quantity: 10, totalPrice: null, received: null, group: 'g' },
                { productId: 'b', variant: null, label: 'B', quantity: 5, totalPrice: cents(500), received: null, group: 'g' },
            ],
            groups: [{ id: 'g', price: cents(2500) }],
        });
        moveLines(grouped, [1, 2], 'g');
        expect(toPayload(grouped, { received: false, discount: 0 }).lines.map(({ totalPrice, group }) => [totalPrice, group])).toEqual([[2000, 'g'], [500, 'g'], [70, null]]);
    });
});
