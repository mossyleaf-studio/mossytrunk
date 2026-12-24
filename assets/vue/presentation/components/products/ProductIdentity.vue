<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import StatusBadge from '../ui/StatusBadge.vue';
import type { Product } from '../../../domain/product.ts';

defineProps<{ product: Product }>();
const { t } = useI18n();
</script>

<template>
    <span class="product-identity">
        <span>{{ product.reference }}</span>
        <span>{{ product.categoryName }}</span>
        <span v-if="product.collectionName">{{ t('products.sheet.collection', { name: product.collectionName }) }}</span>
        <span v-else-if="product.kind !== 'supply'">{{ t('products.sheet.noCollection') }}</span>
        <span v-if="product.kind === 'supply'" :title="t('products.detail.supplyHint')"><StatusBadge>{{ t('products.detail.supply') }}</StatusBadge></span>
        <span v-if="product.archived"><StatusBadge>{{ t('products.sheet.archived') }}</StatusBadge></span>
    </span>
</template>

<style scoped>
.product-identity { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.product-identity > * + *::before { content: "·"; margin-right: var(--space-2); color: var(--color-subtle); }
</style>
