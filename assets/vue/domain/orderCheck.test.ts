import { describe, expect, it } from 'vitest';
import { checkProgress, ordersLeft, withChecked } from './orderCheck.ts';

const orders = (...checked: boolean[]) => checked.map((done, index) => ({ id: String(index), checked: done }));

describe('checkProgress', () => {
    it('counts the ticked orders, with a rounded percentage', () => {
        expect(checkProgress(orders(false, false, false))).toEqual({ checked: 0, total: 3, percent: 0, allChecked: false });
        expect(checkProgress(orders(true, true, false))).toEqual({ checked: 2, total: 3, percent: 67, allChecked: false });
        expect(checkProgress(orders(true, true))).toEqual({ checked: 2, total: 2, percent: 100, allChecked: true });
    });

    it('is not all checked without an order', () => {
        expect(checkProgress([])).toEqual({ checked: 0, total: 0, percent: 0, allChecked: false });
    });
});

describe('orders left', () => {
    it('drops the ticked ones only when asked', () => {
        const list = withChecked(orders(false, false), '1', true);

        expect(ordersLeft(list, false)).toEqual(list);
        expect(ordersLeft(list, true)).toEqual([{ id: '0', checked: false }]);
    });
});
