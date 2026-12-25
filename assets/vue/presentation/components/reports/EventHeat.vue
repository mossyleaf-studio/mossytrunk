<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import ChartTip from '../ui/ChartTip.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import { formatRate } from '../../composables/useProductAnalysis.ts';
import { formatDateSpan } from '../../../i18n/useDate.ts';
import type { AnalysisProduct, ProductsAnalysis } from '../../../domain/productReport.ts';
import type { AnalysisEvent } from '../../../domain/productReport.ts';

const props = withDefaults(defineProps<{
    analysis: ProductsAnalysis;
    selectedId?: string | undefined;
}>(), { selectedId: '' });
const emit = defineEmits<{ select: [product: AnalysisProduct] }>();
const { t } = useI18n();

const LEVELS = [1, 2, 3];

interface Column { key: string; event: AnalysisEvent | null; orders: number; units: (product: AnalysisProduct) => number | null }

const columns = computed((): Column[] => [
    ...props.analysis.events.map((event, index) => ({ key: event.id, event, orders: event.orders, units: (product: AnalysisProduct) => product.byEvent[index] ?? null })),
    ...(props.analysis.offEventOrders > 0 ? [{ key: 'off', event: null, orders: props.analysis.offEventOrders, units: (product: AnalysisProduct) => product.offEvent }] : []),
]);
const rate = (units: number, orders: number) => (orders > 0 ? (units / orders) * 100 : 0);
const highest = computed(() => Math.max(0, ...props.analysis.products.flatMap((product) => columns.value
    .map((column) => rate(column.units(product) ?? 0, column.orders)))));
const level = (units: number | null, orders: number) => (units !== null && units > 0 && highest.value > 0 ? Math.max(1, Math.ceil((rate(units, orders) / highest.value) * 3)) : 0);
const bound = (step: number) => formatRate((highest.value * step) / 3);

const ranked = computed(() => [...props.analysis.products].sort((a, b) => b.units - a.units || a.name.localeCompare(b.name)));
const nameOf = (column: Column) => (column.event ? column.event.name : t('reports-events.offEvent'));
const tip = (column: Column, units: number | null) => (units === null
    ? t('reports-events.tip.absent', { event: nameOf(column) })
    : t('reports-events.tip.units', { event: nameOf(column), count: units, rate: formatRate(rate(units, column.orders)) }, units));
</script>

<template>
    <BaseCard :title="t('reports-events.title')" class="event-heat">
        <EmptyState v-if="analysis.orders === 0">{{ t('reports-events.empty') }}</EmptyState>
        <div v-else class="event-heat__body">
            <p class="event-heat__key">
                <span>{{ t('reports-events.key.label') }}</span>
                <span v-for="step in LEVELS" :key="step" class="event-heat__key-item">
                    <span :class="['event-heat__swatch', `event-heat__level--${step}`]" aria-hidden="true" />{{ t('reports-events.key.upTo', { rate: bound(step) }) }}
                </span>
                <span class="event-heat__key-item"><span class="event-heat__dash" aria-hidden="true">—</span>{{ t('reports-events.key.absent') }}</span>
            </p>

            <FormDisclosure :title="t('reports.analysis.how.title')">
                <p class="event-heat__how">{{ t('reports-events.how.cell') }}</p>
                <p class="event-heat__how">{{ t('reports-events.how.tint', { top: bound(3) }) }}</p>
                <p class="event-heat__how">{{ t('reports-events.how.absent') }}</p>
                <p class="event-heat__how">{{ t('reports-events.how.total') }}</p>
            </FormDisclosure>

            <DataTable fit dense pin-first :items="ranked">
                <template #head>
                    <tr>
                        <th scope="col">{{ t('reports-events.product') }}</th>
                        <th v-for="column in columns" :key="column.key" scope="col" class="event-heat__event">
                            <a v-if="column.event" :href="`/events/${column.event.id}`" class="event-heat__link">{{ column.event.name }}</a>
                            <span v-else class="event-heat__off">{{ t('reports-events.offEvent') }}</span>
                            <span v-if="column.event" class="event-heat__meta">{{ formatDateSpan(column.event.from, column.event.to) }}</span>
                            <span class="event-heat__meta">{{ t('reports-events.orders', { count: column.orders }, column.orders) }}</span>
                        </th>
                        <th scope="col" class="event-heat__event event-heat__event--total">
                            {{ t('reports-events.total') }}
                            <span class="event-heat__meta">{{ t('reports-events.orders', { count: analysis.orders }, analysis.orders) }}</span>
                        </th>
                    </tr>
                </template>
                <template #default="{ rows }">
                    <tr v-for="product in rows" :key="product.id" :class="{ 'data-table__row--selected': product.id === selectedId }">
                        <th scope="row">
                            <button
                                type="button"
                                class="event-heat__product"
                                :aria-pressed="product.id === selectedId"
                                :aria-label="t('reports.palmares.select', { name: product.name })"
                                @click="emit('select', product)"
                            >
                                {{ product.name }}
                                <span class="event-heat__category">{{ product.categoryName }}</span>
                            </button>
                        </th>
                        <td v-for="column in columns" :key="column.key" class="data-table__cell--number">
                            <ChartTip>
                                <span
                                    :class="['event-heat__value', `event-heat__level--${column.units(product) === null ? 0 : level(column.units(product), column.orders)}`, { 'event-heat__value--absent': column.units(product) === null }]"
                                    tabindex="0"
                                >{{ column.units(product) ?? '—' }}</span>
                                <template #content>{{ tip(column, column.units(product)) }}</template>
                            </ChartTip>
                        </td>
                        <td class="data-table__cell--number event-heat__total">{{ product.units }}</td>
                    </tr>
                </template>
            </DataTable>
        </div>
    </BaseCard>
</template>

<style scoped>
.event-heat { min-width: 0; }
.event-heat__body { display: flex; flex-direction: column; gap: var(--space-4); }

.event-heat__key { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.event-heat__key-item { display: inline-flex; align-items: center; gap: var(--space-2); }
.event-heat__how { max-width: 48rem; margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.event-heat__swatch { width: 1.25rem; height: 0.75rem; border-radius: var(--radius-sm); }
.event-heat__dash { color: var(--color-muted); }

.event-heat .event-heat__event { text-align: right; vertical-align: bottom; }
.event-heat__event--total { color: var(--color-ink); }
.event-heat__link { display: block; color: var(--color-ink); font-weight: 600; text-decoration: none; }
.event-heat__link:hover { color: var(--color-accent-strong); text-decoration: underline; }
.event-heat__off { display: block; color: var(--color-ink); font-weight: 600; }
.event-heat__meta { display: block; color: var(--color-muted); font-size: var(--font-size-xs); font-weight: 400; }

.event-heat__product {
    display: flex;
    flex-direction: column;
    min-width: 9rem;
    max-width: 16rem;
    padding: 0;
    border: none;
    background: none;
    color: var(--color-ink);
    font: inherit;
    font-weight: 600;
    text-align: left;
    white-space: normal;
    cursor: pointer;
}

.event-heat__product:hover { color: var(--color-accent-strong); }
.event-heat__category { color: var(--color-muted); font-size: var(--font-size-xs); font-weight: 400; }

.event-heat__total { color: var(--color-ink); font-weight: 600; }

.event-heat__value {
    display: inline-block;
    min-width: 3rem;
    padding: 0.125rem var(--space-2);
    border-radius: var(--radius-sm);
    color: var(--color-ink);
    text-align: right;
    cursor: help;
}

.event-heat__value--absent { color: var(--color-muted); }
.event-heat__level--0 { background: none; }
.event-heat__level--1 { background: var(--color-heat-1); }
.event-heat__level--2 { background: var(--color-heat-2); }
.event-heat__level--3 { background: var(--color-accent); color: var(--color-on-accent); }

@media (width < 40rem) {
    .event-heat__link { width: max-content; min-width: 100%; max-width: 9rem; white-space: normal; overflow-wrap: break-word; }
}

</style>
