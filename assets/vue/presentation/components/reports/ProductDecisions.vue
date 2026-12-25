<script setup lang="ts">
import { computed, useTemplateRef } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import EmptyState from '../ui/EmptyState.vue';
import ListToolbar from '../ui/ListToolbar.vue';
import Notice from '../ui/Notice.vue';
import ProductDecisionsExplanation from './ProductDecisionsExplanation.vue';
import ProductDecisionsTable from './ProductDecisionsTable.vue';
import VerdictTiles from './VerdictTiles.vue';
import { useProductDecisions } from '../../composables/useProductDecisions.ts';
import type { AnalysisProduct, ProductsAnalysis } from '../../../domain/productReport.ts';

const props = withDefaults(defineProps<{
    analysis: ProductsAnalysis;
    selectedId?: string | undefined;
}>(), { selectedId: '' });
const emit = defineEmits<{ select: [product: AnalysisProduct] }>();
const { t } = useI18n();

const chosenVerdict = defineModel<string>('verdict', { default: 'all' });
const search = defineModel<string>('search', { default: '' });
const sort = defineModel<string>('sort', { default: 'margin' });
const dir = defineModel<string>('dir', { default: 'desc' });

const current = computed(() => props.analysis.period.current);
const { verdict, sorted, sortBy, ariaSort, resetFilters } = useProductDecisions(() => props.analysis, { verdict: chosenVerdict, search, sort, dir });

const searchField = useTemplateRef<HTMLInputElement>('searchField');

function reset() {
    resetFilters();
    searchField.value?.focus();
}
</script>

<template>
    <BaseCard :title="t('reports-decisions.title')" class="product-decisions">
        <EmptyState v-if="analysis.orders === 0">{{ t('reports-decisions.empty') }}</EmptyState>
        <div v-else class="product-decisions__body">
            <VerdictTiles v-if="current" v-model="verdict" :products="analysis.products" />
            <Notice v-else tone="success">{{ t('reports-decisions.past') }}</Notice>
            <ProductDecisionsExplanation :analysis="analysis" />
            <ListToolbar :count="t('reports-decisions.count', sorted.length)">
                <input ref="searchField" v-model="search" class="control control--compact" type="search" :placeholder="t('reports-decisions.search')" :aria-label="t('reports-decisions.search')">
            </ListToolbar>

            <ProductDecisionsTable :analysis="analysis" :products="sorted" :selected-id="selectedId" v-bind="{ ariaSort }" @sort="sortBy" @select="emit('select', $event)" />
            <EmptyState v-if="sorted.length === 0" inline>
                {{ t('reports-decisions.noMatch') }}
                <BaseButton variant="ghost" @click="reset">{{ t('ui.filter.reset') }}</BaseButton>
            </EmptyState>
        </div>
    </BaseCard>
</template>

<style scoped>
.product-decisions { min-width: 0; }
.product-decisions__body { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
