import { describe, expect, it } from 'vitest';
import { commissionDocumentRows, type CommissionDocumentsSource } from './commissionDocuments.ts';

const issued = (number: number) => ({ number, issuedOn: '2026-03-01', replaces: null });
const rows = (source: Partial<CommissionDocumentsSource>) => commissionDocumentRows({ documents: [], invoices: [], quote: null, paid: false, ...source });

describe('commissionDocumentRows', () => {
    it('offers to generate or attach when there is no document', () => {
        for (const row of rows({})) {
            expect(row).toMatchObject({ numbered: null, attached: false, showsMissing: true, showsAttached: false, canGenerate: true, canAdd: true, canPick: true });
        }
    });

    it('lets an attached file be replaced', () => {
        expect(rows({ documents: ['quote'] })[0]).toMatchObject({ attached: true, showsAttached: true, showsMissing: false, canGenerate: true, canAdd: false, canPick: true });
    });

    it('does not let a generated quote be attached or replaced', () => {
        expect(rows({ documents: ['quote'], quote: issued(3) })[0]).toMatchObject({ numbered: issued(3), generatedQuote: true, showsAttached: false, canGenerate: true, canAdd: false, canPick: false });
    });

    it('numbers the row after the one issued invoice', () => {
        expect(rows({ invoices: [issued(1)] })[1]).toMatchObject({ invoice: issued(1), numbered: issued(1), earlier: [], showsMissing: false, canGenerate: true, canAdd: false, canPick: false });
    });

    it('takes the last invoice as the latest and lists the others newest first', () => {
        const [quote, invoice] = rows({ invoices: [issued(1), issued(2), issued(3)] });

        expect(invoice).toMatchObject({ invoice: issued(3), earlier: [issued(2), issued(1)] });
        expect(quote).toMatchObject({ invoice: null, earlier: [] });
    });

    it('does not replace the invoice of a paid commission, but still issues a first one', () => {
        expect(rows({ paid: true, invoices: [issued(1)] })[1]?.canGenerate).toBe(false);
        expect(rows({ paid: true })[1]?.canGenerate).toBe(true);
        expect(rows({ paid: true, invoices: [issued(1)] })[0]?.canGenerate).toBe(true);
    });
});
