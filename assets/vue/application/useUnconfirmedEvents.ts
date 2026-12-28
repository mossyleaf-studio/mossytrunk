import { computed, ref } from 'vue';
import { localDay } from '../domain/days.ts';
import { sortUnconfirmed, type UnconfirmedEvent } from '../domain/eventApplication.ts';
import { loadUnconfirmedEvents } from '../infrastructure/api/events.ts';

export function useUnconfirmedEvents() {
    const events = ref<UnconfirmedEvent[]>([]);
    const loadError = ref<Error | null>(null);
    const loaded = ref(false);
    const load = async () => {
        await loadUnconfirmedEvents(events, loadError);
        loaded.value ||= loadError.value === null;
    };
    const unconfirmed = computed(() => sortUnconfirmed(events.value, localDay()));

    return { unconfirmed, loaded, loadError, load };
}
