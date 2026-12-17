import { onBeforeUnmount, watch } from 'vue';
import { readStored, writeStored } from './storage.js';

const DRAFT_DELAY = 300;

export function useStockCountDraft(eventId, counts) {
    const key = `mossytrunk.stock-count-draft.${eventId}`;
    let timer = null;

    function cancelSave() {
        clearTimeout(timer);
        timer = null;
    }

    function save() {
        cancelSave();
        writeStored('localStorage', key, { ...counts });
    }

    watch(counts, () => {
        cancelSave();
        timer = setTimeout(save, DRAFT_DELAY);
    }, { deep: true });

    onBeforeUnmount(() => {
        if (timer !== null) save();
    });

    return {
        restore: () => Object.assign(counts, readStored('localStorage', key, {})),
        forget() {
            cancelSave();
            writeStored('localStorage', key, null);
        },
    };
}
