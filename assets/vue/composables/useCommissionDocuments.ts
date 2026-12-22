import { useApi } from './useApi.ts';
import type { DocumentKind } from '../types/commission.ts';

export function useCommissionDocuments() {
    const api = useApi();

    const url = (id: string, kind: DocumentKind) => `/api/commissions/${id}/documents/${kind}`;

    function attach(id: string, kind: DocumentKind, file: File) {
        const body = new FormData();
        body.append('file', file);
        return api.post(url(id, kind), body);
    }

    const detach = (id: string, kind: DocumentKind) => api.del(url(id, kind));

    const invoiceUrl = (id: string, number: number) => `/api/commissions/${id}/invoices/${number}`;

    const generate = (id: string, kind: DocumentKind) => api.post(`${url(id, kind)}/generate`);

    return { url, invoiceUrl, attach, detach, generate };
}
