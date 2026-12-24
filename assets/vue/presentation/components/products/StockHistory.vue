<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StockBadge from './StockBadge.vue';
import LotStrip from '../stock/LotStrip.vue';
import { formatDate } from '../../../composables/useDate.ts';
import { lotOriginLabel, useStock } from '../../../composables/useStock.ts';

const props = defineProps({
    product: { type: Object, required: true },
    variant: { type: String, default: undefined },
});

const items = ref(null);
const failure = ref(null);
const { productStock } = useStock();
const { t } = useI18n();

const load = () => productStock(props.product.id, items, failure);
const shown = computed(() => (items.value ?? []).filter((item) => props.variant === undefined || (item.variant ?? '') === props.variant));

onMounted(load);
</script>

<template>
    <div class="stock-history">
        <LoadFailure v-if="failure" :error="failure" @retry="load" />
        <section v-for="item in shown" :key="item.variant ?? ''" class="stock-history__item">
            <header v-if="variant === undefined" class="stock-history__header">
                <h3 class="stock-history__title">{{ item.variant ?? t('products.stockHistory.onHand') }}</h3>
                <StockBadge :units="item.onHand" :low="item.low" :negative="item.negative" />
                <span class="stock-history__on-hand">{{ t('products.stockHistory.onHandCount', { count: item.onHand }) }}</span>
            </header>
            <EmptyState v-if="item.lots.length === 0">{{ t('products.stockHistory.empty') }}</EmptyState>
            <LotStrip v-else :lots="item.lots" />
            <DataTable v-if="item.lots.length" fit :items="item.lots" :error="failure" class="stock-history__lots" @retry="load">
                <template #head>
                    <tr>
                        <th>{{ t('products.stockHistory.date') }}</th>
                        <th>{{ t('products.stockHistory.origin') }}</th>
                        <th class="data-table__cell--number">{{ t('products.stockHistory.received') }}</th>
                        <th class="data-table__cell--number">{{ t('products.stockHistory.remaining') }}</th>
                        <th class="data-table__cell--number">{{ t('products.stockHistory.unitCost') }}</th>
                    </tr>
                </template>
                <template #default="{ rows }">
                    <tr v-for="lot in rows" :key="lot.id" :class="{ 'stock-history__lot--exhausted': lot.remaining === 0 }">
                        <td class="stock-history__date">{{ formatDate(lot.receivedAt) }}</td>
                        <td>
                            <a v-if="lot.origin === 'supplier_order' && lot.sourceId" :href="`/supplier-orders/${lot.sourceId}`">{{ lotOriginLabel(lot.origin) }}</a>
                            <a v-else-if="lot.origin === 'return' && lot.sourceId" :href="`/orders/${lot.sourceId}`">{{ lotOriginLabel(lot.origin) }}</a>
                            <template v-else>{{ lotOriginLabel(lot.origin) }}</template>
                        </td>
                        <td class="data-table__cell--number">{{ lot.quantity }}</td>
                        <td class="data-table__cell--number">{{ lot.remaining }}</td>
                        <td class="data-table__cell--number"><MoneyAmount :cents="lot.unitCost" /></td>
                    </tr>
                </template>
            </DataTable>
        </section>
    </div>
</template>

<style scoped>
.stock-history { display: flex; flex-direction: column; gap: var(--space-4); }
.stock-history__header { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-bottom: var(--space-2); }
.stock-history__title { min-width: 0; overflow-wrap: anywhere; margin: 0; font-size: var(--font-size); }
.stock-history__on-hand { margin-left: auto; color: var(--color-muted); font-size: var(--font-size-md); }
.stock-history__lots { margin-top: var(--space-3); }
.stock-history__date { white-space: nowrap; }
.stock-history__lot--exhausted { color: var(--color-subtle); }
</style>
