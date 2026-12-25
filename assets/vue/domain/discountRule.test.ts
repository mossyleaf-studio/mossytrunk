import { describe, expect, it } from 'vitest';
import type { DiscountRule } from './discountRule.ts';
import { currentRulesOf, manualRulesOn, pastRulesOf } from './discountRule.ts';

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
