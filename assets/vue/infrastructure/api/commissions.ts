import type { Ref } from 'vue';
import type { Commission, CommissionPayload, CommissionSummary, DocumentKind } from '../../domain/commission.ts';
import { isCommission, isCommissionSummaries } from '../payloadGuards.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/commissions';

export const loadCommissionSummaries = (target: Ref<CommissionSummary[]>, failure: Ref<Error | null>) => api.load(url, target, failure, isCommissionSummaries);
export const loadCommission = (id: string, target: Ref<Commission | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}`, target, failure, isCommission);
export const createCommission = (payload: CommissionPayload) => api.post(url, payload);
export const updateCommission = (id: string, payload: CommissionPayload) => api.put(`${url}/${id}`, payload);
export const deleteCommission = (id: string) => api.del(`${url}/${id}`);
export const payCommission = (id: string, paidOn: string) => api.post(`${url}/${id}/payment`, { paidOn });
export const unpayCommission = (id: string) => api.del(`${url}/${id}/payment`);

export const documentUrl = (id: string, kind: DocumentKind) => `${url}/${id}/documents/${kind}`;
export const invoiceUrl = (id: string, number: number) => `${url}/${id}/invoices/${number}`;

export function attachDocument(id: string, kind: DocumentKind, file: File) {
    const body = new FormData();
    body.append('file', file);
    return api.post(documentUrl(id, kind), body);
}

export const detachDocument = (id: string, kind: DocumentKind) => api.del(documentUrl(id, kind));
export const generateDocument = (id: string, kind: DocumentKind, issuedOn: string) => api.post(`${documentUrl(id, kind)}/generate`, { issuedOn });
export const regenerateInvoice = (id: string, issuedOn: string) => api.post(`${documentUrl(id, 'invoice')}/regenerate`, { issuedOn });
