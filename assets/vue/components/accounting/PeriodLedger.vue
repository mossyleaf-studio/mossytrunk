<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import StatusBadge from '../ui/StatusBadge.vue';
import { capitalize } from '../../composables/useDate.ts';
import { formatWholeCents } from '../../composables/useMoney.ts';
import { PERIOD_STATUSES, foldPeriods, periodLabel, periodShortLabel, periodStatusLabel } from '../../composables/useAccounting.ts';

const props = defineProps({
    periods: { type: Array, required: true },
    selectedKey: { type: String, default: null },
});
const emit = defineEmits(['select']);
const { t } = useI18n();

const groups = computed(() => foldPeriods(props.periods));
const isFold = (group) => group.length > 1;
const isIdle = (period) => ['upcoming', 'inactive'].includes(period.status);
const foldLabel = (group) => t('accounting.ledger.fold', {
    from: capitalize(periodShortLabel(group[0])),
    to: periodShortLabel(group[group.length - 1]),
    status: periodStatusLabel(group[0].status),
});
</script>

<template>
    <ol class="period-ledger" :aria-label="t('accounting.ledger.label')">
        <template v-for="group in groups" :key="group[0].key">
            <li v-if="isFold(group)" class="period-ledger__fold" :style="{ flexGrow: group.length }">{{ foldLabel(group) }}</li>
            <li v-else class="period-ledger__item">
                <button
                    type="button"
                    :class="['period-ledger__cell', { 'period-ledger__cell--muted': isIdle(group[0]), 'period-ledger__cell--selected': group[0].key === selectedKey }]"
                    :aria-pressed="group[0].key === selectedKey"
                    :aria-label="t('accounting.ledger.cell', { period: periodLabel(group[0]), amount: formatWholeCents(group[0].turnover), status: periodStatusLabel(group[0].status) })"
                    @click="emit('select', group[0])"
                >
                    <span class="period-ledger__label">{{ periodShortLabel(group[0]) }}</span>
                    <span class="period-ledger__amount">{{ isIdle(group[0]) ? '—' : formatWholeCents(group[0].turnover) }}</span>
                    <StatusBadge :tone="PERIOD_STATUSES[group[0].status].tone">{{ periodStatusLabel(group[0].status) }}</StatusBadge>
                </button>
            </li>
        </template>
    </ol>
</template>

<style scoped>
.period-ledger { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.period-ledger__item { display: flex; flex: 1 1 0; min-width: 7rem; }

.period-ledger__cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: var(--space-1);
    width: 100%;
    padding: var(--space-2);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
    background: var(--color-surface);
    color: var(--color-text);
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: border-color var(--transition), background var(--transition);
}

.period-ledger__cell:hover { background: var(--color-bg); }
.period-ledger__cell--selected { border-color: var(--color-ink); background: var(--color-bg); }
.period-ledger__cell--muted { color: var(--color-muted); }

.period-ledger__fold {
    display: flex;
    flex: 1 1 0;
    align-items: center;
    justify-content: center;
    min-width: 7rem;
    padding: var(--space-2);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
    background: var(--color-bg);
    color: var(--color-muted);
    font-size: var(--font-size-sm);
    text-align: center;
}

.period-ledger__label { font-size: var(--font-size-sm); color: var(--color-muted); text-transform: capitalize; }
.period-ledger__amount { font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }

@media (max-width: 36rem) {
    .period-ledger__fold { flex-basis: 100%; }
}
</style>
