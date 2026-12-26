import { computed, ref, watch, type Ref, type WatchSource } from 'vue';
import { t } from '../i18n/index.ts';
import type { SalesChannel } from '../domain/channel.ts';
import { sumChecked, type Totalled } from '../domain/orderTotals.ts';
import { suppliesTarget } from '../domain/supplies.ts';
import type { ListChange, useListChange } from './useListChange.ts';

type OnChecked<Result> = (ids: string[]) => Promise<Result>;

interface Options {
    orders: Ref<Totalled[]>;
    visible: Ref<{ id: string }[]>;
    channels: Ref<SalesChannel[]>;
    clearOn: WatchSource[];
    run: <Result>(action: () => Promise<Result>, message: (result: Result) => string) => Promise<boolean>;
    removeSelected: OnChecked<{ deleted: number }>;
    recomputeCharges: OnChecked<{ updated: number }>;
    listChange: ReturnType<typeof useListChange>;
}

export function useOrderSelection({ orders, visible, channels, clearOn, run, removeSelected, recomputeCharges, listChange }: Options) {
    const checkedIds = ref<string[]>([]);
    const supplies = computed(() => suppliesTarget(orders.value, checkedIds.value, channels.value));
    const checkedChannel = computed(() => supplies.value.channel);
    const supplyBlocker = computed(() => supplies.value.blocker);

    const checkedTotals = computed(() => sumChecked(orders.value, checkedIds.value));

    const hiddenCount = computed(() => {
        const listed = new Set(visible.value.map((order) => order.id));
        return checkedIds.value.filter((id) => !listed.has(id)).length;
    });

    const clear = () => { checkedIds.value = []; };
    async function runOnChecked<Result>(action: OnChecked<Result>, message: (result: Result) => string, changeOf: (ids: string[]) => ListChange | null = () => null) {
        const ids = checkedIds.value;
        const done = await run(async () => {
            const result = await action(ids);
            listChange.started(changeOf(ids));
            return result;
        }, message);
        if (done) {
            clear();
            listChange.ended();
        }
    }

    watch(clearOn, clear);

    return {
        checkedIds,
        checkedChannel,
        checkedTotals,
        hiddenCount,
        supplyBlocker,
        clear,
        deleteChecked: () => runOnChecked(removeSelected, ({ deleted }) => t('orders.selection.deleted', deleted), (ids) => ({ removed: ids })),
        recomputeChecked: () => runOnChecked(recomputeCharges, ({ updated }) => t('orders.selection.recomputed', updated)),
    };
}
