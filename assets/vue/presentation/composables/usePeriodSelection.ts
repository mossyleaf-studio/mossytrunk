import { computed, ref, type Ref } from 'vue';
import { defaultPeriod, otherPendingPeriods, type UrssafOverview } from '../../domain/accounting.ts';

export function usePeriodSelection(overview: Ref<UrssafOverview | null>) {
    const selectedKey = ref<string | null>(null);
    const selected = computed(() => {
        const loaded = overview.value;
        if (!loaded) return null;
        return [...loaded.pending, ...loaded.periods].find((period) => period.key === selectedKey.value) ?? defaultPeriod(loaded);
    });
    const otherPending = computed(() => otherPendingPeriods(overview.value?.pending ?? [], selected.value?.key));
    const select = (key: string) => { selectedKey.value = key; };
    const clear = () => { selectedKey.value = null; };

    return { selected, otherPending, select, clear };
}
