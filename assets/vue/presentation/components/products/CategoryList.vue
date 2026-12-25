<script setup lang="ts">
import { Archive, ArchiveRestore, Pencil, Trash2 } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import IconButton from '../ui/IconButton.vue';
import CategoryMark from '../ui/CategoryMark.vue';
import type { Category } from '../../../domain/product.ts';

defineProps<{ categories: Category[] }>();
const emit = defineEmits<{ edit: [category: Category]; archive: [category: Category]; restore: [category: Category]; remove: [category: Category] }>();
const { t } = useI18n();

const activeVariants = (category: Category) => category.variants.filter((variant) => !category.archivedVariants.includes(variant));
</script>

<template>
    <DataTable fit class="category-list" :items="categories">
        <template #head>
            <tr class="category-list__head">
                <th>{{ t('products.categories.name') }}</th>
                <th>{{ t('products.categories.code') }}</th>
                <th>{{ t('products.categories.variants.label') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('products.list.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="category in rows" :key="category.id" :class="['category-list__row', { 'category-list__row--archived': category.archived }]">
                <td class="category-list__title"><span class="category-list__name"><CategoryMark :color="category.color" />{{ category.name }}</span></td>
                <td class="category-list__code">{{ category.code }}</td>
                <td class="category-list__variants">{{ activeVariants(category).join(' · ') }}</td>
                <td class="data-table__cell--actions">
                    <IconButton v-if="category.archived" :icon="ArchiveRestore" :label="t('products.categories.restore', { name: category.name })" @click="emit('restore', category)" />
                    <template v-else>
                        <IconButton :icon="Pencil" :label="t('products.categories.edit', { name: category.name })" @click="emit('edit', category)" />
                        <IconButton :icon="Archive" :label="t('products.categories.archive', { name: category.name })" @click="emit('archive', category)" />
                    </template>
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('products.categories.remove', { name: category.name })"
                        :confirm-label="t('products.categories.removeConfirm')"
                        :message="t('products.categories.removeMessage')"
                        @confirm="emit('remove', category)"
                    />
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.category-list__row--archived td { color: var(--color-muted); }
.category-list { container-type: inline-size; }
.category-list__title { width: 40%; }
.category-list__name { display: inline-flex; align-items: center; gap: var(--space-2); color: var(--color-ink); font-weight: 500; overflow-wrap: anywhere; }
.category-list__code { color: var(--color-muted); font-size: var(--font-size-xs); letter-spacing: var(--tracking-caps); text-transform: uppercase; }
.category-list__variants { overflow-wrap: anywhere; color: var(--color-muted); font-size: var(--font-size-sm); }

@container (max-width: 40rem) {
    .category-list :deep(:is(.data-table__table, .data-table__body)) { display: block; }
    .category-list__head { position: absolute; width: 0.0625rem; height: 0.0625rem; overflow: hidden; clip-path: inset(50%); }
    .category-list__row { display: grid; grid-template-columns: 4rem minmax(0, 1fr) 9rem; align-items: center; column-gap: var(--space-2); padding: var(--space-2) 0; border-bottom: 0.0625rem solid var(--color-border); }
    .category-list .category-list__row td { width: auto; height: auto; padding: 0; border-bottom: none; overflow-wrap: anywhere; white-space: normal; }
    .category-list__title { grid-area: 1 / 1 / auto / 3; }
    .category-list .category-list__row .data-table__cell--actions { grid-area: 1 / 3; white-space: nowrap; }
    .category-list__code { grid-area: 2 / 1; }
    .category-list__variants { grid-area: 2 / 2 / auto / 4; }
}
</style>
