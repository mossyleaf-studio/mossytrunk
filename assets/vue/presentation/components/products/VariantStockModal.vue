<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseModal from '../ui/BaseModal.vue';
import StockBadge from './StockBadge.vue';
import StockHistory from './StockHistory.vue';
import type { Product } from '../../../domain/product.ts';

const props = defineProps<{ product: Product | null; variant: string | null; version: number }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ restock: [variant: string | null] }>();
const { t } = useI18n();

const item = computed(() => props.product?.stock.find((stock) => stock.variant === props.variant));
const onHand = computed(() => t('products.stockHistory.onHandCount', { count: item.value?.onHand ?? 0 }));
const context = computed(() => (props.variant ? `${props.product?.displayName} · ${onHand.value}` : onHand.value));
</script>

<template>
    <BaseModal v-model:open="open" :title="t('products.sheet.stockOf', { name: variant ?? product?.displayName ?? '' })" :context="context" :focus-field="false">
        <div v-if="product && item" class="variant-stock">
            <div><StockBadge :units="item.onHand" :low="item.low" :negative="item.negative" /></div>
            <StockHistory :key="version" :product="product" :variant="variant ?? ''" />
            <div class="actions-row">
                <BaseButton variant="secondary" @click="emit('restock', variant)">{{ t('products.detail.restock') }}</BaseButton>
            </div>
        </div>
    </BaseModal>
</template>

<style scoped>
.variant-stock { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
