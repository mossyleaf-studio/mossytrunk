<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import BaseModal from '../ui/BaseModal.vue';
import CommissionDocumentRow from './CommissionDocumentRow.vue';
import DocumentDateForm from './DocumentDateForm.vue';
import { useCommissionDocuments } from '../../../application/useCommissionDocuments.ts';
import { useDocumentGeneration } from '../../composables/useDocumentGeneration.ts';
import type { DocumentKind, IssuedDocument, IssuedInvoice } from '../../../domain/commission.ts';
import { commissionDocumentRows, type DocumentRow } from '../../../domain/commissionDocuments.ts';

const props = defineProps<{ commissionId: string; documents: DocumentKind[]; invoices: IssuedInvoice[]; quote: IssuedDocument | null; paid: boolean; reload: () => Promise<unknown> }>();

const { t } = useI18n();
const { busy, attach, detach, done, generate, regenerate, documentUrl, invoiceUrl } = useCommissionDocuments(() => props.reload());
const { generation, open, generateLabel, openGenerate, openRegenerate } = useDocumentGeneration(() => props.commissionId, { generate, regenerate });
const rows = computed(() => commissionDocumentRows(props));
const hrefOf = (number: number) => invoiceUrl(props.commissionId, number);

const onAttach = (row: DocumentRow, file: File) => attach(props.commissionId, row.kind, file, t(`commissions.documents.${row.kind}.${row.attached ? 'replaced' : 'added'}`));
const onRemove = ({ kind }: DocumentRow) => detach(props.commissionId, kind, t(`commissions.documents.${kind}.removed`));

async function onGenerated(success: string) {
    generation.value = null;
    await done(success);
}
</script>

<template>
    <BaseCard :title="t('commissions.documents.title')">
        <ul class="commission-documents">
            <li v-for="row in rows" :key="row.kind" class="commission-documents__row">
                <CommissionDocumentRow
                    :row="row"
                    :href="documentUrl(commissionId, row.kind)"
                    :latest-href="row.invoice ? hrefOf(row.invoice.number) : ''"
                    :earlier="row.earlier.map((invoice) => ({ ...invoice, href: hrefOf(invoice.number) }))"
                    :generate-label="generateLabel(row)"
                    :busy="busy"
                    @generate="openGenerate(row)"
                    @regenerate="openRegenerate"
                    @attach="onAttach(row, $event)"
                    @remove="onRemove(row)"
                />
            </li>
        </ul>
        <BaseModal v-model:open="open" size="sm" :title="generation?.title ?? ''">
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
</style>
