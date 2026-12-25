<script setup lang="ts">
import { computed, ref } from 'vue';
import { ToggleGroupItem, VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import ListToolbar from '../ui/ListToolbar.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatCents, formatRatio } from '../../../i18n/useMoney.ts';
import { normalize } from '../../composables/useSearch.ts';
import type { ReportedProduct } from '../../../domain/productReport.ts';

const props = withDefaults(defineProps<{
    products: ReportedProduct[];
    selectedId?: string | undefined;
}>(), { selectedId: '' });
const emit = defineEmits<{ select: [product: ReportedProduct] }>();
const { t } = useI18n();

const SORTS = ['revenue', 'units', 'discount', 'margin'] as const;
type Sort = (typeof SORTS)[number];
const sort = ref<Sort>('revenue');
const hovered = ref<string | null>(null);
const search = ref('');

const byRank = computed(() => [...props.products].sort((a, b) => b[sort.value] - a[sort.value] || b.revenue - a.revenue));
const rankOf = computed(() => new Map(byRank.value.map((product, index) => [product.id, index + 1])));
const ranked = computed(() => {
    const needle = normalize(search.value.trim());
    return needle === '' ? byRank.value : byRank.value.filter((product) => normalize(`${product.name} ${product.categoryName}`).includes(needle));
});
const lengthOf = (product: ReportedProduct) => (sort.value === 'revenue' ? product.gross : Math.max(0, product[sort.value]));
const widest = computed(() => Math.max(1, ...props.products.map(lengthOf)));
const width = (product: ReportedProduct) => `${(lengthOf(product) / widest.value) * 100}%`;
const revenueShare = (product: ReportedProduct) => (product.gross ? (product.revenue / product.gross) * 100 : 0);
const fullPriceShare = (product: ReportedProduct) => (product.units ? (product.fullPriceUnits / product.units) * 100 : 0);
const discountRate = (product: ReportedProduct) => (product.discount > 0 ? formatRatio(product.discount, product.gross, 1) : '');
const figure = (product: ReportedProduct) => (sort.value === 'units' ? product.units : formatCents(product[sort.value]));
</script>

<template>
    <section class="palmares" :aria-label="t('reports.palmares.title')">
        <ListToolbar class="palmares__toolbar">
            <input v-model="search" class="control control--compact" type="search" :placeholder="t('reports.palmares.search')" :aria-label="t('reports.palmares.search')">
            <div class="palmares__sortby">
                <span class="palmares__sortby-label" aria-hidden="true">{{ t('reports.palmares.sortBy') }}</span>
                <ChoiceGroup v-model="sort" class="palmares__sorts" :aria-label="t('reports.palmares.sortBy')">
                    <ToggleGroupItem v-for="key in SORTS" :key="key" :value="key" class="palmares__sort">{{ t(`reports.palmares.sorts.${key}`) }}</ToggleGroupItem>
                </ChoiceGroup>
            </div>
            <p v-if="sort === 'revenue'" class="palmares__legend">
                <span class="palmares__swatch palmares__swatch--revenue" aria-hidden="true" />{{ t('reports.palmares.legendRevenue') }}
                <span class="palmares__swatch palmares__swatch--discount" aria-hidden="true" />{{ t('reports.palmares.legendDiscount') }}
            </p>
            <p v-else-if="sort === 'units'" class="palmares__legend">
                <span class="palmares__swatch palmares__swatch--revenue" aria-hidden="true" />{{ t('reports-palmares.legendFullPrice') }}
                <span class="palmares__swatch palmares__swatch--discount" aria-hidden="true" />{{ t('reports-palmares.legendDiscounted') }}
            </p>
        </ListToolbar>
        <p v-if="sort === 'units'" class="palmares__definition">{{ t('reports.analysis.how.discounted') }}</p>

        <EmptyState v-if="ranked.length === 0">{{ t('reports.palmares.noMatch') }}</EmptyState>
        <DataTable v-else fit fixed :items="ranked" class="palmares__table">
            <template #head>
                <tr class="palmares__head">
                    <th class="palmares__rank"><VisuallyHidden>{{ t('reports-palmares.columns.rank') }}</VisuallyHidden></th>
                    <th class="palmares__product">{{ t('reports-palmares.columns.product') }}</th>
                    <th class="palmares__units">{{ t('reports.palmares.columns.units') }}</th>
                    <th class="palmares__rate">{{ t('reports.palmares.columns.discounted') }}</th>
                    <th class="palmares__chart"><VisuallyHidden>{{ t('reports-palmares.columns.share') }}</VisuallyHidden></th>
                    <th class="palmares__figure">{{ t(`reports.palmares.sorts.${sort}`) }}</th>
                </tr>
            </template>
            <template #default="{ rows }">
                <tr
                    v-for="product in rows"
                    :key="product.id"
                    :class="['palmares__row', { 'palmares__row--selected': product.id === selectedId }]"
                    @click="emit('select', product)"
                    @mouseenter="hovered = product.id"
                    @mouseleave="hovered = null"
                    @focusin="hovered = product.id"
                    @focusout="hovered = null"
                >
                    <td class="palmares__rank">{{ rankOf.get(product.id) }}</td>
                    <td class="palmares__product">
                        <button type="button" class="palmares__name" :title="product.name" :aria-pressed="product.id === selectedId" :aria-label="t('reports.palmares.select', { name: product.name })">{{ product.name }}</button>
                    </td>
                    <td class="palmares__units">{{ product.units }}</td>
                    <td class="palmares__rate">{{ discountRate(product) }}</td>
                    <td class="palmares__chart">
                        <span class="palmares__track" aria-hidden="true">
                            <span v-if="sort === 'revenue'" class="palmares__bar" :style="{ width: width(product) }">
                                <span class="palmares__revenue" :style="{ width: `${revenueShare(product)}%` }" />
                                <span v-if="product.discount > 0" class="palmares__discount" />
                            </span>
                            <span v-else-if="sort === 'discount'" class="palmares__bar" :style="{ width: width(product) }">
                                <span v-if="product.discount > 0" class="palmares__discount palmares__discount--alone" />
                            </span>
                            <span v-else-if="sort === 'units'" class="palmares__bar" :style="{ width: width(product) }">
                                <span v-if="product.fullPriceUnits > 0" class="palmares__revenue" :style="{ width: `${fullPriceShare(product)}%` }" />
                                <span v-if="product.discountedUnits > 0" :class="['palmares__discount', { 'palmares__discount--alone': product.fullPriceUnits === 0 }]" />
                            </span>
                            <span v-else class="palmares__bar" :style="{ width: width(product) }">
                                <span class="palmares__revenue palmares__revenue--alone" />
                            </span>
                        </span>
                    </td>
                    <td class="palmares__figure">
                        {{ figure(product) }}
                        <div v-if="hovered === product.id" class="palmares__tooltip" role="tooltip">
                            <strong>{{ product.name }}</strong>
                            <span>{{ t('reports-palmares.tooltip.fullPriceUnits', { count: product.fullPriceUnits }, product.fullPriceUnits) }}</span>
                            <span>{{ t('reports-palmares.tooltip.discountedUnits', { count: product.discountedUnits }, product.discountedUnits) }}</span>
                            <span>{{ t('reports.palmares.tooltip.gross') }} <MoneyAmount :cents="product.gross" /></span>
                            <span v-if="product.discount > 0">{{ t('reports.palmares.tooltip.discount') }} −<MoneyAmount :cents="product.discount" /> ({{ formatRatio(product.discount, product.gross, 1) }})</span>
                            <span>{{ t('reports.palmares.tooltip.revenue') }} <MoneyAmount :cents="product.revenue" /></span>
                            <span>{{ t('reports.palmares.tooltip.margin') }} <MoneyAmount :cents="product.margin" /><template v-if="product.unknownCost"> ({{ t('reports.palmares.tooltip.unknownCost') }})</template></span>
                            <span>{{ t('reports.palmares.tooltip.onHand') }} {{ product.onHand }}</span>
                        </div>
                    </td>
                </tr>
            </template>
        </DataTable>
    </section>
</template>

<style scoped>
.palmares { container-type: inline-size; display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; padding: var(--space-4); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
.palmares .palmares__toolbar { flex-wrap: wrap; }
.palmares .palmares__toolbar :deep(input[type='search']) { flex: 1 1 10rem; max-width: 16rem; }
.palmares__sortby { display: flex; align-items: center; gap: var(--space-2); max-width: 100%; min-width: 0; }
.palmares__sortby-label { color: var(--color-muted); font-size: var(--font-size-sm); white-space: nowrap; }
.palmares__sorts { display: flex; min-width: 0; overflow-x: auto; border: 0.0625rem solid var(--color-border-strong); border-radius: var(--radius); }

.palmares__sort {
    padding: var(--space-1) var(--space-2);
    border: none;
    background: var(--color-surface);
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-sm);
    white-space: nowrap;
    cursor: pointer;
    flex: none;
    transition: color var(--transition), background var(--transition);
}

.palmares__sort + .palmares__sort { border-left: 0.0625rem solid var(--color-border); }
.palmares__sort:hover { color: var(--color-ink); }
.palmares__sort[data-state='on'] { background: var(--color-accent-soft); color: var(--color-ink); font-weight: 600; }

.palmares__legend { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0 0 0 auto; color: var(--color-muted); font-size: var(--font-size-sm); }
.palmares__definition { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.palmares__swatch { display: inline-block; width: 0.75rem; height: 0.75rem; border-radius: 0.125rem; }
.palmares__swatch + .palmares__swatch { margin-left: var(--space-2); }
.palmares__swatch--revenue { background: var(--color-accent); }

.palmares__swatch--discount,
.palmares__discount {
    background: repeating-linear-gradient(135deg, var(--color-accent) 0 0.125rem, var(--color-accent-soft) 0.125rem 0.3125rem);
}

.palmares__row { position: relative; cursor: pointer; }
.palmares .palmares__table :is(th, td) { padding-inline: var(--space-2); }
.palmares .palmares__table .palmares__rank { width: 3.25rem; color: var(--color-subtle); font-family: var(--font-display); font-size: var(--font-size-lg); font-variant-numeric: tabular-nums; text-align: right; }
.palmares .palmares__table .palmares__units,
.palmares .palmares__table .palmares__rate { width: 5rem; font-variant-numeric: tabular-nums; text-align: right; }
.palmares__chart { width: 25%; }
.palmares .palmares__table .palmares__figure { width: 8rem; font-variant-numeric: tabular-nums; font-weight: 600; text-align: right; white-space: nowrap; }
.palmares .palmares__row td:first-child { border-left: 0.125rem solid transparent; }
.palmares .palmares__row--selected td { background: var(--color-bg); }
.palmares .palmares__row--selected td:first-child { border-left-color: var(--color-accent); }
.palmares__name { display: block; width: 100%; padding: var(--space-1) 0; overflow: hidden; border: none; background: none; color: inherit; font: inherit; text-align: left; text-overflow: ellipsis; white-space: nowrap; cursor: pointer; }
.palmares__track { display: block; height: 0.875rem; }
.palmares__bar { display: flex; height: 100%; min-width: 0.25rem; gap: 0.125rem; }
.palmares__revenue { flex: none; height: 100%; background: var(--color-accent); border-radius: 0.125rem 0 0 0.125rem; }
.palmares__discount { flex: 1 1 auto; height: 100%; border-radius: 0 var(--radius-sm) var(--radius-sm) 0; }
.palmares__revenue:only-child,
.palmares__revenue--alone { flex: 1 1 auto; border-radius: 0.125rem var(--radius-sm) var(--radius-sm) 0.125rem; }
.palmares__discount--alone { border-radius: 0.125rem var(--radius-sm) var(--radius-sm) 0.125rem; box-shadow: inset 0 0 0 0.0625rem var(--color-accent); }

.palmares__tooltip {
    position: absolute;
    top: 100%;
    right: 0;
    z-index: 3;
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    padding: var(--space-2) var(--space-3);
    border-radius: var(--radius);
    background: var(--color-ink);
    color: var(--color-surface);
    font-size: var(--font-size-sm);
    white-space: nowrap;
    pointer-events: none;
}

@media (max-width: 40rem) {
    .palmares__sortby { flex-direction: column; align-items: flex-start; width: 100%; }
    .palmares__sorts { max-width: 100%; }
}

@container (max-width: 48rem) {
    .palmares__chart { display: none; }
    .palmares .palmares__table .palmares__rank { width: 2.5rem; }
    .palmares .palmares__table .palmares__units,
    .palmares .palmares__table .palmares__rate { width: 4rem; }
    .palmares .palmares__table .palmares__figure { width: 6rem; }
    .palmares .palmares__table :is(th, td) { padding-inline: var(--space-1); }
    .palmares__name { overflow-wrap: anywhere; white-space: normal; }
}

@media (max-width: 40rem) {
    .palmares .palmares__table :deep(:is(table, thead, tbody)) { display: block; }
    .palmares .palmares__table tr { display: grid; grid-template-columns: 2rem minmax(0, 1fr) minmax(0, 1fr) 7rem; border-bottom: 0.0625rem solid var(--color-border); }
    .palmares .palmares__table .palmares__head { border-bottom-color: var(--color-border-strong); }
    .palmares .palmares__table :deep(thead) { position: sticky; top: 0; z-index: 1; background: var(--color-surface); }
    .palmares .palmares__table tr > :is(.palmares__rank, .palmares__product, .palmares__units, .palmares__rate, .palmares__figure) { width: auto; height: auto; padding-block: var(--space-1); border-bottom: none; box-shadow: none; }
    .palmares .palmares__table tr > .palmares__rank { grid-row: span 2; align-content: center; }
    .palmares .palmares__table tr > .palmares__product { grid-column: 2 / -1; }
    .palmares__name { overflow-wrap: break-word; }
}
</style>
