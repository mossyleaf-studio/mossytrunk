<script setup lang="ts">
import { Pencil } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import IconButton from '../ui/IconButton.vue';
import type { ReferenceFormat } from '../../../domain/referenceFormat.ts';

const { t } = useI18n();

defineProps<{
    formats: ReferenceFormat[];
}>();
const emit = defineEmits<{ edit: [format: ReferenceFormat] }>();
</script>

<template>
    <DataTable :items="formats">
        <template #head>
            <tr>
                <th>{{ t('settings.references.columns.element') }}</th>
                <th>{{ t('settings.references.columns.format') }}</th>
                <th>{{ t('settings.references.example') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('settings.references.columns.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="format in rows" :key="format.kind">
                <td>{{ t(`settings.references.titles.${format.kind}`) }}</td>
                <td><code class="reference-formats__template">{{ format.template }}</code></td>
                <td class="reference-formats__example">{{ format.example }}</td>
                <td class="data-table__cell--actions">
                    <IconButton :icon="Pencil" :label="t('settings.references.edit', { kind: t(`settings.references.kinds.${format.kind}`) })" @click="emit('edit', format)" />
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.reference-formats__template { color: var(--color-ink); font-size: var(--font-size-md); overflow-wrap: anywhere; }
.reference-formats__example { overflow-wrap: anywhere; }
</style>
