<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import type { Cents } from '../../../domain/cents.ts';
import type { Commission } from '../../../domain/commission.ts';

defineProps<{ lines: Commission['lines']; total: Cents }>();

const { t } = useI18n();
</script>

<template>
    <DataTable fit :items="lines">
        <template #head>
            <tr>
                <th>{{ t('commissions.lines.name') }}</th>
                <th class="data-table__cell--number">{{ t('commissions.lines.quantity') }}</th>
                <th class="data-table__cell--number">{{ t('commissions.lines.unitPrice') }}</th>
                <th class="data-table__cell--number">{{ t('commissions.lines.total') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="(line, index) in rows" :key="index">
                <td class="commission-line-table__line"><span class="commission-line-table__name">{{ line.name }}</span><span v-if="line.details" class="commission-line-table__details">{{ line.details }}</span></td>
                <td class="data-table__cell--number">{{ line.quantity }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="line.unitPrice" /></td>
                <td class="data-table__cell--number"><MoneyAmount :cents="line.total" /></td>
            </tr>
        </template>
        <template #foot>
            <tr>
                <td colspan="3">{{ t('commissions.lines.total') }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="total" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
td.commission-line-table__line { padding-block: var(--space-2); }
.commission-line-table__details { display: block; color: var(--color-muted); font-size: var(--font-size-sm); overflow-wrap: anywhere; white-space: pre-line; }
.commission-line-table__name { display: block; min-width: 8rem; overflow-wrap: anywhere; }
</style>
