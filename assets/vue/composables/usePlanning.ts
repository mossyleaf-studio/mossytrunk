import { ref, type Ref } from 'vue';
import type { AgendaGroup, AgendaItem, CommissionItem, DesignRelease, Planning, Release, ReleaseOwner, Restock, RestockItem, StepItem } from '../domain/planning.ts';
import { useApi } from '../infrastructure/useApi.ts';
import { useMutation } from '../application/useMutation.ts';
import { useSaved } from '../application/useSaved.ts';
import { useToast } from '../application/useToast.ts';
import { t } from '../i18n/index.js';

type Payload = Record<string, unknown>;
type Reload = () => Promise<unknown> | unknown;

export type AgendaEntry = (StepItem & { event: { id: string; name: string } | null }) | RestockItem | CommissionItem;

export const releaseOf = (planning: Planning | null, kind: ReleaseOwner['kind'], id: string) => planning?.releases.find((release) => release.owner.kind === kind && release.owner.id === id) ?? null;

export function dueOf(item: AgendaItem): string {
    if (item.kind === 'restock') return item.orderBy;
    return item.state === 'upcoming' ? item.start : item.end;
}

export const pending = <T extends { state: string }>(items: T[]): T[] => items.filter((item) => item.state !== 'done');

export const itemKey = (item: AgendaItem): string => (item.kind === 'step' ? `${item.release.id}-${item.label}` : item.id);

export function agendaOf(planning: Planning, group: AgendaGroup): AgendaEntry[] {
    const events = new Map(planning.releases.map((release) => [release.id, release.event]));
    return planning[group].map((item): AgendaEntry => (item.kind === 'step' ? { ...item, event: events.get(item.release.id) ?? null } : item));
}

export function usePlanning() {
    const api = useApi();
    const planning = ref<Planning | null>(null);
    const loadError = ref<Error | null>(null);
    const tick = (id: string, step: string, done: boolean) => api.put(`/api/releases/${id}/steps`, { step, done });
    const tickRestock = (id: string, ordered: boolean) => api.put(`/api/restocks/${id}/ordered`, { ordered });

    return {
        planning,
        loadError,
        load: () => api.load('/api/planning', planning, loadError),
        plan: (owner: Pick<ReleaseOwner, 'kind' | 'id'>, payload: Payload) => api.post(`/api/${owner.kind === 'collection' ? 'design-collections' : 'designs'}/${owner.id}/release`, payload),
        replan: (id: string, payload: Payload) => api.put(`/api/releases/${id}`, payload),
        cancel: (id: string) => api.del(`/api/releases/${id}`),
        tick,
        tickRestock,
        tickItem: (item: AgendaItem, done: boolean) => {
            if (item.kind === 'commission') return api.put(`/api/commissions/${item.id}/work/done`, { done });
            return item.kind === 'restock' ? tickRestock(item.id, done) : tick(item.release.id, item.label, done);
        },
        planRestock: (payload: Payload) => api.post('/api/restocks', payload),
        reviseRestock: (id: string, payload: Payload) => api.put(`/api/restocks/${id}`, payload),
        cancelRestock: (id: string) => api.del(`/api/restocks/${id}`),
    };
}

export function useReleaseActions({ reload, busy }: { reload: Reload; busy?: Ref<boolean> }) {
    const toast = useToast();
    const { cancel, tick, tickItem } = usePlanning();

    const saved = useSaved({ reload });
    const { run, busy: saving } = useMutation({ reload, busy });
    const { run: hold } = useMutation({ busy: saving });
    const tickThenReload = (write: () => Promise<unknown>) => hold(async () => {
        await toast.attempt(write);
        await reload();
    });

    return {
        saved: (name: string, planned: boolean) => saved(t(planned ? 'planning.toast.planned' : 'planning.toast.replanned', { name })),
        cancelled: (name: string, release: Pick<Release, 'id'>) => run(() => cancel(release.id), t('planning.toast.cancelled', { name })),
        ticked: (release: Pick<Release, 'id'>, step: string, done: boolean) => tickThenReload(() => tick(release.id, step, done)),
        tickedItem: (item: AgendaItem, done: boolean) => tickThenReload(() => tickItem(item, done)),
    };
}

export function useTarget(source?: { event: { id: string } | null; day: string } | null) {
    const moment = ref(source?.event ? 'event' : 'day');
    const day = ref(source && !source.event ? source.day : '');
    const eventId = ref(source?.event?.id ?? '');
    const payload = () => ({
        day: moment.value === 'day' ? day.value || null : null,
        eventId: moment.value === 'event' ? eventId.value || null : null,
    });

    return { moment, day, eventId, payload };
}

export const orderRestockUrl = (restock: Pick<Restock, 'id' | 'supplier'>) => `/supplier-orders?restock=${restock.id}&supplier=${restock.supplier.id}`;

export const ownerUrl = (owner: Pick<ReleaseOwner, 'kind' | 'id'>) => (owner.kind === 'collection' ? `/designs?collection=${owner.id}` : `/designs/${owner.id}`);

export function useDesignRelease(designId: string) {
    const api = useApi();
    const designRelease = ref<DesignRelease | null>(null);
    const loadError = ref<Error | null>(null);

    return { designRelease, loadError, load: () => api.load(`/api/designs/${designId}/release`, designRelease, loadError) };
}
