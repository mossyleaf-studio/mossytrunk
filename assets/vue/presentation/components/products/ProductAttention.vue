<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import type { Product, ProductStockItem } from '../../../domain/product.ts';

const props = defineProps<{ product: Product }>();
const { t } = useI18n();

const named = (items: ProductStockItem[]) => {
    const names = items.flatMap((item) => (item.variant ? [item.variant] : []));
    return names.length ? t('products.sheet.named', { names: names.join(', ') }) : '';
};

const warnings = computed(() => {
    const negative = props.product.stock.filter((item) => item.negative);
    const low = props.product.stock.filter((item) => item.low && !item.negative);
    const hint = props.product.kind === 'supply' ? 'products.sheet.unknownCostHintSupply' : 'products.sheet.unknownCostHint';
    return [
        ...(negative.length ? [{ tone: 'danger', label: t('products.sheet.negativeStock'), detail: named(negative) }] : []),
        ...(low.length ? [{ tone: 'warning', label: t('products.lowStock'), detail: named(low) }] : []),
        ...(props.product.stockUnitCost > 0 ? [] : [{ tone: 'warning', label: t('products.sheet.unknownCost'), detail: t('products.sheet.named', { names: t(hint) }) }]),
    ];
});
</script>

<template>
    <BaseCard v-if="warnings.length" :aria-label="t('products.sheet.attention')">
        <div class="product-attention">
            <h2 class="product-attention__title">{{ t('products.sheet.attention') }}</h2>
            <ul class="product-attention__list">
                <li v-for="warning in warnings" :key="warning.label">
                    <strong :class="`product-attention__label--${warning.tone}`">{{ warning.label }}</strong>{{ warning.detail }}
                </li>
            </ul>
        </div>
    </BaseCard>
</template>

<style scoped>
.product-attention { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-5); }
.product-attention__title { margin: 0; font-family: var(--font-body); font-size: var(--font-size); font-weight: 600; }
.product-attention__list { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; }
.product-attention__label--danger { color: var(--color-danger); }
.product-attention__label--warning { color: var(--color-warning); }
</style>
