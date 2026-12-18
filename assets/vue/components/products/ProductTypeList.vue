<script setup>
import { VisuallyHidden } from 'reka-ui';
import { Archive, ArchiveRestore, Pencil, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import IconButton from '../ui/IconButton.vue';
import RowActions from '../ui/RowActions.vue';
import TypeMark from '../ui/TypeMark.vue';

defineProps({
    types: { type: Array, required: true },
});
const emit = defineEmits(['edit', 'archive', 'restore', 'remove']);
const { t } = useI18n();

const activeVariants = (type) => type.variants.filter((variant) => !type.archivedVariants.includes(variant));

const actionsOf = (type) => [
    { label: t('products.types.menu.edit'), icon: Pencil, run: () => emit('edit', type) },
    { label: t('products.types.menu.archive'), icon: Archive, run: () => emit('archive', type) },
    {
        label: t('products.types.menu.remove'),
        title: t('products.types.remove', { name: type.name }),
        message: t('products.types.removeMessage'),
        confirmLabel: t('products.types.removeConfirm'),
        icon: Trash2,
        destructive: true,
        run: () => emit('remove', type),
    },
];
</script>

<template>
    <DataTable fit class="product-type-list">
        <template #head>
            <tr>
                <th>{{ t('products.types.name') }}</th>
                <th>{{ t('products.types.code') }}</th>
                <th>{{ t('products.types.variants.label') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('products.list.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <tr v-for="type in types" :key="type.id" :class="{ 'product-type-list__row--archived': type.archived }">
            <td><span class="product-type-list__name"><TypeMark :color="type.color" />{{ type.name }}</span></td>
            <td class="product-type-list__code">{{ type.code }}</td>
            <td class="data-table__cell--truncate product-type-list__variants" :title="activeVariants(type).join(' · ')">{{ activeVariants(type).join(' · ') }}</td>
            <td class="data-table__cell--actions">
                <template v-if="type.archived">
                    <IconButton :icon="ArchiveRestore" :label="t('products.types.restore', { name: type.name })" @click="emit('restore', type)" />
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('products.types.remove', { name: type.name })"
                        :confirm-label="t('products.types.removeConfirm')"
                        :message="t('products.types.removeMessage')"
                        @confirm="emit('remove', type)"
                    />
                </template>
                <RowActions v-else :name="type.name" :items="actionsOf(type)" />
            </td>
        </tr>
    </DataTable>
</template>

<style scoped>
.product-type-list__row--archived td { color: var(--color-muted); }
.product-type-list__name { display: inline-flex; align-items: center; gap: var(--space-2); color: var(--color-ink); font-weight: 500; white-space: nowrap; }
.product-type-list__code { color: var(--color-muted); font-size: var(--font-size-xs); letter-spacing: var(--tracking-caps); text-transform: uppercase; }
.product-type-list__variants { --column-max: 14rem; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
