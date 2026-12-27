<script setup lang="ts">
import { computed } from 'vue';
import { X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseNumberField from '../ui/BaseNumberField.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatCents } from '../../../i18n/useMoney.ts';
import { linePrice } from '../../../domain/splitLine.ts';
import { MAX_QUANTITY } from '../../../domain/orderDraft.ts';
import type { DraftLine } from '../../../domain/orderDraft.ts';
import type { ProductChoice } from '../../../domain/product.ts';

const props = defineProps<{ lines: DraftLine[]; products: ProductChoice[] }>();
const emit = defineEmits<{ quantity: [key: string, quantity: number]; remove: [key: string] }>();
const { t } = useI18n();

const productsById = computed(() => new Map(props.products.map((product) => [product.id, product])));
const productOf = (line: DraftLine) => productsById.value.get(line.productId);
const nameOf = (line: DraftLine) => productOf(line)?.displayName ?? '?';
const priceOf = (line: DraftLine) => linePrice(productOf(line), line.variant);
const label = (line: DraftLine) => (line.variant ? `${nameOf(line)} — ${line.variant}` : nameOf(line));
</script>

<template>
    <TransitionGroup name="order-draft-lines__line" tag="ul" class="order-draft-lines">
        <li v-for="line in lines" :key="line.key" class="order-draft-lines__line">
            <span class="order-draft-lines__label">
                <span class="order-draft-lines__name">{{ nameOf(line) }}</span>
                <span class="order-draft-lines__detail">
                    <template v-if="line.variant">{{ line.variant }} · </template>{{ t('orders.draft.unitPrice', { price: formatCents(priceOf(line)) }) }}
                </span>
            </span>
            <BaseNumberField
                class="order-draft-lines__quantity"
                :model-value="line.quantity"
                :min="0"
                :max="MAX_QUANTITY"
                :label="t('orders.draft.quantityOf', { line: label(line) })"
                @update:model-value="emit('quantity', line.key, $event ?? 0)"
            />
            <MoneyAmount class="order-draft-lines__total" :cents="priceOf(line) * line.quantity" />
            <IconButton class="order-draft-lines__remove" :icon="X" variant="danger" :label="t('orders.draft.remove', { line: label(line) })" @click="emit('remove', line.key)" />
        </li>
    </TransitionGroup>
</template>

<style scoped>
.order-draft-lines { display: grid; grid-template-columns: minmax(0, 1fr) 9.5rem auto 2rem; column-gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.order-draft-lines:empty { display: none; }

.order-draft-lines__line {
    display: grid;
    grid-column: 1 / -1;
    grid-template-columns: subgrid;
    align-items: center;
    padding: var(--space-2) 0;
    border-bottom: 0.0625rem solid var(--color-border);
}

.order-draft-lines__line:first-child { border-top: 0.0625rem solid var(--color-border); }
.order-draft-lines__label { display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.order-draft-lines__name { color: var(--color-ink); font-size: var(--font-size-md); }
.order-draft-lines__detail { color: var(--color-muted); font-size: var(--font-size-sm); }
.order-draft-lines__total { min-width: 5.5rem; text-align: right; white-space: nowrap; }

@container form (max-width: 30rem) {
    .order-draft-lines { grid-template-columns: minmax(0, 1fr) auto 2rem; column-gap: var(--space-2); }
    .order-draft-lines__line { row-gap: var(--space-1); }
    .order-draft-lines__label { grid-column: 1 / 3; grid-row: 1; }
    .order-draft-lines__line :deep(.order-draft-lines__remove) { grid-column: 3; grid-row: 1; }
    .order-draft-lines__total { grid-column: 2 / -1; grid-row: 2; }
    .order-draft-lines__quantity { max-width: 9.5rem; }
}

.order-draft-lines__line-enter-active,
.order-draft-lines__line-leave-active { transition: opacity var(--transition), transform var(--transition); }
.order-draft-lines__line-enter-from,
.order-draft-lines__line-leave-to { opacity: 0; transform: translateX(-0.375rem); }
</style>
