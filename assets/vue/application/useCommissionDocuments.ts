import type { DocumentKind } from '../domain/commission.ts';
import { attachDocument, detachDocument, documentUrl, generateDocument, invoiceUrl, regenerateInvoice } from '../infrastructure/api/commissions.ts';
import { useMutation } from './useMutation.ts';
import { useSaved } from './useSaved.ts';

export function useCommissionDocuments(reload: () => Promise<unknown>) {
    const { run, busy } = useMutation({ reload });
    const done = useSaved({ reload });
    const attach = (id: string, kind: DocumentKind, file: File, success: string) => run(() => attachDocument(id, kind, file), success);
    const detach = (id: string, kind: DocumentKind, success: string) => run(() => detachDocument(id, kind), success);

    return { busy, attach, detach, done, generate: generateDocument, regenerate: regenerateInvoice, documentUrl, invoiceUrl };
}
