import { ref, watch, type Ref, type WatchSource } from 'vue';
import { t } from '../i18n/index.js';
import { useCheckedChannel } from './useOrders.js';

type OnChecked<Result> = (ids: string[]) => Promise<Result>;

interface Options {
    orders: Ref<unknown[]>;
    channels: Ref<unknown[]>;
    clearOn: WatchSource[];
    run: <Result>(action: () => Promise<Result>, message: (result: Result) => string) => Promise<boolean>;
    removeSelected: OnChecked<{ deleted: number }>;
    recomputeCharges: OnChecked<{ updated: number }>;
}

export function useOrderSelection({ orders, channels, clearOn, run, removeSelected, recomputeCharges }: Options) {
    const checkedIds = ref<string[]>([]);
    const { channel: checkedChannel, supplyBlocker } = useCheckedChannel(orders, checkedIds, channels);

    const clear = () => { checkedIds.value = []; };
    async function runOnChecked<Result>(action: OnChecked<Result>, message: (result: Result) => string) {
        if (await run(() => action(checkedIds.value), message)) clear();
    }

    watch(clearOn, clear);

    return {
        checkedIds,
        checkedChannel,
        supplyBlocker,
        clear,
        deleteChecked: () => runOnChecked(removeSelected, ({ deleted }) => t('orders.selection.deleted', deleted)),
        recomputeChecked: () => runOnChecked(recomputeCharges, ({ updated }) => t('orders.selection.recomputed', updated)),
    };
}
