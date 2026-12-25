<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SupplierOrder } from '../../../domain/supplierOrder.ts';
import DataTable from '../ui/DataTable.vue';
import BaseCard from '../ui/BaseCard.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import QuantityGap from '../ui/QuantityGap.vue';
import { formatCents, formatRate } from '../../../i18n/useMoney.ts';

const { t } = useI18n();

const props = defineProps<{ order: SupplierOrder }>();

const received = computed(() => props.order.status === 'received');
const shared = computed(() => Boolean(props.order.discount || props.order.deliveryFees));
const leadingColumns = computed(() => 2 + Number(received.value));
const columnsBeforeTotal = computed(() => leadingColumns.value + 1 + (shared.value ? 1 + Number(Boolean(props.order.discount)) + Number(Boolean(props.order.deliveryFees)) : 0));
</script>

<template>
    <BaseCard>
        <DataTable fit class="supplier-order-lines-table" :items="order.lines">
            <template #head>
                <tr>
                    <th>{{ t('purchasing.detail.product') }}</th>
                    <th class="data-table__cell--number">{{ t('purchasing.detail.ordered') }}</th>
                    <th v-if="received" class="data-table__cell--number">{{ t('purchasing.detail.receivedQuantity') }}</th>
                    <th class="data-table__cell--number">{{ t('purchasing.detail.unitCost') }}</th>
                    <th v-if="shared" class="data-table__cell--number">{{ t('purchasing.detail.price') }}</th>
                    <th v-if="order.discount" class="data-table__cell--number">{{ t('purchasing.detail.discountShare') }}</th>
                    <th v-if="order.deliveryFees" class="data-table__cell--number">{{ t('purchasing.detail.feesShare') }}</th>
                    <th class="data-table__cell--number">{{ t(shared ? 'purchasing.detail.totalCost' : 'purchasing.detail.total') }}</th>
                </tr>
            </template>
            <template #default="{ rows }">
                <tr v-for="line in rows" :key="line.id">
                    <td>{{ line.label }}</td>
                    <td class="data-table__cell--number">{{ line.orderedQuantity }}</td>
                    <td v-if="received" class="data-table__cell--number">
                        <template v-if="line.receivedQuantity !== null">
                            <QuantityGap :gap="line.receivedQuantity - line.orderedQuantity" surplus="success" class="supplier-order-lines-table__gap" />
                            {{ line.receivedQuantity }}
                        </template>
                    </td>
                    <td class="data-table__cell--number">
                        <template v-if="line.unitCost !== null">
                            <MoneyAmount :cents="line.unitCost" />
                            <span v-if="line.unitCost !== line.plannedUnitCost" class="supplier-order-lines-table__planned">{{ t('purchasing.detail.planned') }} <MoneyAmount :cents="line.plannedUnitCost" /></span>
                        </template>
                        <span v-else-if="line.receivedQuantity === 0" class="supplier-order-lines-table__muted">{{ t('purchasing.detail.nothingReceived') }}</span>
                        <MoneyAmount v-else :cents="line.plannedUnitCost" />
                    </td>
                    <td v-if="shared" class="data-table__cell--number"><MoneyAmount :cents="line.totalPrice" :currency="order.currency" /></td>
                    <td v-if="order.discount" class="data-table__cell--number supplier-order-lines-table__share">
                        <template v-if="line.discountShare">−<MoneyAmount :cents="line.discountShare" :currency="order.currency" /></template>
                    </td>
                    <td v-if="order.deliveryFees" class="data-table__cell--number supplier-order-lines-table__share">
                        <template v-if="line.feesShare">+<MoneyAmount :cents="line.feesShare" :currency="order.currency" /></template>
                    </td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="line.landedCost" :currency="order.currency" /></td>
                </tr>
            </template>
            <template #foot>
                <template v-if="shared">
                    <tr class="supplier-order-lines-table__breakdown">
                        <td :colspan="columnsBeforeTotal">{{ t('purchasing.detail.products') }}</td>
                        <td class="data-table__cell--number"><MoneyAmount :cents="order.subtotal" :currency="order.currency" /></td>
                    </tr>
                    <tr v-if="order.discount" class="supplier-order-lines-table__breakdown">
                        <td :colspan="columnsBeforeTotal">{{ t('purchasing.detail.discount') }}</td>
                        <td class="data-table__cell--number">−<MoneyAmount :cents="order.discount" :currency="order.currency" /></td>
                    </tr>
                    <tr v-if="order.deliveryFees" class="supplier-order-lines-table__breakdown">
                        <td :colspan="columnsBeforeTotal">{{ t('purchasing.detail.delivery') }}</td>
                        <td class="data-table__cell--number"><MoneyAmount :cents="order.deliveryFees" :currency="order.currency" /></td>
                    </tr>
                </template>
                <tr>
                    <td>{{ t('purchasing.detail.totalPaid') }}</td>
                    <td class="data-table__cell--number">{{ order.orderedUnits }}</td>
                    <td v-if="received" class="data-table__cell--number">{{ order.receivedUnits }}</td>
                    <td :colspan="columnsBeforeTotal - leadingColumns" />
                    <td class="data-table__cell--number"><MoneyAmount :cents="order.total" :currency="order.currency" /></td>
                </tr>
                <tr v-if="order.currency !== 'EUR'" class="supplier-order-lines-table__breakdown">
                    <td :colspan="columnsBeforeTotal + 1" class="data-table__cell--number">{{ t('purchasing.detail.exchangeRate') }} 1 $ = {{ formatRate(order.exchangeRate) }} € · {{ t('purchasing.form.inEuros', { amount: formatCents(order.totalInEuros) }) }}</td>
                </tr>
            </template>
        </DataTable>
    </BaseCard>
</template>

<style scoped>
.supplier-order-lines-table tr.supplier-order-lines-table__breakdown td { color: var(--color-muted); font-weight: 400; }
.supplier-order-lines-table__gap { margin-right: var(--space-1); }
.supplier-order-lines-table__planned { display: block; color: var(--color-muted); font-size: var(--font-size-xs); }
.supplier-order-lines-table__share { color: var(--color-muted); font-size: var(--font-size-md); }
.supplier-order-lines-table__muted { color: var(--color-subtle); }
</style>
