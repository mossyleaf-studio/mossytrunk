import { describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';
import { useListChange } from './useListChange.ts';
import { useOrderSelection } from './useOrderSelection.ts';

vi.mock('../i18n/index.ts', () => ({ t: (key: string) => key }));

const order = (id: string, total: number) => ({ id, total, profit: total / 2, refundedAt: null, channelId: null });

function build() {
    const orders = ref([order('a', 100), order('b', 200), order('c', 400)]);
    const visible = ref(orders.value);
    const eventFilter = ref('');
    const search = ref('');
    const run = vi.fn(async (action: () => Promise<unknown>) => { await action(); return true; });
    const removeSelected = vi.fn(async () => ({ deleted: 1 }));
    const selection = useOrderSelection({
        orders,
        visible,
        channels: ref([]),
        clearOn: [eventFilter],
        run,
        removeSelected,
        recomputeCharges: vi.fn(async () => ({ updated: 0 })),
        listChange: useListChange(),
    });
    return { ...selection, visible, eventFilter, search, orders, removeSelected };
}

describe('useOrderSelection', () => {
    it('keeps the ticked orders when the list narrows, and counts the hidden ones', () => {
        const selection = build();
        selection.checkedIds.value = ['a', 'b'];
        selection.visible.value = selection.orders.value.filter((item) => item.id === 'a');

        expect(selection.checkedIds.value).toEqual(['a', 'b']);
        expect(selection.hiddenCount.value).toBe(1);
        expect(selection.checkedTotals.value.total).toBe(300);
    });

    it('has no hidden order while every ticked one is listed', () => {
        const selection = build();
        selection.checkedIds.value = ['a', 'c'];

        expect(selection.hiddenCount.value).toBe(0);
    });

    it('clears the selection when the event filter changes', async () => {
        const selection = build();
        selection.checkedIds.value = ['a'];
        selection.eventFilter.value = 'event';
        await nextTick();

        expect(selection.checkedIds.value).toEqual([]);
    });

    it('deletes the hidden ticked orders too, then clears', async () => {
        const selection = build();
        selection.checkedIds.value = ['a', 'b'];
        selection.visible.value = [];
        await selection.deleteChecked();

        expect(selection.removeSelected).toHaveBeenCalledWith(['a', 'b']);
        expect(selection.checkedIds.value).toEqual([]);
    });
});
