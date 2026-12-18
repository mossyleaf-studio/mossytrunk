import { computed, ref, type Ref } from 'vue';
import type { Design, DesignBoard, Gabarit, Validation } from '../types/design.ts';
import { useApi } from './useApi.ts';

type Payload = Record<string, unknown>;

export function useGabarits() {
    const api = useApi();
    const gabarits = ref<Gabarit[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/gabarits', gabarits, loadError);
    }

    const save = (id: string | null, payload: Payload) => (id ? api.put(`/api/gabarits/${id}`, payload) : api.post('/api/gabarits', payload));

    const remove = (id: string) => api.del(`/api/gabarits/${id}`);

    return { gabarits, loadError, load, save, remove };
}

export function useDesignBoard() {
    const api = useApi();
    const board = ref<DesignBoard | null>(null);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/designs', board, loadError);
    }

    return {
        board,
        loadError,
        load,
        createDesign: (payload: Payload) => api.post('/api/designs', payload),
        saveCollection: (id: string | null, payload: Payload) => (id ? api.put(`/api/design-collections/${id}`, payload) : api.post('/api/design-collections', payload)),
        removeCollection: (id: string) => api.del(`/api/design-collections/${id}`),
        workOnCollection: (id: string, current: boolean) => api.put(`/api/design-collections/${id}/current`, { current }),
        validateCollection: (id: string) => api.post<Validation>(`/api/design-collections/${id}/validation`),
    };
}

export function useDesign(designId: string) {
    const api = useApi();
    const design = ref<Design | null>(null);
    const loadError = ref<Error | null>(null);
    const base = `/api/designs/${designId}`;

    async function load() {
        await api.load(base, design, loadError);
    }

    return {
        design,
        loadError,
        load,
        update: (payload: Payload) => api.put(base, payload),
        remove: () => api.del(base),
        workOn: (current: boolean) => api.put(`${base}/current`, { current }),
        decline: (gabaritId: string) => api.post(`${base}/declinations`, { gabaritId }),
        adjust: (declinationId: string, payload: Payload) => api.put(`${base}/declinations/${declinationId}`, payload),
        withdraw: (declinationId: string) => api.del(`${base}/declinations/${declinationId}`),
        tick: (declinationId: string, adaptation: string, done: boolean) => api.put(`${base}/declinations/${declinationId}/adaptations`, { adaptation, done }),
        validate: () => api.post<Validation>(`${base}/validation`),
    };
}

export function useDesignProgress(design: Ref<Design | null>) {
    const pending = computed(() => design.value?.declinations.filter((declination) => !declination.productId) ?? []);
    const hasProducts = computed(() => (design.value?.declinations.length ?? 0) > pending.value.length);
    const ready = computed(() => design.value?.readyToValidate ?? false);

    return { pending, hasProducts, ready };
}
