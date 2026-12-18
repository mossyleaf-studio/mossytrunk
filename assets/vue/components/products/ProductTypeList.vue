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
            <tr class="product-type-list__head">
                <th>{{ t('products.types.name') }}</th>
                <th>{{ t('products.types.code') }}</th>
                <th>{{ t('products.types.variants.label') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('products.list.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <tr v-for="type in types" :key="type.id" :class="['product-type-list__row', { 'product-type-list__row--archived': type.archived }]">
            <td class="product-type-list__title"><span class="product-type-list__name"><TypeMark :color="type.color" />{{ type.name }}</span></td>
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

@media (max-width: 48rem) {
    .product-type-list :deep(:is(.data-table__table, .data-table__body)) { display: block; }
    .product-type-list__head { position: absolute; width: 0.0625rem; height: 0.0625rem; overflow: hidden; clip-path: inset(50%); }
    .product-type-list__row { display: grid; grid-template-columns: 4rem minmax(0, 1fr) 9rem; align-items: center; column-gap: var(--space-2); padding: var(--space-2) 0; border-bottom: 0.0625rem solid var(--color-border); }
    .product-type-list .product-type-list__row td { max-width: none; height: auto; padding: 0; border-bottom: none; overflow-wrap: anywhere; white-space: normal; }
    .product-type-list__title { grid-area: 1 / 1 / auto / 3; }
    .product-type-list .product-type-list__row .data-table__cell--actions { grid-area: 1 / 3; white-space: nowrap; }
    .product-type-list__code { grid-area: 2 / 1; }
    .product-type-list__variants { grid-area: 2 / 2 / auto / 4; }
    .product-type-list__name { white-space: normal; }
}
</style>
