<script setup lang="ts">
import { useTemplateRef } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import IssuedDocumentLabel from './IssuedDocumentLabel.vue';
import IssuedInvoiceDownload from './IssuedInvoiceDownload.vue';
import IssuedInvoices from './IssuedInvoices.vue';
import { invoiceNumber } from '../../composables/documentWording.ts';
import type { IssuedInvoice } from '../../../domain/commission.ts';
import type { DocumentRow } from '../../../domain/commissionDocuments.ts';

defineProps<{ row: DocumentRow; href: string; latestHref: string; earlier: (IssuedInvoice & { href: string })[]; generateLabel: string; busy: boolean }>();
const emit = defineEmits<{ generate: []; regenerate: [invoice: IssuedInvoice]; attach: [file: File]; remove: [] }>();

const { t } = useI18n();
const picker = useTemplateRef<HTMLInputElement>('picker');
const choose = () => picker.value?.click();

function picked(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (file) emit('attach', file);
}
</script>

<template>
    <div class="commission-document__body">
        <IssuedDocumentLabel v-if="row.numbered" :kind="row.kind" :document="row.numbered" />
        <p v-else class="commission-document__name">{{ t(`commissions.documents.${row.kind}.name`) }}</p>
        <p v-if="row.showsAttached" class="commission-document__state">{{ t('commissions.documents.attached') }}</p>
        <p v-else-if="row.showsMissing" class="commission-document__state">{{ t('commissions.documents.missing') }}</p>
    </div>
    <div class="commission-document__actions">
        <BaseButton v-if="row.invoice" variant="secondary" :aria-label="t('commissions.documents.issued.regenerateTitle', { number: invoiceNumber(row.invoice.number) })" :disabled="busy" @click="emit('regenerate', row.invoice)">{{ t('commissions.documents.issued.regenerate') }}</BaseButton>
        <BaseButton v-if="row.canGenerate" variant="secondary" :disabled="busy" @click="emit('generate')">{{ generateLabel }}</BaseButton>
        <IssuedInvoiceDownload v-if="row.invoice" :href="latestHref" :number="row.invoice.number" />
        <template v-if="row.attached">
            <BaseButton variant="secondary" :href="href" download data-turbo="false">{{ t(`commissions.documents.${row.kind}.download`) }}</BaseButton>
            <ConfirmButton
                v-if="row.canPick"
                variant="secondary"
                :label="t(`commissions.documents.${row.kind}.replace`)"
                :message="t(`commissions.documents.${row.kind}.replaceMessage`)"
                @confirm="choose"
            />
            <ConfirmButton
                destructive
                variant="delete"
                :label="t(`commissions.documents.${row.kind}.remove`)"
                :message="row.generatedQuote ? t('commissions.documents.quote.removeGeneratedMessage') : t('commissions.documents.removeMessage')"
                @confirm="emit('remove')"
            />
        </template>
        <BaseButton v-else-if="row.canAdd" variant="secondary" :disabled="busy" @click="choose">{{ t(`commissions.documents.${row.kind}.add`) }}</BaseButton>
        <input
            v-if="row.canPick"
            ref="picker"
            class="commission-document__picker"
            type="file"
            accept=".pdf,application/pdf"
            tabindex="-1"
            :aria-label="t(`commissions.documents.${row.kind}.file`)"
            @change="picked"
        >
    </div>
    <IssuedInvoices v-if="earlier.length" class="commission-document__issued" :invoices="earlier" />
</template>

<style scoped>
.commission-document__body { flex: 1 1 8rem; }
.commission-document__name { margin: 0; font-weight: 600; }
.commission-document__state { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.commission-document__actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); }
.commission-document__picker { display: none; }
.commission-document__issued { flex-basis: 100%; }
</style>
