<script setup lang="ts">
import IssuedInvoiceDownload from './IssuedInvoiceDownload.vue';
import IssuedInvoiceLabel from './IssuedInvoiceLabel.vue';
import type { IssuedInvoice } from '../../types/commission.ts';

defineProps<{ commissionId: string; invoices: IssuedInvoice[] }>();
</script>

<template>
    <ul class="issued-invoices">
        <li v-for="invoice in invoices" :key="invoice.number" class="issued-invoices__row">
            <IssuedInvoiceLabel :invoice="invoice" />
            <IssuedInvoiceDownload :commission-id="commissionId" :number="invoice.number" />
        </li>
    </ul>
</template>

<style scoped>
.issued-invoices { margin: 0; padding: 0; list-style: none; }
.issued-invoices__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-4); padding-top: var(--space-3); }
</style>
