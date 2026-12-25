<script setup lang="ts">
import { computed } from 'vue';
import { Toggle } from 'reka-ui';
import { PackageMinus, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { intlLocale } from '../../../i18n/locale.js';
import type { ProductPotential } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{ potential?: ProductPotential | null | undefined; lowStockCount?: number; missingCostCount?: number }>(), { potential: null, lowStockCount: 0, missingCostCount: 0 });
const lowStock = defineModel<boolean>('lowStock', { default: false });
const missingCost = defineModel<boolean>('missingCost', { default: false });
const { t } = useI18n();

const units = computed(() => props.potential?.units.toLocaleString(String(intlLocale())));
const showLowStock = computed(() => props.lowStockCount > 0 || lowStock.value);
const showMissingCost = computed(() => props.missingCostCount > 0 || missingCost.value);
</script>

<template>
    <div v-if="potential || showLowStock || showMissingCost" class="product-caption">
        <section v-if="potential" class="product-caption__figures" :aria-label="t('stock.potential.filtered')">
            {{ t('products.caption.units', { count: units }) }}
            · {{ t('products.caption.turnover') }} <strong><MoneyAmount :cents="potential.turnover" /></strong>
            · {{ t('products.caption.revenue') }} <strong><MoneyAmount :cents="potential.revenue" /></strong>
        </section>
        <div class="product-caption__alerts">
            <Toggle v-if="showLowStock" v-model="lowStock" class="product-caption__alert">
                <PackageMinus size="0.875rem" aria-hidden="true" />
                {{ t('products.filters.lowStock', lowStockCount) }}
            </Toggle>
            <Toggle v-if="showMissingCost" v-model="missingCost" class="product-caption__alert">
                <TriangleAlert size="0.875rem" aria-hidden="true" />
                {{ t('products.filters.missingCost', missingCostCount) }}
            </Toggle>
        </div>
    </div>
</template>

<style scoped>
.product-caption { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4); padding-bottom: var(--space-3); color: var(--color-muted); font-size: var(--font-size-md); }
.product-caption__figures { min-width: 0; }
.product-caption__figures strong { color: var(--color-ink); font-weight: 600; }
.product-caption__alerts { display: flex; flex-wrap: wrap; gap: var(--space-4); margin-left: auto; }

.product-caption__alert {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    padding: 0;
    border: none;
    background: none;
    color: var(--color-warning);
    font: inherit;
    font-size: var(--font-size-sm);
    cursor: pointer;
}

.product-caption__alert:hover { text-decoration: underline; }
.product-caption__alert[data-state="on"] { font-weight: 700; text-decoration: underline; }
</style>
