import type { Ref } from 'vue';
import type { DocumentKind } from '../../domain/commission.ts';
import type { DocumentSettings, DocumentSettingsPayload, TemplatePreview } from '../../domain/documentSettings.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/document-settings';
const templateUrl = (kind: DocumentKind) => `/api/document-templates/${kind}`;

export const loadDocumentSettings = (target: Ref<DocumentSettings | null>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const defineDocumentSettings = (payload: DocumentSettingsPayload) => api.put(url, payload);
export const previewTemplate = (kind: DocumentKind) => api.get<TemplatePreview>(`${templateUrl(kind)}/preview`);

export function uploadTemplate(kind: DocumentKind, file: File) {
    const body = new FormData();
    body.append('file', file);
    return api.post(templateUrl(kind), body);
}
