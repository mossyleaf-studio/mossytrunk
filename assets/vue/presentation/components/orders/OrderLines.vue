<script setup lang="ts">
import { PackageSearch, PackageX, Split, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import type { OrderLine } from '../../../domain/order.ts';

withDefaults(defineProps<{ lines: OrderLine[]; identifiable?: boolean }>(), { identifiable: false });
const emit = defineEmits<{ identify: [line: OrderLine]; split: [line: OrderLine]; 'mark-outside-catalogue': [line: OrderLine] }>();

const { t } = useI18n();
</script>

<template>
    <DataTable fit class="order-lines" :items="lines">
        <template #head>
            <tr>
                <th>{{ t('orders.lines.product') }}</th>
                <th class="data-table__cell--number">{{ t('orders.lines.quantity') }}</th>
                <th class="data-table__cell--number">{{ t('orders.lines.unitPrice') }}</th>
                <th class="data-table__cell--number">{{ t('orders.lines.total') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="(line, index) in rows" :key="`${line.productId}-${line.label}-${index}`">
                <td class="data-table__cell--wrap order-lines__item">
                    <span v-if="line.outsideCatalogue" class="order-lines__unknown">
                        <span class="order-lines__name">{{ line.label }}</span>
                        <StatusBadge :icon="PackageX" :title="t('orders.lines.outsideCatalogueHint')">{{ t('orders.lines.outsideCatalogue') }}</StatusBadge>
                        <span v-if="identifiable" class="order-lines__actions">
                            <IconButton :icon="PackageSearch" :label="t('orders.lines.identify', { label: line.label })" @click="emit('identify', line)" />
                            <IconButton :icon="Split" :label="t('orders.lines.split', { label: line.label })" @click="emit('split', line)" />
                        </span>
                    </span>
                    <span v-else-if="line.productId === null" class="order-lines__unknown">
                        <span class="order-lines__name">{{ line.label }}</span>
                        <StatusBadge tone="warning" :icon="TriangleAlert" :title="t('orders.lines.unknownProductHint')">{{ t('orders.lines.unknownProduct') }}</StatusBadge>
                        <span v-if="identifiable" class="order-lines__actions">
                            <IconButton :icon="PackageSearch" :label="t('orders.lines.identify', { label: line.label })" @click="emit('identify', line)" />
                            <IconButton :icon="Split" :label="t('orders.lines.split', { label: line.label })" @click="emit('split', line)" />
                            <IconButton :icon="PackageX" :label="t('orders.lines.markOutsideCatalogue', { label: line.label })" @click="emit('mark-outside-catalogue', line)" />
                        </span>
                    </span>
                    <template v-else>{{ line.label }}</template>
                </td>
                <td class="data-table__cell--number">{{ line.quantity }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="line.unitPrice" /></td>
                <td class="data-table__cell--number"><MoneyAmount :cents="line.total" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.order-lines__item { min-width: 11rem; }
.order-lines__unknown { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding-block: var(--space-2); }
.order-lines__name { min-width: 0; overflow-wrap: anywhere; }
.order-lines__actions { display: inline-flex; gap: var(--space-2); }

@media (width < 40rem) {
    .order-lines.data-table :deep(table),
    .order-lines.data-table :deep(thead),
    .order-lines.data-table :deep(tbody) { display: block; }

    .order-lines.data-table :deep(tr) { display: grid; grid-template-columns: repeat(3, 1fr); }
    .order-lines.data-table :deep(th),
    .order-lines.data-table :deep(td) { height: auto; padding: var(--space-1) var(--space-2); }
    .order-lines.data-table :deep(tr > :first-child) { grid-column: 1 / -1; min-width: 0; overflow-wrap: anywhere; border-bottom: none; }
}
</style>
