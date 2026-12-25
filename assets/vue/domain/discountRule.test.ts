import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import type { DiscountRule } from './discountRule.ts';
import { currentRulesOf, manualRulesOn, offeredDiscounts, pastRulesOf } from './discountRule.ts';

const rule = (id: string, overrides: Partial<DiscountRule> = {}): DiscountRule => ({
    id, name: id, status: 'running', manual: true, conditions: [], action: { kind: 'amountOff', value: 100 }, startsOn: null, endsOn: null, ...overrides,
});
const ids = (rules: DiscountRule[]) => rules.map(({ id }) => id);

describe('manualRulesOn', () => {
    const rules = [rule('always'), rule('dated', { startsOn: '2026-03-01', endsOn: '2026-03-31' }), rule('automatic', { manual: false })];

    it('keeps the manual rules valid on the day, first and last day included', () => {
        expect(ids(manualRulesOn(rules, '2026-03-01'))).toEqual(['always', 'dated']);
        expect(ids(manualRulesOn(rules, '2026-03-31'))).toEqual(['always', 'dated']);
        expect(ids(manualRulesOn(rules, '2026-02-28'))).toEqual(['always']);
        expect(ids(manualRulesOn(rules, '2026-04-01'))).toEqual(['always']);
    });
});

describe('offeredDiscounts', () => {
    const rules = [rule('free'), rule('past', { endsOn: '2026-02-28' }), rule('automatic', { manual: false }), rule('chosen'), rule('applied')];
    const discounts = [
        { label: 'chosen', amount: 0 as Cents, ruleId: 'chosen', manual: { kind: 'amountOff', value: 100 } },
        { label: 'applied', amount: 0 as Cents, ruleId: 'applied' },
    ];

    it('offers the manual rules of the day of the order, except those already chosen by hand on it', () => {
        expect(ids(offeredDiscounts(rules, { placedAt: '2026-03-01T10:00:00+01:00', discounts }))).toEqual(['free', 'applied']);
    });
});

describe('current and past rules', () => {
    const rules = [
        rule('old', { status: 'expired', endsOn: '2026-01-31' }),
        rule('soon', { status: 'upcoming' }),
        rule('recent', { status: 'expired', endsOn: '2026-05-31' }),
        rule('now'),
    ];

    it('splits on expiry, past ones most recently ended first, without touching the list', () => {
        expect(ids(currentRulesOf(rules))).toEqual(['soon', 'now']);
        expect(ids(pastRulesOf(rules))).toEqual(['recent', 'old']);
        expect(ids(rules)).toEqual(['old', 'soon', 'recent', 'now']);
    });
});
