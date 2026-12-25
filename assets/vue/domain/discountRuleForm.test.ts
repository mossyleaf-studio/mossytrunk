import { describe, expect, it } from 'vitest';
import type { DiscountRule } from './discountRule.ts';
import { emptyCondition, emptyForm, fromRule, toPayload } from './discountRuleForm.ts';

const rule: DiscountRule = {
    id: 'r', name: 'Lot', status: 'running', manual: false,
    conditions: [{ quantity: 2, targets: [{ kind: 'category', id: 't', name: 'Print', variant: null, collectionId: null, collectionName: null }] }],
    action: { kind: 'percentOff', value: 1250 }, startsOn: null, endsOn: '2026-03-01',
};

describe('fromRule', () => {
    it('fills the form, a percentage in percent and missing values empty', () => {
        expect(fromRule(rule)).toMatchObject({
            name: 'Lot', actionKind: 'percentOff', percent: 12.5, amount: null, startsOn: '', endsOn: '2026-03-01',
            conditions: [{ quantity: 2, targets: [{ kind: 'category', id: 't', variant: '', collectionId: '' }] }],
        });
    });

    it('gives a manual rule one empty condition and keeps an amount', () => {
        expect(fromRule({ ...rule, manual: true, conditions: [], action: { kind: 'amountOff', value: 200 } }))
            .toMatchObject({ conditions: [emptyCondition()], amount: 200, percent: null });
    });
});

describe('toPayload', () => {
    it('sends empty values as null and a percentage in basis points', () => {
        expect(toPayload(fromRule(rule))).toEqual({
            name: 'Lot', manual: false,
            conditions: [{ quantity: 2, targets: [{ kind: 'category', id: 't', variant: null, collectionId: null }] }],
            action: { kind: 'percentOff', value: 1250 }, startsOn: null, endsOn: '2026-03-01',
        });
    });

    it('sends an empty quantity and amount as 0', () => {
        const payload = toPayload({ ...emptyForm(), conditions: [{ quantity: null, targets: [] }] });

        expect(payload.conditions).toEqual([{ quantity: 0, targets: [] }]);
        expect(payload.action).toEqual({ kind: 'fixedPrice', value: 0 });
    });

    it('sends no condition for a manual rule', () => {
        expect(toPayload({ ...emptyForm(), manual: true }).conditions).toEqual([]);
    });
});
