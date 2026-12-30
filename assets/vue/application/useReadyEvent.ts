import { ref, watch } from 'vue';
import { freshEvent } from '../infrastructure/api/events.ts';
import type { EventDetail } from '../domain/event.ts';

export function useReadyEvent(id: () => string) {
    const event = ref<EventDetail | null>(null);
    const loadError = ref<Error | null>(null);

    async function load() {
        const asked = id();
        event.value = null;
        loadError.value = null;
        try {
            const found = await freshEvent(asked);
            if (asked === id()) event.value = found;
        } catch (caught) {
            if (asked === id()) loadError.value = caught as Error;
        }
    }

    watch(id, load, { immediate: true });

    return { event, loadError, load };
}
