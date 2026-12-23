import { computed, ref, type Ref } from 'vue';
import type { Design, DesignBoard, Format, Validation } from '../types/design.ts';
import { useApi } from './useApi.ts';

type Payload = Record<string, unknown>;

export function useFormats() {
    const api = useApi();
    const formats = ref<Format[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/formats', formats, loadError);
    }

    const save = (id: string | null, payload: Payload) => (id ? api.put(`/api/formats/${id}`, payload) : api.post('/api/formats', payload));

    const remove = (id: string) => api.del(`/api/formats/${id}`);

    return { formats, loadError, load, save, remove };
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
        decline: (formatId: string) => api.post(`${base}/renditions`, { formatId }),
        adjust: (renditionId: string, payload: Payload) => api.put(`${base}/renditions/${renditionId}`, payload),
        withdraw: (renditionId: string) => api.del(`${base}/renditions/${renditionId}`),
        tick: (renditionId: string, adaptation: string, done: boolean) => api.put(`${base}/renditions/${renditionId}/adaptations`, { adaptation, done }),
        validate: () => api.post<Validation>(`${base}/validation`),
        addVariant: (label: string) => api.post(`${base}/variants`, { label }),
        renameVariant: (from: string, to: string) => api.post(`${base}/variant-renaming`, { from, to }),
        archiveVariant: (label: string, archived: boolean) => api.put(`${base}/variant-archiving`, { label, archived }),
        removeVariant: (label: string) => api.post(`${base}/variant-removal`, { label }),
    };
}

export function useDesignProgress(design: Ref<Design | null>) {
    const pending = computed(() => design.value?.renditions.filter((rendition) => !rendition.productId) ?? []);
    const hasProducts = computed(() => (design.value?.renditions.length ?? 0) > pending.value.length);
    const ready = computed(() => design.value?.readyToValidate ?? false);

    return { pending, hasProducts, ready };
}
