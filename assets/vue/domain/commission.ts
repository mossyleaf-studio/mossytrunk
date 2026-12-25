import type { Cents } from './cents.ts';
import type { PricedLine } from './commissionTotals.ts';

export interface CommissionPayload {
    customerId: string;
    title: string;
    date: string;
    note: string | null;
    lines: { name: string; details: string; quantity: number; unitPrice: number | null }[];
}

export interface CommissionSummary {
    id: string;
    date: string;
    customerName: string;
    title: string;
    total: Cents;
    paidOn: string | null;
}

export type DocumentKind = 'quote' | 'invoice';

export interface IssuedDocument {
    number: number;
    issuedOn: string;
    replaces?: number | null;
}

export interface IssuedInvoice extends IssuedDocument {
    replaces: number | null;
}

export interface Commission {
    id: string;
    customer: { id: string; name: string };
    title: string;
    date: string;
    note: string | null;
    paidOn: string | null;
    lines: { name: string; details: string | null; quantity: number; unitPrice: Cents; total: Cents }[];
    total: Cents;
    documents: DocumentKind[];
    invoices: IssuedInvoice[];
    quote: IssuedDocument | null;
}

export interface DraftLine extends PricedLine {
    unitPrice: Cents | null;
    name: string;
    details: string;
}
