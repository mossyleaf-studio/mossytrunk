<script setup lang="ts">
import { computed } from 'vue';
import { X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import IconButton from '../ui/IconButton.vue';
import Notice from '../ui/Notice.vue';
import SheetChecks from './SheetChecks.vue';
import SheetEvents from './SheetEvents.vue';
import SheetReceipt from './SheetReceipt.vue';
import VerdictBadge from './VerdictBadge.vue';
import { reasonSentence } from '../../composables/useProductAnalysis.ts';
import type { AnalysisProduct, ProductsAnalysis, ReportedProduct } from '../../../domain/productReport.ts';

const props = withDefaults(defineProps<{
    product: AnalysisProduct | ReportedProduct;
    analysis?: ProductsAnalysis | null | undefined;
}>(), { analysis: null });
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();

const analysed = computed(() => ('verdict' in props.product ? props.product : null));
const category = computed(() => props.analysis?.categories.find((candidate) => candidate.id === props.product.categoryId) ?? null);
const reason = computed(() => (props.analysis && analysed.value ? reasonSentence(analysed.value, props.analysis, t) : null));
const past = computed(() => props.analysis !== null && !props.analysis.period.current);
</script>

<template>
    <article class="product-sheet" aria-labelledby="product-sheet-title">
        <header class="product-sheet__header">
            <div class="product-sheet__identity">
                <p class="eyebrow">{{ product.categoryName }}</p>
                <h2 id="product-sheet-title" class="product-sheet__name" tabindex="-1">{{ product.name }}</h2>
                <a :href="`/products/${product.id}`" class="product-sheet__link">{{ t('reports-sheet.openProduct') }}</a>
            </div>
            <IconButton :icon="X" :label="t('reports-sheet.close')" @click="emit('close')" />
        </header>

        <div v-if="reason" class="product-sheet__verdict">
            <VerdictBadge v-if="analysed?.verdict" :verdict="analysed.verdict" :tip="false" />
            <p class="product-sheet__reason">{{ reason }}</p>
        </div>
        <Notice v-else-if="past" tone="success">{{ t('reports-sheet.past') }}</Notice>
        <Notice v-else-if="analysis === null" tone="success">{{ t('reports-sheet.archived') }}</Notice>

        <SheetChecks v-if="analysis && analysed" :product="analysed" :analysis="analysis" :category="category" />
        <SheetReceipt :product="product" />
        <SheetEvents v-if="analysis && analysed" :product="analysed" :analysis="analysis" />
    </article>
</template>

<style scoped>
.product-sheet {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    padding: var(--space-5);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
    background: var(--color-surface);
}

.product-sheet__header { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-3); }
.product-sheet__identity { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.product-sheet__name { margin: 0; font-size: 1.6rem; line-height: 1.15; overflow-wrap: anywhere; }
.product-sheet__link { align-self: flex-start; color: var(--color-accent-strong); font-size: var(--font-size-md); }
.product-sheet__verdict { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-2); }
.product-sheet__reason { margin: 0; color: var(--color-ink); font-size: var(--font-size); line-height: 1.45; }
</style>
