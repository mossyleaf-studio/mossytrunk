import { describe, expect, it } from 'vitest';
import { isOrder, isOrderSummaries, isProductChoices, isProductDetail, isProducts, isStockHistory, isSupplierOrder, isSupplierOrders, isCommission } from './payloadGuards.ts';

const summary = { id: 'o1', reference: 'CMD-1', subtotal: 1000, discountTotal: 100, total: 900, profit: 300, unknownCosts: 0, unidentifiedLines: 0 };
const order = {
    id: 'o1',
    reference: 'CMD-1',
    subtotal: 1000,
    discountTotal: 100,
    shipping: 0,
    total: 900,
    costOfGoods: 600,
    margin: 300,
    lines: [{ id: 'l1', quantity: 2, unitPrice: 500, total: 1000, unitCost: 300, cost: 600 }],
    discounts: [{ label: 'x', amount: 100 }],
};
const product = {
    id: 'p1',
    sellingPrice: 500,
    formats: [],
    buyingPrice: 200,
    sales: 0,
    stockUnitCost: 200,
    onHand: 3,
    stock: [{ variant: null, onHand: 3, low: false, negative: false }],
};
const supplierOrder = { id: 's1', reference: 'FOU-1', subtotal: 1000, discount: 0, deliveryFees: 0, total: 1000, totalInEuros: 1000, lines: [{ id: 'l', totalPrice: 1000, landedCost: 1000 }] };
const stockItem = {
    variant: null,
    onHand: 3,
    low: false,
    negative: false,
    remainingValue: 600,
    lots: [{ id: 'l1', receivedAt: '2026-01-01T00:00:00+00:00', origin: 'purchase', sourceId: null, quantity: 3, remaining: 3, totalCost: 600, unitCost: 200 }],
};
const detail = { product, unitsSoldEver: 0, movements: [], priceHistory: [], design: null };

describe('detail payload guards', () => {
    it('checks the detail payloads like the lists', () => {
        expect(isSupplierOrder(supplierOrder)).toBe(true);
        expect(isSupplierOrder({ ...supplierOrder, total: '1000' })).toBe(false);
        expect(isSupplierOrder({ ...supplierOrder, lines: [{ id: 'l', totalPrice: 1000 }] })).toBe(false);
        expect(isProductDetail(detail)).toBe(true);
        expect(isProductDetail({ ...detail, product: { ...product, sellingPrice: '500' } })).toBe(false);
        expect(isProductDetail({ unitsSoldEver: 0 })).toBe(false);
        expect(isProductDetail(null)).toBe(false);
        expect(isStockHistory([stockItem])).toBe(true);
        expect(isStockHistory([{ ...stockItem, onHand: '3' }])).toBe(false);
        expect(isStockHistory([{ ...stockItem, lots: [{ ...stockItem.lots[0], unitCost: 1.5 }] }])).toBe(false);
        expect(isStockHistory({ items: [] })).toBe(false);
    });
});

describe('payload guards', () => {
    it('accepts the payloads the API sends', () => {
        expect(isOrderSummaries([summary])).toBe(true);
        expect(isOrder(order)).toBe(true);
        expect(isProducts([product])).toBe(true);
        expect(isSupplierOrders([supplierOrder])).toBe(true);
    });

    it('refuses a payload that is not the expected shape', () => {
        expect(isOrderSummaries({ orders: [] })).toBe(false);
        expect(isOrder(null)).toBe(false);
        expect(isProducts('nope')).toBe(false);
        expect(isSupplierOrders([null])).toBe(false);
    });

    it('refuses an amount that is not whole cents', () => {
        expect(isOrderSummaries([{ ...summary, total: '900' }])).toBe(false);
        expect(isOrderSummaries([{ ...summary, total: 9.5 }])).toBe(false);
        expect(isOrder({ ...order, margin: undefined })).toBe(false);
        expect(isProducts([{ ...product, sellingPrice: null }])).toBe(false);
        expect(isSupplierOrders([{ ...supplierOrder, total: NaN }])).toBe(false);
    });

    it('checks the lines and stock inside a payload', () => {
        expect(isOrder({ ...order, lines: [{ ...order.lines[0], total: '1000' }] })).toBe(false);
        expect(isOrder({ ...order, lines: 'none' })).toBe(false);
        expect(isProducts([{ ...product, stock: [{ variant: null, onHand: 'many' }] }])).toBe(false);
        expect(isSupplierOrders([{ ...supplierOrder, lines: [{ id: 'l', totalPrice: 1000 }] }])).toBe(false);
    });

    it('wants to know which documents a commission has', () => {
        const commission = { id: 'c', date: '2026-01-01', title: 'Portrait', total: 100, lines: [], documents: ['quote'] };
        expect(isCommission(commission)).toBe(true);
        expect(isCommission({ ...commission, documents: undefined })).toBe(false);
        expect(isCommission({ ...commission, documents: ['receipt'] })).toBe(false);
    });
});

describe('product choices', () => {
    const choice = { id: 'p1', displayName: 'Print', sellingPrice: 500, variants: [], activeVariants: [], formats: [{ price: 500 }], priceHistory: [{ price: 500 }] };

    it('accepts a light product list', () => {
        expect(isProductChoices([choice])).toBe(true);
    });

    it('refuses what is not a product list', () => {
        expect(isProductChoices({ detail: 'nope' })).toBe(false);
        expect(isProductChoices([null])).toBe(false);
        expect(isProductChoices([{ ...choice, displayName: 3 }])).toBe(false);
        expect(isProductChoices([{ ...choice, sellingPrice: '500' }])).toBe(false);
        expect(isProductChoices([{ ...choice, variants: null }])).toBe(false);
        expect(isProductChoices([{ ...choice, activeVariants: 'A4' }])).toBe(false);
        expect(isProductChoices([{ ...choice, formats: [{ price: '1' }] }])).toBe(false);
        expect(isProductChoices([{ ...choice, priceHistory: undefined }])).toBe(false);
    });
});
