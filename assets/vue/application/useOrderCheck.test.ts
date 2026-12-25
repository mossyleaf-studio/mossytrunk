import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { OrderCheckItem } from '../domain/order.ts';
import { useOrderCheck } from './useOrderCheck.ts';
import { present } from '../domain/present.ts';

const api = vi.hoisted(() => ({ put: vi.fn(), del: vi.fn(), load: vi.fn() }));
const toast = vi.hoisted(() => ({ attempt: vi.fn((action: () => Promise<unknown>) => action().then(() => true, () => false)) }));

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => api }));
vi.mock('./useToast.ts', () => ({ useToast: () => toast }));

const order = (id: string, checked = false) => ({ id, checked }) as OrderCheckItem;
const build = (...orders: OrderCheckItem[]) => {
    const check = useOrderCheck('event');
    check.orders.value = orders;
    return check;
};
const ticked = (check: ReturnType<typeof useOrderCheck>) => check.orders.value.map((item) => item.checked);

beforeEach(() => {
    api.put.mockReset().mockResolvedValue(undefined);
    api.del.mockReset().mockResolvedValue(undefined);
});

describe('useOrderCheck', () => {
    it('ticks at once, ignores a second click during the save and lets another order be ticked', async () => {
        const check = build(order('a'), order('b'));
        const first = check.toggle(present(check.orders.value[0]));
        expect(ticked(check)).toEqual([true, false]);
        expect(check.progress.value.checked).toBe(1);

        await check.toggle(present(check.orders.value[0]));
        const other = check.toggle(present(check.orders.value[1]));
        await Promise.all([first, other]);

        expect(api.put.mock.calls).toEqual([['/api/orders/a/check'], ['/api/orders/b/check']]);
        expect(ticked(check)).toEqual([true, true]);
        expect(check.saving.value.size).toBe(0);
    });

    it('undoes only the tick that was refused', async () => {
        api.put.mockRejectedValueOnce(new Error('refused'));
        const check = build(order('a'), order('b'));

        await Promise.all([check.toggle(present(check.orders.value[0])), check.toggle(present(check.orders.value[1]))]);

        expect(ticked(check)).toEqual([false, true]);
    });

    it('unticks', async () => {
        const check = build(order('a', true));

        await check.toggle(present(check.orders.value[0]));

        expect(api.del).toHaveBeenCalledWith('/api/orders/a/check');
        expect(ticked(check)).toEqual([false]);
    });
});
