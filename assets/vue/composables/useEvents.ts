import { computed, ref } from 'vue';
import type { EventReport } from '../domain/eventReport.ts';
import type { EventDetail, EventSummary, SalesTarget } from '../domain/event.ts';
import type { EventPreparation } from '../domain/planning.ts';
import { firstError } from '../application/loadErrors.ts';
import { useApi } from '../infrastructure/useApi.ts';

type Payload = Record<string, unknown>;

export function useEvents() {
    const api = useApi();
    const events = ref<EventSummary[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/events', events, loadError);
    }

    const create = (payload: Payload) => api.post('/api/events', payload);

    const upcoming = computed(() => events.value
        .filter((event) => event.timing !== 'past')
        .sort((a, b) => a.startDate.localeCompare(b.startDate)));
    const past = computed(() => events.value
        .filter((event) => event.timing === 'past')
        .sort((a, b) => b.startDate.localeCompare(a.startDate)));

    return { events, loadError, upcoming, past, load, create };
}

export function useEvent(eventId: string) {
    const api = useApi();
    const event = ref<EventDetail | null>(null);
    const report = ref<EventReport | null>(null);
    const target = ref<SalesTarget | null>(null);
    const preparation = ref<EventPreparation | null>(null);
    const errors = { event: ref<Error | null>(null), report: ref<Error | null>(null), target: ref<Error | null>(null), preparation: ref<Error | null>(null) };
    const loadError = firstError(...Object.values(errors));

    async function loadPreparation() {
        if (event.value && event.value.timing !== 'past') await api.load(`/api/events/${eventId}/preparation`, preparation, errors.preparation);
    }

    async function load() {
        await Promise.all([
            api.load(`/api/events/${eventId}`, event, errors.event).then(loadPreparation),
            api.load(`/api/events/${eventId}/report`, report, errors.report),
            api.load(`/api/events/${eventId}/target`, target, errors.target),
        ]);
    }

    const update = (payload: Payload) => api.put(`/api/events/${eventId}`, payload);
    const addExpense = (payload: Payload) => api.post(`/api/events/${eventId}/expenses`, payload);
    const reviseExpense = (expenseId: string, payload: Payload) => api.put(`/api/events/${eventId}/expenses/${expenseId}`, payload);
    const removeExpense = (expenseId: string) => api.del(`/api/events/${eventId}/expenses/${expenseId}`);

    const receiveDonation = (payload: Payload) => api.post(`/api/events/${eventId}/donations`, payload);
    const removeDonation = (donationId: string) => api.del(`/api/events/${eventId}/donations/${donationId}`);

    return { event, report, target, preparation, loadError, load, update, addExpense, reviseExpense, removeExpense, receiveDonation, removeDonation };
}
