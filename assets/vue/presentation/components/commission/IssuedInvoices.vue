<script setup lang="ts">
import IssuedDocumentLabel from './IssuedDocumentLabel.vue';
import IssuedInvoiceDownload from './IssuedInvoiceDownload.vue';
import type { IssuedInvoice } from '../../../domain/commission.ts';

defineProps<{ commissionId: string; invoices: IssuedInvoice[] }>();
</script>

<template>
    <ul class="issued-invoices">
        <li v-for="invoice in invoices" :key="invoice.number" class="issued-invoices__row">
            <IssuedDocumentLabel kind="invoice" :document="invoice" />
            <IssuedInvoiceDownload :commission-id="commissionId" :number="invoice.number" />
        </li>
    </ul>
</template>

<style scoped>
.issued-invoices { margin: 0; padding: 0; list-style: none; }
.issued-invoices__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-4); padding-top: var(--space-3); }
</style>
