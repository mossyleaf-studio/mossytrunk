import { ref } from 'vue';
import type { DocumentSettings } from '../domain/documentSettings.ts';
import { defineDocumentSettings, loadDocumentSettings, previewTemplate, uploadTemplate } from '../infrastructure/api/documentSettings.ts';

export function useDocumentSettings() {
    const settings = ref<DocumentSettings | null>(null);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadDocumentSettings(settings, loadError);
    };

    return { settings, loadError, load, define: defineDocumentSettings, upload: uploadTemplate, preview: previewTemplate };
}
