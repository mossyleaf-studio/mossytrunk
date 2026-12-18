import { ref } from 'vue';
import { useApi } from './useApi.ts';
import { useMutation } from './useMutation.ts';
import { useSaved } from './useSaved.ts';
import { useToast } from './useToast.ts';
import { t } from '../i18n/index.js';

export const releaseOf = (planning, kind, id) => planning?.releases.find((release) => release.owner.kind === kind && release.owner.id === id) ?? null;

export function dueOf(item) {
    if (item.kind === 'restock') return item.orderBy;
    return item.state === 'upcoming' ? item.start : item.end;
}

export const pending = (items) => items.filter((item) => item.state !== 'done');

export const itemKey = (item) => (item.kind === 'restock' ? item.id : `${item.release.id}-${item.label}`);

export function agendaOf(planning, group) {
    const events = new Map(planning.releases.map((release) => [release.id, release.event]));
    return planning[group].map((item) => (item.kind === 'step' ? { ...item, event: events.get(item.release.id) ?? null } : item));
}

export function nextDeadline(planning) {
    const upcoming = pending([...agendaOf(planning, 'thisWeek'), ...agendaOf(planning, 'later')]).filter((item) => dueOf(item) >= planning.today);
    return upcoming.reduce((next, item) => (next === null || dueOf(item) < dueOf(next) ? item : next), null);
}

export function usePlanning() {
    const api = useApi();
    const planning = ref(null);
    const loadError = ref(null);
    const tick = (id, step, done) => api.put(`/api/releases/${id}/steps`, { step, done });
    const tickRestock = (id, ordered) => api.put(`/api/restocks/${id}/ordered`, { ordered });

    return {
        planning,
        loadError,
        load: () => api.load('/api/planning', planning, loadError),
        plan: (owner, payload) => api.post(`/api/${owner.kind === 'collection' ? 'design-collections' : 'designs'}/${owner.id}/release`, payload),
        replan: (id, payload) => api.put(`/api/releases/${id}`, payload),
        cancel: (id) => api.del(`/api/releases/${id}`),
        tick,
        tickRestock,
        tickItem: (item, done) => (item.kind === 'restock' ? tickRestock(item.id, done) : tick(item.release.id, item.label, done)),
        planRestock: (payload) => api.post('/api/restocks', payload),
        reviseRestock: (id, payload) => api.put(`/api/restocks/${id}`, payload),
        cancelRestock: (id) => api.del(`/api/restocks/${id}`),
    };
}

export function useReleaseActions({ reload }) {
    const toast = useToast();
    const { cancel, tick, tickItem } = usePlanning();

    const saved = useSaved({ reload });
    const { run } = useMutation({ reload });

    return {
        saved: (name, planned) => saved(t(planned ? 'planning.toast.planned' : 'planning.toast.replanned', { name })),
        cancelled: (name, release) => run(() => cancel(release.id), t('planning.toast.cancelled', { name })),
        async ticked(release, step, done) {
            await toast.attempt(() => tick(release.id, step, done));
            await reload();
        },
        async tickedItem(item, done) {
            await toast.attempt(() => tickItem(item, done));
            await reload();
        },
    };
}

export function useTarget(source) {
    const moment = ref(source?.event ? 'event' : 'day');
    const day = ref(source && !source.event ? source.day : '');
    const eventId = ref(source?.event?.id ?? '');
    const payload = () => ({
        day: moment.value === 'day' ? day.value || null : null,
        eventId: moment.value === 'event' ? eventId.value || null : null,
    });

    return { moment, day, eventId, payload };
}

export const orderRestockUrl = (restock) => `/supplier-orders?restock=${restock.id}&supplier=${restock.supplier.id}`;

export const ownerUrl = (owner) => (owner.kind === 'collection' ? `/designs?collection=${owner.id}` : `/designs/${owner.id}`);

export function useDesignRelease(designId) {
    const api = useApi();
    const designRelease = ref(null);
    const loadError = ref(null);

    return { designRelease, loadError, load: () => api.load(`/api/designs/${designId}/release`, designRelease, loadError) };
}
