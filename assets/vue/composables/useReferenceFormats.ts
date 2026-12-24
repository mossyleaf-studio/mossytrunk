import { ref } from 'vue';
import type { ReferenceFormat } from '../domain/referenceFormat.ts';
import { useApi } from '../infrastructure/useApi.ts';

const FORMATS_URL = '/api/references/formats';

export function useReferenceFormats() {
    const api = useApi();
    const formats = ref<ReferenceFormat[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load(FORMATS_URL, formats, loadError);
    }

    async function preview(kind: string, template: string) {
        const query = new URLSearchParams({ template });
        return (await api.peek<{ example: string }>(`${FORMATS_URL}/${kind}/preview?${query}`)).example;
    }

    const change = (kind: string, template: string, applyToExisting: boolean) => api.put(`${FORMATS_URL}/${kind}`, { template, applyToExisting });

    return { formats, loadError, load, preview, change };
}
