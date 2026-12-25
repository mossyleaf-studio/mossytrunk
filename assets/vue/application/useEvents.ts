import { computed, ref } from 'vue';
import { pastEvents, upcomingEvents, type EventSummary } from '../domain/event.ts';
import { createEvent, loadEvents } from '../infrastructure/api/events.ts';

export function useEvents() {
    const events = ref<EventSummary[]>([]);
    const loadError = ref<Error | null>(null);
    const loaded = ref(false);
    const load = async () => {
        await loadEvents(events, loadError);
        loaded.value ||= loadError.value === null;
    };
    const upcoming = computed(() => upcomingEvents(events.value));
    const past = computed(() => pastEvents(events.value));

    return { events, loaded, loadError, upcoming, past, load, create: createEvent };
}
