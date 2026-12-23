<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { invoiceNumber } from '../../composables/useCommissionDocuments.ts';
import { formatDate } from '../../composables/useDate.ts';
import type { IssuedInvoice } from '../../types/commission.ts';

defineProps<{ invoice: IssuedInvoice }>();

const { t } = useI18n();
</script>

<template>
    <div>
        <p class="issued-invoice__name">{{ t('commissions.documents.issued.name', { number: invoiceNumber(invoice.number) }) }}</p>
        <p class="issued-invoice__facts">
            {{ formatDate(invoice.issuedOn) }}
            <template v-if="invoice.replaces !== null">· {{ t('commissions.documents.issued.replaces', { number: invoiceNumber(invoice.replaces) }) }}</template>
        </p>
    </div>
</template>

<style scoped>
.issued-invoice__name { margin: 0; font-weight: 600; }
.issued-invoice__facts { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
