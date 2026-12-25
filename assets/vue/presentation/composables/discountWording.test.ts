import { describe, expect, it, vi } from 'vitest';

vi.mock('../../i18n/index.js', () => ({ t: (key: string) => key }));
vi.mock('../../i18n/useMoney.ts', () => ({ formatCents: String, formatSignedCents: String, formatPercent: String }));

const { describeRule, targetColor, targetLabel } = await import('./discountWording.ts');

const target = (kind: 'category' | 'product', id: string, extra = {}) => ({ kind, id, variant: '', collectionId: '', ...extra });
const categories = [
    { id: 't1', name: 'Print', color: '#123456', archived: false, variants: ['A3', 'A4'], archivedVariants: ['A4'] },
    { id: 't2', name: 'Sticker', color: '#abcdef', archived: false, variants: [], archivedVariants: [] },
];
const products = [
    { id: 'p1', displayName: 'Print Renard', categoryId: 't1', collectionId: 'c1', collectionName: 'Eevee', activeVariants: ['S', 'M'] },
    { id: 'p2', displayName: 'Sticker Mousse', categoryId: 't2', collectionId: null, collectionName: null, activeVariants: [] },
] as never[];

describe('targetLabel', () => {
    it('writes name, collection and variant', () => {
        expect(targetLabel(target('category', 't1', { collectionId: 'c1', variant: 'A3' }), categories, products)).toBe('Print · Eevee · A3');
        expect(targetLabel(target('product', 'p1', { variant: 'M' }), categories, products)).toBe('Print Renard · M');
    });

    it('falls back to the name the API returned', () => {
        expect(targetLabel(target('product', 'gone', { name: 'Ancien', collectionId: 'c9', collectionName: 'Vieille' }), categories, products)).toBe('Ancien · Vieille');
    });
});

describe('targetColor', () => {
    it('is the category colour, also for a product', () => {
        expect(targetColor(target('category', 't2'), categories, products)).toBe('#abcdef');
        expect(targetColor(target('product', 'p1'), categories, products)).toBe('#123456');
        expect(targetColor(target('product', 'gone'), categories, products)).toBeNull();
    });
});

describe('describeRule', () => {
    const action = { kind: 'fixedPrice', value: 1500 };

    it('joins conditions with and, targets with or', () => {
        const conditions = [
            { quantity: 2, targets: [target('category', 't1'), target('product', 'p1')] },
            { quantity: 1, targets: [target('category', 't2')] },
        ];
        expect(describeRule({ manual: false, conditions, action }, categories, products)).toBe('2 Print discounts.list.or Print Renard discounts.form.and 1 Sticker → discounts.action.fixedPrice');
    });

    it('is empty while a condition has no target or no quantity, or the action no value', () => {
        expect(describeRule({ manual: false, conditions: [{ quantity: 1, targets: [] }], action }, categories, products)).toBeNull();
        expect(describeRule({ manual: false, conditions: [{ quantity: 0, targets: [target('category', 't1')] }], action }, categories, products)).toBeNull();
        expect(describeRule({ manual: true, conditions: [], action: { kind: 'percentOff', value: 0 } }, categories, products)).toBeNull();
    });

    it('covers the whole order for a manual rule', () => {
        expect(describeRule({ manual: true, conditions: [], action: { kind: 'amountOff', value: 200 } }, categories, products)).toMatch(/^discounts\.form\.wholeOrder → /);
    });
});
