<script setup>
import { VisuallyHidden } from 'reka-ui';
import { Archive, ArchiveRestore, Pencil, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import IconButton from '../ui/IconButton.vue';
import TypeMark from '../ui/TypeMark.vue';

defineProps({
    types: { type: Array, required: true },
});
const emit = defineEmits(['edit', 'archive', 'restore', 'remove']);
const { t } = useI18n();

const activeVariants = (type) => type.variants.filter((variant) => !type.archivedVariants.includes(variant));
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
                <IconButton v-if="type.archived" :icon="ArchiveRestore" :label="t('products.types.restore', { name: type.name })" @click="emit('restore', type)" />
                <template v-else>
                    <IconButton :icon="Pencil" :label="t('products.types.edit', { name: type.name })" @click="emit('edit', type)" />
                    <IconButton :icon="Archive" :label="t('products.types.archive', { name: type.name })" @click="emit('archive', type)" />
                </template>
                <ConfirmButton
                    destructive
                    :icon="Trash2"
                    :label="t('products.types.remove', { name: type.name })"
                    :confirm-label="t('products.types.removeConfirm')"
                    :message="t('products.types.removeMessage')"
                    @confirm="emit('remove', type)"
                />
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
