import { ref, shallowRef } from 'vue';

export interface ListChange { added?: string; removed?: string[] }

export function useListChange() {
    const settling = ref(false);
    const change = shallowRef<ListChange | null>(null);
    const started = (next: ListChange | null) => {
        settling.value = true;
        change.value = next;
    };
    const ended = () => {
        settling.value = false;
        change.value = null;
    };
    const added = async (id: string, reload: () => Promise<unknown>) => {
        change.value = { added: id };
        await reload();
        change.value = null;
    };

    return { settling, change, started, ended, added };
}
