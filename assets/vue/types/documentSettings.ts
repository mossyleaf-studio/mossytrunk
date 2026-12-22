import type { DocumentKind } from './commission.ts';

export interface DocumentSettingsPayload {
    sellerName: string;
    sellerAddress: string;
    sellerSiret: string;
    vatMention: string;
    paymentTerms: string;
    paymentDays: number;
    latePenaltyRate: string;
    firstInvoiceNumber: number;
}

export interface DocumentSettings extends DocumentSettingsPayload {
    invoiceIssued: boolean;
    templates: Record<DocumentKind, boolean>;
}

export interface TemplatePreview {
    pdf: string;
    missingFonts: string[];
}
