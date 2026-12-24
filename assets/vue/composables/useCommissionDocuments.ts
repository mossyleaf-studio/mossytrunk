import { useApi } from '../infrastructure/useApi.ts';
import type { DocumentKind } from '../domain/commission.ts';

export const invoiceNumber = (number: number) => String(number).padStart(4, '0');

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

    const generate = (id: string, kind: DocumentKind, issuedOn?: string) => api.post(`${url(id, kind)}/generate`, { issuedOn });

    const regenerateInvoice = (id: string, issuedOn: string) => api.post(`${url(id, 'invoice')}/regenerate`, { issuedOn });

    return { regenerateInvoice, url, invoiceUrl, attach, detach, generate };
}
