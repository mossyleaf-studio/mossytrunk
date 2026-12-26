<script setup lang="ts">
import { computed } from 'vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { TriangleAlert } from '@lucide/vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import DataTable from '../ui/DataTable.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { unbroken } from '../../composables/unbroken.ts';
import type { Product } from '../../../domain/product.ts';

const props = defineProps<{ product: Product }>();
const emit = defineEmits<{ detail: [variant: string | null] }>();
const { t } = useI18n();

const supply = computed(() => props.product.kind === 'supply');
const rows = computed(() => props.product.stock.map((item) => ({
    ...item,
    name: item.variant ?? (supply.value ? props.product.displayName : t('products.sheet.unique')),
})));
const column = computed(() => (supply.value && !props.product.variants.length ? t('products.sheet.article') : t('products.sheet.variant')));
</script>

<template>
    <BaseCard :title="t(supply ? 'products.detail.onHand' : 'products.sheet.sold')">
        <template v-if="rows.length > 1" #actions>
            <span class="product-sold__total">{{ t('products.stockHistory.onHandCount', { count: product.onHand }) }}</span>
        </template>
        <DataTable fit :items="rows">
            <template #head>
                <tr>
                    <th>{{ column }}</th>
                    <th class="data-table__cell--number">{{ t('products.detail.onHand') }}</th>
                    <th class="data-table__cell--actions"><VisuallyHidden>{{ t('products.sheet.detail') }}</VisuallyHidden></th>
                </tr>
            </template>
            <template #default="{ rows: shown }">
                <tr v-for="row in shown" :key="row.variant ?? ''">
                    <td :class="['product-sold__name', { 'product-sold__name--unbroken': unbroken(row.name) }]">{{ row.name }}</td>
                    <td class="data-table__cell--number">
                        <StatusBadge v-if="row.negative" tone="danger">{{ t('products.sheet.negative') }}</StatusBadge>
                        <StatusBadge v-else-if="row.low" tone="warning" :icon="TriangleAlert">{{ t('products.sheet.low') }}</StatusBadge>
                        <strong class="product-sold__on-hand">{{ row.onHand }}</strong>
                    </td>
                    <td class="data-table__cell--actions">
                        <BaseButton variant="link" :aria-label="t('products.sheet.stockDetail', { name: row.name })" @click="emit('detail', row.variant)">{{ t('products.sheet.detail') }}</BaseButton>
                    </td>
                </tr>
            </template>
        </DataTable>
    </BaseCard>
</template>

<style scoped>
.product-sold__total { color: var(--color-muted); font-size: var(--font-size-md); }
.product-sold__name { font-weight: 600; }
.product-sold__name--unbroken { overflow-wrap: anywhere; }
.product-sold__on-hand { margin-left: var(--space-2); }
</style>
