import { computed, ref } from 'vue';
import { sortUnconfirmed, type UnconfirmedEvent } from '../domain/eventApplication.ts';
import { loadUnconfirmedEvents } from '../infrastructure/api/events.ts';

export function useUnconfirmedEvents() {
    const events = ref<UnconfirmedEvent[]>([]);
    const loadError = ref<Error | null>(null);
    const load = () => loadUnconfirmedEvents(events, loadError);
    const unconfirmed = computed(() => sortUnconfirmed(events.value));

    return { unconfirmed, loadError, load };
}
