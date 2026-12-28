import { computed } from 'vue';
import { useEvents } from './useEvents.ts';
import { useUnconfirmedEvents } from './useUnconfirmedEvents.ts';

export function useTargetEvents() {
    const confirmed = useEvents();
    const other = useUnconfirmedEvents();
    const loadError = computed(() => confirmed.loadError.value ?? other.loadError.value);
    const loaded = computed(() => confirmed.loaded.value && other.loaded.value && !loadError.value);
    const load = () => Promise.all([confirmed.load(), other.load()]);

    return { events: confirmed.events, unconfirmed: other.unconfirmed, loaded, loadError, load };
}
