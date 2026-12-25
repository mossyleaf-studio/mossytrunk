<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { AnalysisCategory, ProductsAnalysis } from '../../../domain/productReport.ts';
import FormDisclosure from '../ui/FormDisclosure.vue';
import VerdictBadge from './VerdictBadge.vue';
import { formatCents } from '../../../i18n/useMoney.ts';
import { QUADRANTS, VERDICTS, formatRate, orDash } from '../../composables/useProductAnalysis.ts';

const props = defineProps<{ analysis: ProductsAnalysis }>();
const { t } = useI18n();

const current = computed(() => props.analysis.period.current);
const judgedCategories = computed(() => props.analysis.categories.filter((category): category is AnalysisCategory & { popularFrom: number } => category.popularFrom !== null));
</script>

<template>
    <FormDisclosure :title="t('reports.analysis.how.title')" class="product-decisions__how">
        <p class="product-decisions__explain">{{ t('reports.analysis.how.pace') }}</p>
        <p class="product-decisions__explain">{{ t('reports.analysis.how.unitMargin') }}</p>
        <p class="product-decisions__explain">{{ t('reports-decisions.how.limits', { popular: analysis.rules.popularPercent, profitable: analysis.rules.profitablePercent }) }}</p>
        <ul v-if="judgedCategories.length > 0" class="product-decisions__explain product-decisions__list">
            <li v-for="category in judgedCategories" :key="category.id">
                {{ t('reports-decisions.how.category', { category: category.name, average: orDash(category.averagePace, formatRate), limit: formatRate(category.popularFrom), marginAverage: orDash(category.averageUnitMargin, formatCents), marginLimit: orDash(category.unitMarginFrom, formatCents) }) }}
            </li>
        </ul>
        <p class="product-decisions__explain">{{ t('reports.analysis.how.classes', { a: analysis.rules.classAPercent, b: analysis.rules.classBPercent }) }}</p>
        <div class="product-decisions__explain">
            {{ t('reports-decisions.how.quadrant') }}
            <ul class="product-decisions__list">
                <li v-for="quadrant in QUADRANTS" :key="quadrant">{{ t(`reports.analysis.how.quadrants.${quadrant}`) }}</li>
            </ul>
        </div>
        <template v-if="current">
            <p class="product-decisions__explain">{{ t('reports.analysis.how.cover') }}</p>
            <p v-if="analysis.busiestEvent" class="product-decisions__explain">{{ t('reports.analysis.how.lowStock', { event: analysis.busiestEvent.name, orders: analysis.busiestEvent.orders }) }}</p>
            <div class="product-decisions__explain">
                {{ t('reports-decisions.how.verdictsIntro') }}
                <dl class="product-decisions__verdicts">
                    <template v-for="key in VERDICTS" :key="key">
                        <dt><VerdictBadge :verdict="key" :tip="false" /></dt>
                        <dd class="product-decisions__meaning">{{ t(`reports-decisions.how.verdicts.${key}`, { enough: analysis.rules.enoughOrders, orders: analysis.orders }) }}</dd>
                    </template>
                </dl>
            </div>
        </template>
    </FormDisclosure>
</template>

<style scoped>
.product-decisions__how { max-width: 48rem; }
.product-decisions__explain { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); line-height: 1.5; }
.product-decisions__list { display: flex; flex-direction: column; gap: var(--space-1); margin: var(--space-1) 0 0; padding-left: var(--space-4); }
.product-decisions__verdicts { display: grid; grid-template-columns: max-content 1fr; align-items: baseline; gap: var(--space-2) var(--space-3); margin: var(--space-2) 0 0; }
.product-decisions__meaning { margin: 0; }
</style>
