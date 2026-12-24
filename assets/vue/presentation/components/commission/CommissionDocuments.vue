<script setup lang="ts">
import { computed, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import BaseModal from '../ui/BaseModal.vue';
import DocumentDateForm from './DocumentDateForm.vue';
import IssuedDocumentLabel from './IssuedDocumentLabel.vue';
import IssuedInvoiceDownload from './IssuedInvoiceDownload.vue';
import IssuedInvoices from './IssuedInvoices.vue';
import { invoiceNumber, useCommissionDocuments } from '../../../composables/useCommissionDocuments.ts';
import { useMutation } from '../../../composables/useMutation.ts';
import { useSaved } from '../../../composables/useSaved.ts';
import type { DocumentKind, IssuedDocument, IssuedInvoice } from '../../../domain/commission.ts';

const props = defineProps<{ commissionId: string; documents: DocumentKind[]; invoices: IssuedInvoice[]; quote: IssuedDocument | null; paid: boolean; reload: () => Promise<unknown> }>();

const { t } = useI18n();
const { url, attach, detach, generate, regenerateInvoice } = useCommissionDocuments();
const { run, busy } = useMutation({ reload: () => props.reload() });
const kinds: DocumentKind[] = ['quote', 'invoice'];
const pickers: Partial<Record<DocumentKind, HTMLInputElement>> = {};

const register = (kind: DocumentKind, element: unknown) => {
    if (element instanceof HTMLInputElement) pickers[kind] = element;
};
const choose = (kind: DocumentKind) => pickers[kind]?.click();

async function picked(kind: DocumentKind, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    const done = props.documents.includes(kind) ? 'replaced' : 'added';
    await run(() => attach(props.commissionId, kind, file), t(`commissions.documents.${kind}.${done}`));
}

const latestFirst = computed(() => [...props.invoices].reverse());
const latest = computed(() => latestFirst.value[0]);
const issued = (kind: DocumentKind) => kind === 'invoice' && latest.value !== undefined;
const generatedQuote = (kind: DocumentKind) => kind === 'quote' && props.quote !== null;
const generated = (kind: DocumentKind) => issued(kind) || generatedQuote(kind);

interface Generation {
    label: string;
    title: string;
    message?: string;
    day?: string;
    success: string;
    submit: (issuedOn: string) => Promise<unknown>;
}

const generation = shallowRef<Generation | null>(null);
const generationOpen = computed({ get: () => generation.value !== null, set: (open) => { if (!open) generation.value = null; } });
const generateLabel = (kind: DocumentKind) => t(issued(kind) ? 'commissions.documents.issued.replace' : `commissions.documents.${kind}.generate`);
const generateMessage = (kind: DocumentKind) => {
    if (issued(kind)) return t('commissions.documents.issued.replaceMessage');
    return kind === 'invoice' || props.documents.includes(kind) ? t(`commissions.documents.${kind}.generateMessage`) : undefined;
};
const done = useSaved({ reload: () => props.reload() });

function openGenerate(kind: DocumentKind) {
    generation.value = {
        label: t(`commissions.documents.${kind}.issuedOn`),
        title: generateLabel(kind),
        message: generateMessage(kind),
        success: t(`commissions.documents.${kind}.generated`),
        submit: (issuedOn) => generate(props.commissionId, kind, issuedOn),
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
        submit: (issuedOn) => regenerateInvoice(props.commissionId, issuedOn),
    };
}

async function onGenerated(success: string) {
    generation.value = null;
    await done(success);
}

const onRemove = (kind: DocumentKind) => run(() => detach(props.commissionId, kind), t(`commissions.documents.${kind}.removed`));
</script>

<template>
    <BaseCard :title="t('commissions.documents.title')">
        <ul class="commission-documents">
            <li v-for="kind in kinds" :key="kind" class="commission-documents__row">
                <div class="commission-documents__body">
                    <IssuedDocumentLabel v-if="issued(kind) && latest" kind="invoice" :document="latest" />
                    <IssuedDocumentLabel v-else-if="kind === 'quote' && quote" kind="quote" :document="quote" />
                    <p v-else class="commission-documents__name">{{ t(`commissions.documents.${kind}.name`) }}</p>
                    <p v-if="documents.includes(kind) && !generatedQuote(kind)" class="commission-documents__state">{{ t('commissions.documents.attached') }}</p>
                    <p v-else-if="!documents.includes(kind) && !issued(kind)" class="commission-documents__state">{{ t('commissions.documents.missing') }}</p>
                </div>
                <div class="commission-documents__actions">
                    <BaseButton v-if="issued(kind) && latest" variant="secondary" :aria-label="t('commissions.documents.issued.regenerateTitle', { number: invoiceNumber(latest.number) })" :disabled="busy" @click="openRegenerate(latest)">{{ t('commissions.documents.issued.regenerate') }}</BaseButton>
                    <BaseButton v-if="!(paid && issued(kind))" variant="secondary" :disabled="busy" @click="openGenerate(kind)">{{ generateLabel(kind) }}</BaseButton>
                    <IssuedInvoiceDownload v-if="issued(kind) && latest" :commission-id="commissionId" :number="latest.number" />
                    <template v-if="documents.includes(kind)">
                        <BaseButton variant="secondary" :href="url(commissionId, kind)" download data-turbo="false">{{ t(`commissions.documents.${kind}.download`) }}</BaseButton>
                        <ConfirmButton
                            v-if="!generated(kind)"
                            variant="secondary"
                            :label="t(`commissions.documents.${kind}.replace`)"
                            :message="t(`commissions.documents.${kind}.replaceMessage`)"
                            @confirm="choose(kind)"
                        />
                        <ConfirmButton
                            destructive
                            variant="delete"
                            :label="t(`commissions.documents.${kind}.remove`)"
                            :message="generatedQuote(kind) ? t('commissions.documents.quote.removeGeneratedMessage') : t('commissions.documents.removeMessage')"
                            @confirm="onRemove(kind)"
                        />
                    </template>
                    <BaseButton v-else-if="!issued(kind)" variant="secondary" :disabled="busy" @click="choose(kind)">{{ t(`commissions.documents.${kind}.add`) }}</BaseButton>
                    <input
                        v-if="!generated(kind)"
                        :ref="(element) => register(kind, element)"
                        class="commission-documents__picker"
                        type="file"
                        accept=".pdf,application/pdf"
                        tabindex="-1"
                        :aria-label="t(`commissions.documents.${kind}.file`)"
                        @change="picked(kind, $event)"
                    >
                </div>
                <IssuedInvoices v-if="kind === 'invoice' && latestFirst.length > 1" class="commission-documents__issued" :commission-id="commissionId" :invoices="latestFirst.slice(1)" />
            </li>
        </ul>
        <BaseModal v-model:open="generationOpen" size="sm" :title="generation?.title ?? ''">
            <DocumentDateForm
                v-if="generation"
                :label="generation.label"
                :action="generation.title"
                :message="generation.message"
                :day="generation.day"
                :submit="generation.submit"
                @saved="onGenerated(generation.success)"
                @cancel="generation = null"
            />
        </BaseModal>
    </BaseCard>
</template>

<style scoped>
.commission-documents { margin: 0; padding: 0; list-style: none; }
.commission-documents__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-4); padding: var(--space-3) 0; border-top: 0.0625rem solid var(--color-border); }
.commission-documents__row:first-child { border-top: none; padding-top: 0; }
.commission-documents__row:last-child { padding-bottom: 0; }
.commission-documents__body { flex: 1 1 8rem; }
.commission-documents__name { margin: 0; font-weight: 600; }
.commission-documents__state { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.commission-documents__actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); }
.commission-documents__picker { display: none; }
.commission-documents__issued { flex-basis: 100%; }
</style>
