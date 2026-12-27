<script setup lang="ts">
import { ToggleGroupItem } from 'reka-ui';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import ProductLineAdd from './ProductLineAdd.vue';
import CategoryLinesAdd from './CategoryLinesAdd.vue';
import type { Category, ProductChoice } from '../../../domain/product.ts';
import type { AddedLine } from '../../../domain/supplierOrderGroups.ts';

const { t } = useI18n();

defineProps<{
    products: ProductChoice[];
    categories: Category[];
}>();
const mode = defineModel<string>('mode', { default: 'product' });
const productId = defineModel<string>('productId', { default: '' });
const emit = defineEmits<{ add: [added: { lines: AddedLine[]; grouped: boolean }]; create: [] }>();
</script>

<template>
    <div class="purchase-line-picker">
        <ChoiceGroup v-model="mode" class="purchase-line-picker__modes" :aria-label="t('common.add')">
            <ToggleGroupItem value="product" class="chip">{{ t('purchasing.picker.oneProduct') }}</ToggleGroupItem>
            <ToggleGroupItem value="category" class="chip">{{ t('purchasing.picker.wholeCategory') }}</ToggleGroupItem>
        </ChoiceGroup>
        <BaseButton variant="ghost" class="purchase-line-picker__create" @click="emit('create')"><Plus size="1rem" aria-hidden="true" /> {{ t('purchasing.form.newProduct') }}</BaseButton>
        <ProductLineAdd v-if="mode === 'product'" v-model="productId" :products="products" @add="emit('add', $event)" />
        <CategoryLinesAdd v-else :products="products" :categories="categories" @add="emit('add', $event)" />
    </div>
</template>

<style scoped>
.purchase-line-picker {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: var(--space-3) var(--space-2);
    padding: var(--space-3);
    border-radius: var(--radius);
    background: var(--color-bg);
}

.purchase-line-picker__modes { display: flex; flex: 1 1 auto; gap: var(--space-2); }
.purchase-line-picker__create { margin-left: auto; }
</style>
