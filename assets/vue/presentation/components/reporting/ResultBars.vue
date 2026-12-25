<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import KeptShareTrack from './KeptShareTrack.vue';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatCents, formatRatio } from '../../../i18n/useMoney.ts';
import type { Cents } from '../../../domain/cents.ts';

defineProps<{
    items: { id: string; label: string; meta?: string | undefined; href?: string | undefined; value: Cents; turnover: Cents }[];
    label: string;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="result-bars">
        <p class="result-bars__legend" aria-hidden="true">
            <span class="result-bars__key result-bars__key--kept">{{ t('reporting.bars.result') }}</span>
            <span class="result-bars__key result-bars__key--costs">{{ t('reporting.bars.costs') }}</span>
            <span class="result-bars__key-note">{{ t('reporting.bars.note') }}</span>
        </p>
        <DataTable fit :items="items" role="group" :aria-label="label">
            <template #head>
                <tr>
                    <th>{{ t('reporting.bars.name') }}</th>
                    <th class="data-table__cell--number">{{ t('reporting.bars.result') }}</th>
                </tr>
            </template>
            <template #default="{ rows }">
                <tr v-for="item in rows" :key="item.id">
                    <td class="data-table__cell--wrap">
                        <a v-if="item.href" :href="item.href">{{ item.label }}</a>
                        <template v-else>{{ item.label }}</template>
                        <span v-if="item.meta" class="result-bars__meta">{{ item.meta }}</span>
                        <KeptShareTrack :result="item.value" :turnover="item.turnover" class="result-bars__track" />
                    </td>
                    <td class="data-table__cell--number">
                        <MoneyAmount :cents="item.value" signed class="result-bars__value" />
                        <span class="result-bars__ratio">{{ t('reporting.bars.ratio', { ratio: formatRatio(item.value, item.turnover), turnover: formatCents(item.turnover) }) }}</span>
                    </td>
                </tr>
            </template>
        </DataTable>
    </div>
</template>

<style scoped>
.result-bars__legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-1) var(--space-3);
    margin: 0 0 var(--space-2);
    color: var(--color-muted);
    font-size: var(--font-size-sm);
}

.result-bars__key { display: inline-flex; align-items: center; gap: var(--space-1); color: var(--color-text); }
.result-bars__key::before { content: ''; width: 0.625rem; height: 0.625rem; border-radius: 0.125rem; }
.result-bars__key--kept::before { background: var(--color-accent); }
.result-bars__key--costs::before { background: var(--color-border); }

.result-bars__meta { display: block; color: var(--color-muted); font-size: var(--font-size-sm); }

.result-bars__track { height: 0.5rem; margin: var(--space-1) 0 var(--space-2); }

.result-bars__value { font-weight: 600; }
.result-bars__ratio { display: block; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
