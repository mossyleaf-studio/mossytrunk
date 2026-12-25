import type { DocumentKind, IssuedDocument, IssuedInvoice } from './commission.ts';

export interface CommissionDocumentsSource {
    documents: DocumentKind[];
    invoices: IssuedInvoice[];
    quote: IssuedDocument | null;
    paid: boolean;
}

export interface DocumentRow {
    kind: DocumentKind;
    numbered: IssuedDocument | null;
    invoice: IssuedInvoice | null;
    earlier: IssuedInvoice[];
    attached: boolean;
    showsAttached: boolean;
    showsMissing: boolean;
    generatedQuote: boolean;
    canGenerate: boolean;
    canAdd: boolean;
    canPick: boolean;
}

export function commissionDocumentRows({ documents, invoices, quote, paid }: CommissionDocumentsSource): DocumentRow[] {
    const [latest = null, ...earlier] = [...invoices].reverse();

    return (['quote', 'invoice'] as const).map((kind) => {
        const invoice = kind === 'invoice' ? latest : null;
        const generatedQuote = kind === 'quote' && quote !== null;
        const attached = documents.includes(kind);

        return {
            kind,
            numbered: kind === 'quote' ? quote : latest,
            invoice,
            earlier: kind === 'invoice' ? earlier : [],
            attached,
            showsAttached: attached && !generatedQuote,
            showsMissing: !attached && !invoice,
            generatedQuote,
            canGenerate: !(paid && invoice),
            canAdd: !attached && !invoice,
            canPick: !invoice && !generatedQuote,
        };
    });
}
