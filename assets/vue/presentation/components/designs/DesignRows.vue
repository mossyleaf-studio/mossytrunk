<script setup lang="ts">
import { vKeepFocus } from '../../composables/holdFocus.ts';
import { computed } from 'vue';
import { Pause } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { formatDate } from '../../../i18n/useDate.ts';
import { isValidated } from '../../../domain/design.ts';
import type { Design } from '../../../domain/design.ts';
import { present } from '../../../domain/present.ts';

const props = withDefaults(defineProps<{
    designs?: Design[] | undefined;
    groups?: { key: string; name: string | null; designs: Design[] }[] | null | undefined;
    empty?: string | null | undefined;
    resettable?: boolean | undefined;
}>(), { designs: () => [], groups: null, empty: null, resettable: false });
const emit = defineEmits<{ reset: []; open: [key: string] }>();

const { t } = useI18n();
const sections = computed(() => props.groups ?? [{ key: '', name: null, designs: props.designs }]);
const entries = computed(() => sections.value.flatMap((section) => section.designs.map((design) => ({ design, section }))));
const opens = (rows: typeof entries.value, index: number) => props.groups !== null && rows[index - 1]?.section.key !== present(rows[index]).section.key;
const categoriesOf = (design: Design) => design.renditions.map((rendition) => rendition.category.name).join(', ');
</script>

<template>
    <EmptyState v-if="entries.length === 0">
        {{ empty ?? t('designs.rows.empty') }}
        <BaseButton v-if="resettable" variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
    </EmptyState>
    <DataTable v-else fit fixed class="design-rows" :items="entries">
        <template #head>
            <tr>
                <th class="design-rows__col-name">{{ t('designs.rows.name') }}</th>
                <th class="design-rows__col-categories">{{ t('designs.rows.categories') }}</th>
                <th class="design-rows__col-status">{{ t('designs.rows.status') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <template v-for="({ design, section }, index) in rows" :key="`${section.key}-${design.id}`">
                <tr v-if="opens(rows, index)" class="data-table__band">
                    <td colspan="3"><button v-keep-focus type="button" class="design-rows__band" @click="emit('open', section.key)">{{ section.name }}</button></td>
                </tr>
                <tr>
                    <td class="data-table__cell--truncate"><a :href="`/designs/${design.id}`" class="design-rows__name" :title="design.name">{{ design.name }}</a></td>
                    <td class="data-table__cell--truncate design-rows__categories" :title="categoriesOf(design)">{{ categoriesOf(design) }}</td>
                    <td>
                        <StatusBadge v-if="isValidated(design)" tone="success">{{ t('designs.validatedOn', { date: formatDate(design.validatedAt) }) }}</StatusBadge>
                        <StatusBadge v-else-if="!design.current" tone="neutral" :icon="Pause">{{ t('designs.setAside') }}</StatusBadge>
                        <StatusBadge v-else-if="design.renditions.length === 0" tone="neutral">{{ t('designs.notDeclined') }}</StatusBadge>
                        <StatusBadge v-else-if="design.readyToValidate" tone="success">{{ t('designs.rows.ready') }}</StatusBadge>
                        <StatusBadge v-else tone="warning">{{ t('designs.onBench') }}</StatusBadge>
                    </td>
                </tr>
            </template>
        </template>
    </DataTable>
</template>

<style scoped>
.design-rows__col-name { width: 12rem; }
.design-rows__col-categories { width: 10rem; }
.design-rows__col-status { width: 14rem; }
.design-rows__name { font-weight: 600; }
.design-rows__categories { color: var(--color-muted); font-size: var(--font-size-md); }

.design-rows__band {
    padding: 0;
    border: none;
    background: none;
    color: inherit;
    font: inherit;
    cursor: pointer;
}

.design-rows__band:hover { text-decoration: underline; text-underline-offset: 0.1875rem; }
</style>
