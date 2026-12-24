<script setup>
import { PackageSearch, PackageX, Split, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StatusBadge from '../ui/StatusBadge.vue';

defineProps({
    lines: { type: Array, required: true },
    identifiable: { type: Boolean, default: false },
});
const emit = defineEmits(['identify', 'split', 'mark-outside-catalogue']);

const { t } = useI18n();
</script>

<template>
    <DataTable fit :items="lines">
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
                        <IconButton v-if="identifiable" :icon="PackageSearch" :label="t('orders.lines.identify', { label: line.label })" @click="emit('identify', line)" />
                        <IconButton v-if="identifiable" :icon="Split" :label="t('orders.lines.split', { label: line.label })" @click="emit('split', line)" />
                    </span>
                    <span v-else-if="line.productId === null" class="order-lines__unknown">
                        <StatusBadge tone="warning" :icon="TriangleAlert" :title="t('orders.lines.unknownProductHint')">{{ line.label }}</StatusBadge>
                        <IconButton v-if="identifiable" :icon="PackageSearch" :label="t('orders.lines.identify', { label: line.label })" @click="emit('identify', line)" />
                        <IconButton v-if="identifiable" :icon="Split" :label="t('orders.lines.split', { label: line.label })" @click="emit('split', line)" />
                        <IconButton v-if="identifiable" :icon="PackageX" :label="t('orders.lines.markOutsideCatalogue', { label: line.label })" @click="emit('mark-outside-catalogue', line)" />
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
.order-lines__unknown { display: inline-flex; align-items: center; gap: var(--space-2); }
.order-lines__name { min-width: 0; overflow-wrap: anywhere; }
</style>
