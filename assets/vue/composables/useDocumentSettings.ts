import { ref } from 'vue';
import type { DocumentKind } from '../types/commission.ts';
import type { DocumentSettings, DocumentSettingsPayload, TemplatePreview } from '../types/documentSettings.ts';
import { useApi } from './useApi.ts';

const SETTINGS_URL = '/api/document-settings';

export function useDocumentSettings() {
    const api = useApi();
    const settings = ref<DocumentSettings | null>(null);
    const loadError = ref<Error | null>(null);

    function upload(kind: DocumentKind, file: File) {
        const body = new FormData();
        body.append('file', file);
        return api.post(`/api/document-templates/${kind}`, body);
    }

    return {
        settings,
        loadError,
        load: () => api.load(SETTINGS_URL, settings, loadError),
        define: (payload: DocumentSettingsPayload) => api.put(SETTINGS_URL, payload),
        upload,
        preview: (kind: DocumentKind) => api.get<TemplatePreview>(`/api/document-templates/${kind}/preview`),
    };
}
