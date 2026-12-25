import { ref } from 'vue';
import type { ReferenceFormat } from '../domain/referenceFormat.ts';
import { changeReferenceFormat, loadReferenceFormats, previewReferenceFormat } from '../infrastructure/api/referenceFormats.ts';

export function useReferenceFormats() {
    const formats = ref<ReferenceFormat[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadReferenceFormats(formats, loadError);
    };

    return { formats, loadError, load, preview: previewReferenceFormat, change: changeReferenceFormat };
}
