<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { TriangleAlert } from '@lucide/vue';
import type { AnalysisProduct, ProductsAnalysis } from '../../../domain/productReport.ts';
import ChartTip from '../ui/ChartTip.vue';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import SortableHeader from '../ui/SortableHeader.vue';
import ClassChip from './ClassChip.vue';
import EventStrip from './EventStrip.vue';
import StockStateBadge from './StockStateBadge.vue';
import VerdictBadge from './VerdictBadge.vue';
import { formatRate, reasonSentence } from '../../composables/useProductAnalysis.ts';

const props = defineProps<{
    analysis: ProductsAnalysis;
    products: AnalysisProduct[];
    selectedId: string;
    ariaSort: (column: string) => 'ascending' | 'descending' | 'none';
}>();
const emit = defineEmits<{ sort: [column: string]; select: [product: AnalysisProduct] }>();
const { t } = useI18n();

const FIGURES = ['units', 'pace', 'margin', 'unitMargin'];
const UNITS = ['pace', 'unitMargin', 'cover'];

const current = computed(() => props.analysis.period.current);
const reasonOf = (product: AnalysisProduct) => {
    const reason = reasonSentence(product, props.analysis, t);
    return reason ? { reason } : {};
};
const blankIfNone = <T>(value: T | null, format: (value: T) => string): string => (value === null || value === undefined ? '' : format(value));
const slots = (product: AnalysisProduct) => [
    ...props.analysis.events.map((event, index) => ({ name: event.name, units: product.byEvent[index] })),
    ...(props.analysis.offEventOrders > 0 ? [{ name: t('reports-decisions.strip.offEvent'), units: product.offEvent }] : []),
];
</script>

<template>
    <DataTable remember-page pin-first :page-size="100" :items="products" class="product-decisions">
        <template #head>
            <tr>
                <SortableHeader :sort="ariaSort('name')" @sort="emit('sort', 'name')">{{ t('reports-decisions.columns.product') }}</SortableHeader>
                <SortableHeader v-if="current" :sort="ariaSort('verdict')" @sort="emit('sort', 'verdict')">{{ t('reports-decisions.columns.verdict') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('class')" @sort="emit('sort', 'class')">{{ t('reports-decisions.columns.class') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('quadrant')" @sort="emit('sort', 'quadrant')">{{ t('reports-decisions.columns.quadrant') }}</SortableHeader>
                <SortableHeader v-for="key in FIGURES" :key="key" :sort="ariaSort(key)" numeric @sort="emit('sort', key)">
                    <span class="product-decisions__heading">
                        {{ t(`reports-decisions.columns.${key}`) }}
                        <span v-if="UNITS.includes(key)" class="product-decisions__unit">{{ t(`reports-decisions.units.${key}`) }}</span>
                    </span>
                </SortableHeader>
                <template v-if="current">
                    <SortableHeader :sort="ariaSort('onHand')" numeric @sort="emit('sort', 'onHand')">{{ t('reports-decisions.columns.stock') }}</SortableHeader>
                    <SortableHeader :sort="ariaSort('cover')" numeric @sort="emit('sort', 'cover')">
                        <span class="product-decisions__heading">
                            {{ t('reports-decisions.columns.cover') }}
                            <span class="product-decisions__unit">{{ t('reports-decisions.units.cover') }}</span>
                        </span>
                    </SortableHeader>
                </template>
                <th class="product-decisions__strip">{{ t('reports-decisions.columns.events') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="product in rows" :key="product.id" :class="{ 'product-decisions__row--selected': product.id === selectedId }">
                <td>
                    <button
                        type="button"
                        class="product-decisions__product"
                        :aria-pressed="product.id === selectedId"
                        :aria-label="t('reports.palmares.select', { name: product.name })"
                        @click="emit('select', product)"
                    >
                        {{ product.name }}
                        <span class="product-decisions__category">{{ product.categoryName }}</span>
                    </button>
                </td>
                <td v-if="current"><VerdictBadge v-if="product.verdict !== null" :verdict="product.verdict" v-bind="reasonOf(product)" /></td>
                <td><ClassChip :abc-class="product.class" /></td>
                <td class="product-decisions__quadrant">{{ blankIfNone(product.quadrant, (quadrant) => t(`reports.analysis.quadrants.${quadrant}`)) }}</td>
                <td class="data-table__cell--number">{{ product.units }}</td>
                <td class="data-table__cell--number">{{ blankIfNone(product.per100Orders, formatRate) }}</td>
                <td class="data-table__cell--number">
                    <ChartTip v-if="product.unknownCost">
                        <span class="product-decisions__unknown" tabindex="0">
                            <TriangleAlert size="0.875rem" role="img" :aria-label="t('reports.palmares.tooltip.unknownCost')" />
                        </span>
                        <template #content>{{ t('reports.palmares.tooltip.unknownCost') }}</template>
                    </ChartTip>
                    <MoneyAmount :cents="product.margin" />
                </td>
                <td class="data-table__cell--number"><MoneyAmount v-if="product.unitMargin !== null" :cents="product.unitMargin" /></td>
                <template v-if="current">
                    <td class="data-table__cell--number">
                        <span class="product-decisions__stock">{{ product.onHand }}<StockStateBadge v-bind="product.stock ? { state: product.stock } : {}" /></span>
                    </td>
                    <td class="data-table__cell--number">{{ blankIfNone(product.coverOrders, String) }}</td>
                </template>
                <td class="product-decisions__strip"><EventStrip :slots="slots(product)" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.product-decisions.data-table :deep(:is(th, td)) { padding-inline: var(--space-2); }
.product-decisions.data-table :deep(th) { white-space: normal; }
@media (width < 90rem) {
    .product-decisions.data-table :deep(:is(th, td)) { padding-inline: var(--space-1); }
    .product-decisions.data-table :deep(tr > :first-child) { padding-inline-start: var(--space-3); }
    .product-decisions.data-table :deep(td) { font-size: var(--font-size-sm); }
    .product-decisions.data-table :deep(.status-badge) { padding-inline: var(--space-1); }
}
.product-decisions__heading { display: inline-flex; flex-direction: column; align-items: flex-end; line-height: 1.2; }
.product-decisions__unit { max-width: 4.5rem; color: var(--color-muted); white-space: normal; text-align: right; font-size: var(--font-size-2xs); font-weight: 400; text-transform: none; letter-spacing: normal; }

.product-decisions__product {
    display: flex;
    flex-direction: column;
    min-width: 7rem;
    max-width: 16rem;
    overflow-wrap: anywhere;
    padding: 0;
    border: none;
    background: none;
    color: var(--color-ink);
    font: inherit;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
}

.product-decisions__product:hover { color: var(--color-accent-strong); }
.product-decisions__category { color: var(--color-muted); font-size: var(--font-size-xs); font-weight: 400; }
.product-decisions__row--selected { background: var(--color-accent-soft); }
.product-decisions__quadrant { color: var(--color-muted); }
.product-decisions__unknown { display: flex; align-items: center; justify-content: center; width: 1.5rem; min-height: 1.5rem; margin-left: auto; color: var(--color-warning); cursor: help; }
.product-decisions__stock { display: inline-flex; flex-direction: column; align-items: flex-end; gap: 0.125rem; }

@media (width < 100rem) {
    .product-decisions__strip { display: none; }
}
</style>
