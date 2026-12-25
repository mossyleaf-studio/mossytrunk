import { computed, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { IssuedInvoice } from '../../domain/commission.ts';
import type { DocumentRow } from '../../domain/commissionDocuments.ts';
import { invoiceNumber } from './documentWording.ts';

interface Generation {
    label: string;
    title: string;
    message?: string | undefined;
    day?: string;
    success: string;
    submit: (issuedOn: string) => Promise<unknown>;
}

interface Issuing {
    generate: (id: string, kind: DocumentRow['kind'], issuedOn: string) => Promise<unknown>;
    regenerate: (id: string, issuedOn: string) => Promise<unknown>;
}

export function useDocumentGeneration(commissionId: () => string, { generate, regenerate }: Issuing) {
    const { t } = useI18n();
    const generation = shallowRef<Generation | null>(null);
    const open = computed({ get: () => generation.value !== null, set: (value) => { if (!value) generation.value = null; } });
    const generateLabel = ({ kind, invoice }: DocumentRow) => t(invoice ? 'commissions.documents.issued.replace' : `commissions.documents.${kind}.generate`);
    const generateMessage = ({ kind, invoice, attached }: DocumentRow) => {
        if (invoice) return t('commissions.documents.issued.replaceMessage');
        return kind === 'invoice' || attached ? t(`commissions.documents.${kind}.generateMessage`) : undefined;
    };

    function openGenerate(row: DocumentRow) {
        const { kind } = row;
        generation.value = {
            label: t(`commissions.documents.${kind}.issuedOn`),
            title: generateLabel(row),
            message: generateMessage(row),
            success: t(`commissions.documents.${kind}.generated`),
            submit: (issuedOn) => generate(commissionId(), kind, issuedOn),
        };
    }

    function openRegenerate(invoice: IssuedInvoice) {
        const number = invoiceNumber(invoice.number);
        generation.value = {
            label: t('commissions.documents.invoice.issuedOn'),
            title: t('commissions.documents.issued.regenerateTitle', { number }),
            message: t('commissions.documents.issued.regenerateMessage'),
            day: invoice.issuedOn,
            success: t('commissions.documents.issued.regenerated', { number }),
            submit: (issuedOn) => regenerate(commissionId(), issuedOn),
        };
    }

    return { generation, open, generateLabel, openGenerate, openRegenerate };
}
