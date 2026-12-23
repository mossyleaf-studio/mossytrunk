<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import { useCommissionDocuments } from '../../composables/useCommissionDocuments.ts';
import { formatDate } from '../../composables/useDate.ts';
import type { IssuedInvoice } from '../../types/commission.ts';

const props = defineProps<{ commissionId: string; invoices: IssuedInvoice[] }>();

const { t } = useI18n();
const { invoiceUrl } = useCommissionDocuments();
const padded = (number: number) => String(number).padStart(4, '0');
const latestFirst = computed(() => [...props.invoices].reverse());
</script>

<template>
    <ul class="issued-invoices">
        <li v-for="invoice in latestFirst" :key="invoice.number" class="issued-invoices__row">
            <div>
                <p class="issued-invoices__name">{{ t('commissions.documents.issued.name', { number: padded(invoice.number) }) }}</p>
                <p class="issued-invoices__facts">
                    {{ formatDate(invoice.issuedOn) }}
                    <template v-if="invoice.replaces !== null">· {{ t('commissions.documents.issued.replaces', { number: padded(invoice.replaces) }) }}</template>
                </p>
            </div>
            <BaseButton variant="secondary" :href="invoiceUrl(commissionId, invoice.number)" download data-turbo="false">{{ t('commissions.documents.issued.download', { number: padded(invoice.number) }) }}</BaseButton>
        </li>
    </ul>
</template>

<style scoped>
.issued-invoices { margin: 0; padding: 0; list-style: none; }
.issued-invoices__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-4); padding-top: var(--space-3); }
.issued-invoices__name { margin: 0; font-weight: 600; }
.issued-invoices__facts { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
