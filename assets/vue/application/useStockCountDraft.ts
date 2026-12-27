import { onBeforeUnmount, watch } from 'vue';
import { isFields } from '../infrastructure/payloadGuards.ts';
import { readStored, writeStored } from '../infrastructure/storage.ts';

const DRAFT_DELAY = 300;
const DRAFT_VERSION = 1;
const DRAFT_LIFETIME = 7 * 24 * 3600 * 1000;

type Counts = Record<string, number | null | undefined>;

interface Draft {
    version: number;
    savedAt: number;
    counts: Counts;
}

export function useStockCountDraft(eventId: string, counts: Counts) {
    const key = `mossytrunk.stock-count-draft.${eventId}`;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let pending = readStored<Draft | null>('localStorage', key, null, (value): value is Draft => isFields(value));

    function cancelSave() {
        if (timer !== null) clearTimeout(timer);
        timer = null;
    }

    function save() {
        cancelSave();
        writeStored('localStorage', key, { version: DRAFT_VERSION, savedAt: Date.now(), counts: { ...counts } });
    }

    watch(counts, () => {
        cancelSave();
        timer = setTimeout(save, DRAFT_DELAY);
    }, { deep: true });

    onBeforeUnmount(() => {
        if (timer !== null) save();
    });

    function forget() {
        cancelSave();
        pending = null;
        writeStored('localStorage', key, null);
    }

    function restore(lastCheckedAt: string | null = null) {
        const draft = pending;
        pending = null;
        if (draft === null) return;
        const checkedAt = lastCheckedAt === null ? 0 : Date.parse(lastCheckedAt);
        const stale = draft.version !== DRAFT_VERSION || !(Date.now() - draft.savedAt < DRAFT_LIFETIME) || draft.savedAt <= checkedAt;
        if (!stale) Object.assign(counts, { ...draft.counts, ...counts });
        else if (Object.keys(counts).length === 0) forget();
    }

    return { restore, forget };
}
