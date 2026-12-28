import { ref } from 'vue';
import type { UnconfirmedEvent } from '../domain/eventApplication.ts';
import { loadCalendarEvents } from '../infrastructure/api/events.ts';

export function useCalendarEvents() {
    const events = ref<UnconfirmedEvent[] | null>(null);
    const loadError = ref<Error | null>(null);
    const load = () => loadCalendarEvents(events, loadError);

    return { events, loadError, load };
}
