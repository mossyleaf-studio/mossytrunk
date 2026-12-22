<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import PaymentBadge from './PaymentBadge.vue';
import { formatDate } from '../../composables/useDate.ts';
import type { CommissionSummary } from '../../types/commission.ts';

const { t } = useI18n();

defineProps<{ commissions: CommissionSummary[]; filtered: boolean; error?: Error }>();
const emit = defineEmits<{ retry: []; reset: [] }>();

const rowsOf = (slot: object) => (slot as { rows: CommissionSummary[] }).rows;
</script>

<template>
    <EmptyState v-if="commissions.length === 0 && !error">
        <template v-if="filtered">
            {{ t('commissions.list.noMatch') }}
            <BaseButton variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
        </template>
        <template v-else>{{ t('commissions.list.empty') }}</template>
    </EmptyState>
    <DataTable v-else remember-page :items="commissions" :error="error" @retry="emit('retry')">
        <template #head>
            <tr>
                <th>{{ t('commissions.list.date') }}</th>
                <th>{{ t('commissions.list.customer') }}</th>
                <th>{{ t('commissions.list.title') }}</th>
                <th class="data-table__cell--number">{{ t('commissions.list.total') }}</th>
                <th>{{ t('commissions.list.payment') }}</th>
            </tr>
        </template>
        <template #default="slot">
            <tr v-for="commission in rowsOf(slot)" :key="commission.id">
                <td class="commission-list__date">{{ formatDate(commission.date) }}</td>
                <td class="data-table__cell--truncate commission-list__customer" :title="commission.customerName">{{ commission.customerName }}</td>
                <td class="data-table__cell--truncate commission-list__title" :title="commission.title">
                    <a :href="`/commissions/${commission.id}`">{{ commission.title }}</a>
                </td>
                <td class="data-table__cell--number"><MoneyAmount :cents="commission.total" /></td>
                <td><PaymentBadge :paid="commission.paidOn !== null" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.commission-list__date { white-space: nowrap; }
.commission-list__customer { --column-max: clamp(10rem, 14vw, 18rem); }
.commission-list__title { --column-max: clamp(12rem, 24vw, 28rem); }
</style>
