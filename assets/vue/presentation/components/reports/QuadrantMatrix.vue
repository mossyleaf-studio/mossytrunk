<script setup lang="ts">
import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import Notice from '../ui/Notice.vue';
import QuadrantPanel from './QuadrantPanel.vue';
import VerdictBadge from './VerdictBadge.vue';
import { QUADRANTS } from '../../composables/useProductAnalysis.ts';
import type { AnalysisProduct, ProductsAnalysis } from '../../../domain/productReport.ts';

const props = withDefaults(defineProps<{
    analysis: ProductsAnalysis;
    selectedId?: string | undefined;
}>(), { selectedId: '' });
const emit = defineEmits<{ select: [product: AnalysisProduct] }>();
const { t } = useI18n();
const apartId = useId();

const panels = computed(() => props.analysis.categories
    .map((category) => ({ category, products: props.analysis.products.filter((product) => product.categoryId === category.id && product.quadrant !== null) }))
    .filter(({ products }) => products.length > 0));
const apart = computed(() => props.analysis.products.filter((product) => product.quadrant === null));
</script>

<template>
    <BaseCard :title="t('reports-matrix.title')" class="quadrant-matrix">
        <EmptyState v-if="analysis.orders === 0">{{ t('reports-matrix.empty') }}</EmptyState>
        <div v-else class="quadrant-matrix__body">
            <p class="quadrant-matrix__lead">{{ t('reports-matrix.lead') }}</p>
            <Notice v-if="!analysis.period.current" tone="success">{{ t('reports-matrix.past') }}</Notice>
            <FormDisclosure :title="t('reports.analysis.how.title')">
                <p class="quadrant-matrix__how">{{ t('reports.analysis.how.pace') }}</p>
                <p class="quadrant-matrix__how">{{ t('reports.analysis.how.unitMargin') }}</p>
                <p class="quadrant-matrix__how">{{ t('reports-matrix.how.lines', { pace: analysis.rules.popularPercent, margin: analysis.rules.profitablePercent }) }}</p>
                <ul class="quadrant-matrix__how quadrant-matrix__names">
                    <li v-for="quadrant in QUADRANTS" :key="quadrant">{{ t(`reports.analysis.how.quadrants.${quadrant}`) }}</li>
                </ul>
            </FormDisclosure>
            <div v-if="panels.length > 0" class="quadrant-matrix__panels">
                <QuadrantPanel
                    v-for="{ category, products } in panels"
                    :key="category.id"
                    :category="category"
                    :rules="analysis.rules"
                    :products="products"
                    :selected-id="selectedId"
                    @select="emit('select', $event)"
                />
            </div>
            <EmptyState v-else>{{ t('reports-matrix.noneJudged') }}</EmptyState>

            <section v-if="apart.length > 0" class="quadrant-matrix__apart" :aria-labelledby="apartId">
                <h3 :id="apartId" class="quadrant-matrix__subtitle">{{ t('reports-matrix.apart.title') }}</h3>
                <p class="quadrant-matrix__lead">{{ t('reports-matrix.apart.lead') }}</p>
                <DataTable fit :items="apart">
                    <template #head>
                        <tr>
                            <th>{{ t('reports-matrix.apart.product') }}</th>
                            <th>{{ t('reports-matrix.apart.category') }}</th>
                            <th class="data-table__cell--number">{{ t('reports-matrix.apart.sold') }}</th>
                            <th>{{ t('reports-matrix.apart.verdict') }}</th>
                        </tr>
                    </template>
                    <template #default="{ rows }">
                        <tr v-for="product in rows" :key="product.id">
                            <td>
                                <button
                                    type="button"
                                    :class="['quadrant-matrix__product', { 'quadrant-matrix__product--selected': product.id === selectedId }]"
                                    :aria-pressed="product.id === selectedId"
                                    :aria-label="t('reports.palmares.select', { name: product.name })"
                                    @click="emit('select', product)"
                                >
                                    {{ product.name }}
                                </button>
                            </td>
                            <td>{{ product.categoryName }}</td>
                            <td class="data-table__cell--number">{{ product.units }}</td>
                            <td><VerdictBadge v-if="product.verdict !== null" :verdict="product.verdict" /></td>
                        </tr>
                    </template>
                </DataTable>
            </section>
        </div>
    </BaseCard>
</template>

<style scoped>
.quadrant-matrix { min-width: 0; }
.quadrant-matrix__body { display: flex; flex-direction: column; gap: var(--space-5); }
.quadrant-matrix__lead { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.quadrant-matrix__how { margin: 0; font-size: var(--font-size-sm); }
.quadrant-matrix__names { display: flex; flex-direction: column; gap: var(--space-1); padding-left: var(--space-5); }

.quadrant-matrix__panels {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr));
    gap: var(--space-6) var(--space-5);
}

.quadrant-matrix__apart { display: flex; flex-direction: column; gap: var(--space-2); padding-top: var(--space-4); border-top: 0.0625rem solid var(--color-border); }
.quadrant-matrix__subtitle { margin: 0; font-size: var(--font-size-md); }

.quadrant-matrix__product {
    padding: 0;
    border: none;
    background: none;
    color: var(--color-ink);
    font: inherit;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
}

.quadrant-matrix__product:hover,
.quadrant-matrix__product--selected { color: var(--color-accent-strong); }

</style>
