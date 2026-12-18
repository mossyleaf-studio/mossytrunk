<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseSelect from '../components/ui/BaseSelect.vue';
import ChoiceGroup from '../components/ui/ChoiceGroup.vue';
import AbcConcentration from '../components/reports/AbcConcentration.vue';
import EventHeat from '../components/reports/EventHeat.vue';
import ProductDecisions from '../components/reports/ProductDecisions.vue';
import ProductPalmares from '../components/reports/ProductPalmares.vue';
import ProductSheet from '../components/reports/ProductSheet.vue';
import QuadrantMatrix from '../components/reports/QuadrantMatrix.vue';
import StockCover from '../components/reports/StockCover.vue';
import type { ReportedProduct } from '../types/productReport.ts';
import { formatCents } from '../composables/useMoney.ts';
import { LAST_TWELVE_MONTHS, SINCE_THE_START, VIEWS, useProductReports } from '../composables/useProductReports.ts';
import { useProductReportFilters } from '../composables/useProductReportFilters.ts';
import { useSheetFocus } from '../composables/useSheetFocus.ts';

const { t } = useI18n();
const { period, productId, view, report, analysis, loadError, loadAll } = useProductReports();
const { verdict, search, sort, dir, stockSort } = useProductReportFilters();
const loading = ref(0);
const busy = computed(() => loading.value > 0);

const periodOptions = computed(() => [
    { value: LAST_TWELVE_MONTHS, label: t('reports.period.last12') },
    ...(report.value?.years ?? []).map((year) => ({ value: String(year), label: t('reports.period.year', { year }) })),
    { value: SINCE_THE_START, label: t('reports.period.all') },
]);
const byId = (products?: ReportedProduct[]) => products?.find((product) => product.id === productId.value) ?? null;
const analysed = computed(() => byId(analysis.value?.products));
const sheet = computed(() => (analysis.value ? analysed.value ?? byId(report.value?.products) : null));

const { select, close: closeSheet } = useSheetFocus({ productId });

watch(period, async () => {
    loading.value += 1;
    await loadAll().finally(() => { loading.value -= 1; });
});
onMounted(loadAll);
</script>

<template>
    <AppLayout :title="t('reports.title')" :failure="loadError" @retry="loadAll">
        <template #actions>
            <BaseSelect v-model="period" :options="periodOptions" :aria-label="t('reports.period.label')" class="product-reports__period" />
        </template>

        <div v-if="report" :class="['product-reports', { 'product-reports--busy': busy }]" :aria-busy="busy">
            <p class="product-reports__summary">
                <template v-if="report.totals.units > 0">{{ t('reports.summary', { revenue: formatCents(report.totals.revenue), units: report.totals.units }) }} {{ t('reports.summaryDiscounted', { count: report.totals.discountedUnits, discount: formatCents(report.totals.discount) }, report.totals.discountedUnits) }}</template>
                <template v-else>{{ t('reports.summaryEmpty') }}</template>
            </p>

            <ChoiceGroup v-model="view" class="product-reports__views" :aria-label="t('reports.views.label')">
                <ToggleGroupItem v-for="key in VIEWS" :key="key" :value="key" class="product-reports__view">{{ t(`reports.views.${key}`) }}</ToggleGroupItem>
            </ChoiceGroup>

            <template v-if="view === 'palmares'">
                <div v-if="report.products.length" :class="['product-reports__grid', { 'product-reports__grid--sheet': sheet }]">
                    <ProductPalmares :products="report.products" :selected-id="productId" @select="select" />
                    <div v-if="sheet" class="product-reports__sheet"><ProductSheet :key="sheet.id" :product="sheet" :analysis="analysed && analysis ? analysis : undefined" @close="closeSheet" /></div>
                </div>
            </template>
            <div v-else-if="analysis" :class="['product-reports__wide', { 'product-reports__wide--sheet': sheet }]">
                <ProductDecisions v-if="view === 'decisions'" v-model:verdict="verdict" v-model:search="search" v-model:sort="sort" v-model:dir="dir" :analysis="analysis" :selected-id="productId" @select="select" />
                <AbcConcentration v-else-if="view === 'concentration'" :analysis="analysis" :selected-id="productId" @select="select" />
                <QuadrantMatrix v-else-if="view === 'matrix'" :analysis="analysis" :selected-id="productId" @select="select" />
                <StockCover v-else-if="view === 'stock'" v-model="stockSort" :analysis="analysis" :selected-id="productId" @select="select" />
                <EventHeat v-else-if="view === 'events'" :analysis="analysis" :selected-id="productId" @select="select" />
                <div v-if="sheet" class="product-reports__sheet"><ProductSheet :key="sheet.id" :product="sheet" :analysis="analysed && analysis ? analysis : undefined" @close="closeSheet" /></div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.product-reports { display: flex; flex-direction: column; gap: var(--space-5); transition: opacity var(--transition); }
.product-reports--busy { opacity: 0.55; }
.product-reports__period { min-width: 11rem; }
.product-reports__summary { max-width: 46rem; margin: 0; font-family: var(--font-display); font-size: var(--font-size-2xl); line-height: 1.3; color: var(--color-ink); }

.product-reports__views { display: flex; flex-wrap: wrap; gap: var(--space-4); border-bottom: 0.0625rem solid var(--color-border); }

.product-reports__view {
    margin-bottom: -0.0625rem;
    padding: var(--space-2) 0;
    border: none;
    border-bottom: 0.125rem solid transparent;
    background: none;
    color: var(--color-muted);
    font: inherit;
    cursor: pointer;
    transition: color var(--transition), border-color var(--transition);
}

.product-reports__view:hover { color: var(--color-ink); }
.product-reports__view[data-state='on'] { border-bottom-color: var(--color-accent); color: var(--color-ink); font-weight: 600; }

.product-reports__grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); align-items: start; }
.product-reports__grid--sheet { grid-template-columns: minmax(0, 1fr) minmax(0, 0.8fr); }
.product-reports__wide { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); align-items: start; }
.product-reports__wide--sheet { grid-template-columns: minmax(0, 1fr) minmax(0, 28rem); }
.product-reports__sheet { position: sticky; top: var(--space-4); max-height: calc(100vh - var(--space-6)); overflow-y: auto; animation: product-reports-sheet-in 240ms ease-out; }

@keyframes product-reports-sheet-in { from { opacity: 0; transform: translateX(var(--space-4)); } }

@media (prefers-reduced-motion: reduce) {
    .product-reports__sheet { animation: none; }
}

@media (width < 110rem) {
    .product-reports__wide--sheet { grid-template-columns: minmax(0, 1fr); }
    .product-reports__wide .product-reports__sheet { position: static; order: -1; width: 100%; max-width: 40rem; max-height: none; overflow: visible; }
}

@media (max-width: 64rem) {
    .product-reports__grid--sheet { grid-template-columns: minmax(0, 1fr); }

    .product-reports__sheet { position: static; order: -1; max-height: none; overflow: visible; }
    }
</style>
