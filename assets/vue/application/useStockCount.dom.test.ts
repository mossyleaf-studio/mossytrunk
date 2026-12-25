import { createApp } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../infrastructure/http.ts';
import { useStockCount } from './useStockCount.ts';
import { useToast } from './useToast.ts';

const api = vi.hoisted(() => ({
    loadStockSheet: async (_: string, sheet: { value: unknown }) => {
        sheet.value = ['a', 'b'].map((productId) => ({ productId, variant: null, label: productId, categoryName: null, onHand: 1, soldAtEvent: 0, supply: false }));
    },
    loadStockChecks: async () => {},
    takeStockCheck: vi.fn(),
    dismissDiscrepancy: vi.fn(),
}));
const leaveAfterSave = vi.hoisted(() => vi.fn());

vi.mock('../infrastructure/api/stock.ts', () => api);
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));
vi.mock('./useNavigation.ts', () => ({ leaveAfterSave }));
vi.mock('../infrastructure/useSession.ts', () => ({ useSession: () => ({ workspace: 'Atelier' }) }));
vi.stubGlobal('localStorage', { getItem: () => null, setItem: () => {}, removeItem: () => {} });

async function counting() {
    let count!: ReturnType<typeof useStockCount>;
    createApp({
        setup() {
            count = useStockCount('e1');
            return () => null;
        },
    }).mount(document.createElement('div'));
    await count.load();
    count.updateCount('b|', 0);
    return count;
}

const messages = () => useToast().toasts.map((toast) => toast.message);

beforeEach(() => {
    useToast().toasts.splice(0);
    api.takeStockCheck.mockReset().mockResolvedValue(undefined);
});

describe('saving an inventory', () => {
    it('marks the refused line, names it, and clears the mark at the next save', async () => {
        const count = await counting();
        api.takeStockCheck.mockRejectedValueOnce(new ApiError('refused', 422, [{ propertyPath: 'items[0].counted', title: 'Too big.' }]));

        await count.save();

        expect(count.lineErrors.value).toEqual({ 'b|': 'Too big.' });
        expect(messages()).toEqual(['stock.check.refusedLine']);
        expect(count.counts).toEqual({ 'b|': 0 });
        await count.save();
        expect(count.lineErrors.value).toEqual({});
    });

    it('gives the reason of any other failure and marks no line', async () => {
        const count = await counting();
        api.takeStockCheck.mockRejectedValueOnce(new ApiError('offline', 0));

        await count.save();

        expect(count.lineErrors.value).toEqual({ 'b|': undefined });
        expect(messages()).toEqual(['offline']);
        expect(count.saved.value).toBe(false);
    });

    it('sends the counted lines, then leaves for the event', async () => {
        const count = await counting();

        await count.save();

        expect(api.takeStockCheck).toHaveBeenCalledWith('e1', [{ productId: 'b', variant: null, counted: 0 }]);
        expect(count.saved.value).toBe(true);
        expect(leaveAfterSave).toHaveBeenCalledWith('/events/e1');
    });
});
