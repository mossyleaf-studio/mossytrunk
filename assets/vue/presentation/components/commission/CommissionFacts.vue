<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { formatDate } from '../../../i18n/useDate.ts';
import type { Commission } from '../../../domain/commission.ts';

defineProps<{ commission: Commission }>();

const { t } = useI18n();
</script>

<template>
    <dl class="commission-facts">
        <div><dt>{{ t('commissions.detail.customer') }}</dt><dd>{{ commission.customer.name }}</dd></div>
        <div><dt>{{ t('commissions.detail.date') }}</dt><dd>{{ formatDate(commission.date) }}</dd></div>
        <div v-if="commission.paidOn"><dt>{{ t('commissions.detail.paidOn') }}</dt><dd>{{ formatDate(commission.paidOn) }}</dd></div>
        <div v-if="commission.note" class="commission-facts__note"><dt>{{ t('commissions.detail.note') }}</dt><dd>{{ commission.note }}</dd></div>
    </dl>
</template>

<style scoped>
.commission-facts { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.commission-facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.commission-facts dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
.commission-facts__note { flex-basis: 100%; white-space: pre-line; }
</style>
