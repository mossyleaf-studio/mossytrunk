import { createApp } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../infrastructure/http.ts';
import { useStockCount } from './useStockCount.ts';
import { useToast } from './useToast.ts';

const api = vi.hoisted(() => ({
    loadStockSheet: async (_: string, sheet: { value: unknown }) => {
        sheet.value = ['a', 'b'].map((productId) => ({ productId, variant: null, label: productId, categoryName: null, onHand: 1, soldAtEvent: 0, supply: false }));
    },
    loadStockChecks: vi.fn(),
    takeStockCheck: vi.fn(),
    dismissDiscrepancy: vi.fn(),
}));
const leaveAfterSave = vi.hoisted(() => vi.fn());

vi.mock('../infrastructure/api/stock.ts', () => api);
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));
vi.mock('./useNavigation.ts', () => ({ leaveAfterSave }));
vi.mock('../infrastructure/useSession.ts', () => ({ useSession: () => ({ workspace: 'Atelier' }) }));
const stored = new Map<string, string>();
vi.stubGlobal('localStorage', { getItem: (key: string) => stored.get(key) ?? null, setItem: (key: string, value: string) => stored.set(key, value), removeItem: (key: string) => stored.delete(key) });

function opened() {
    let count!: ReturnType<typeof useStockCount>;
    createApp({
        setup() {
            count = useStockCount('e1');
            return () => null;
        },
    }).mount(document.createElement('div'));
    return count;
}

async function counting() {
    const count = opened();
    await count.load();
    count.updateCount('b|', 0);
    return count;
}

const messages = () => useToast().toasts.map((toast) => toast.message);

beforeEach(() => {
    stored.clear();
    api.loadStockChecks.mockReset().mockResolvedValue(undefined);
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

describe('opening an inventory', () => {
    it('shows no line to type in until the draft is back', async () => {
        stored.set('Atelier:mossytrunk.stock-count-draft.e1', JSON.stringify({ version: 1, savedAt: Date.now(), counts: { 'a|': 3 } }));
        let answer = () => {};
        api.loadStockChecks.mockReturnValueOnce(new Promise<void>((resolve) => {
            answer = resolve;
        }));
        const count = opened();

        const loading = count.load();
        await Promise.resolve();
        expect(count.sheet.value).toEqual([]);
        answer();
        await loading;

        expect(count.sheet.value).toHaveLength(2);
        expect(count.counts).toEqual({ 'a|': 3 });
    });

    it('still loads the lines when the past inventories cannot be refreshed', async () => {
        api.loadStockChecks.mockRejectedValueOnce(new Error('offline'));
        const count = opened();

        await expect(count.load()).rejects.toThrow('offline');

        expect(count.sheet.value).toHaveLength(2);
    });
});
