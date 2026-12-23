<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import MoneyAmount from '../ui/MoneyAmount.vue';
import type { SalesChannel } from '../../types/channel.ts';
import type { Product } from '../../types/product.ts';
import { ownPriceOn, priceOn } from '../../composables/useChannelPrices.ts';
import { formatCents } from '../../composables/useMoney.ts';

const props = defineProps<{ product: Product; channel: SalesChannel; format: string | null; main: string }>();
const emit = defineEmits<{ edit: [channel: SalesChannel, format: string | null] }>();
const { t } = useI18n();

const price = computed(() => priceOn(props.product, props.channel, props.format));
const own = computed(() => ownPriceOn(props.product, props.channel, props.format) !== null);
const label = computed(() => {
    const suffix = props.format ? ` — ${props.format}` : '';
    return `${t('products.detail.editChannelPrice', { channel: props.channel.name })}${suffix} (${formatCents(price.value)})`;
});
</script>

<template>
    <span class="product-price">
        <button type="button" :class="['product-price__amount', { 'product-price__amount--followed': !channel.main && !own }]" :aria-label="label" @click="emit('edit', channel, format)">
            <MoneyAmount :cents="price" />
        </button>
        <span v-if="!channel.main" :class="['product-price__source', { 'product-price__source--own': own }]">
            {{ own ? t('products.sheet.ownPrice') : t('products.sheet.follows', { channel: main }) }}
        </span>
    </span>
</template>

<style scoped>
.product-price { display: inline-flex; flex-direction: column; align-items: flex-end; }
.product-price__amount { padding: 0; border: none; background: none; color: var(--color-ink); font: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; text-decoration-color: var(--color-border-strong); text-underline-offset: 0.1875rem; }
.product-price__amount:hover { text-decoration-color: currentColor; }
.product-price__amount--followed { color: var(--color-muted); font-weight: 400; }
.product-price__source { color: var(--color-muted); font-size: var(--font-size-xs); }
.product-price__source--own { color: var(--color-accent-strong); font-weight: 600; }
</style>
