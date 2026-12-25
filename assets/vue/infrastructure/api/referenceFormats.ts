import type { Ref } from 'vue';
import type { ReferenceFormat } from '../../domain/referenceFormat.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/references/formats';

export const loadReferenceFormats = (target: Ref<ReferenceFormat[]>, failure: Ref<Error | null>) => api.load(url, target, failure);

export async function previewReferenceFormat(kind: string, template: string): Promise<string> {
    const query = new URLSearchParams({ template });
    return (await api.peek<{ example: string }>(`${url}/${kind}/preview?${query}`)).example;
}

export const changeReferenceFormat = (kind: string, template: string, applyToExisting: boolean) => api.put<{ renamed: number }>(`${url}/${kind}`, { template, applyToExisting });
