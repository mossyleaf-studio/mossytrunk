<script setup>
import { computed } from 'vue';
import { Pause } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import ProgressBar from '../ui/ProgressBar.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { formatDate } from '../../composables/useDate.ts';
import { isValidated } from '../../composables/useDesignFilters.ts';

const props = defineProps({
    designs: { type: Array, default: () => [] },
    groups: { type: Array, default: null },
    empty: { type: String, default: null },
    resettable: { type: Boolean, default: false },
});
const emit = defineEmits(['reset', 'open']);

const { t } = useI18n();
const sections = computed(() => props.groups ?? [{ key: '', name: null, designs: props.designs }]);
const isEmpty = computed(() => sections.value.every((section) => section.designs.length === 0));
const gabaritsOf = (design) => design.declinations.map((declination) => declination.gabarit.name).join(', ');
const remaining = (design) => design.adaptationsTotal - design.adaptationsDone;
const isDeclined = (design) => design.declinations.length > 0;
const isReady = (design) => isDeclined(design) && remaining(design) === 0;
const percent = (design) => (design.adaptationsTotal === 0 ? 100 : (design.adaptationsDone / design.adaptationsTotal) * 100);
const progressOf = (design) => {
    if (isValidated(design)) return '';
    if (!isDeclined(design)) return t('designs.notDeclined');
    return isReady(design) ? t('designs.workbench.ready') : t('designs.workbench.remaining', remaining(design));
};
</script>

<template>
    <EmptyState v-if="isEmpty">
        {{ empty ?? t('designs.rows.empty') }}
        <BaseButton v-if="resettable" variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
    </EmptyState>
    <DataTable v-else fit fixed class="design-rows">
        <template #head>
            <tr>
                <th class="design-rows__col-name">{{ t('designs.rows.name') }}</th>
                <th class="design-rows__col-gabarits">{{ t('designs.rows.gabarits') }}</th>
                <th class="design-rows__col-progress">{{ t('designs.rows.progress') }}</th>
                <th class="design-rows__col-status">{{ t('designs.rows.status') }}</th>
            </tr>
        </template>
        <template v-for="section in sections" :key="section.key">
            <tr v-if="groups" class="data-table__band">
                <td colspan="4"><button type="button" class="design-rows__band" @click="emit('open', section.key)">{{ section.name }}</button></td>
            </tr>
            <tr v-for="design in section.designs" :key="design.id">
                <td class="data-table__cell--truncate"><a :href="`/designs/${design.id}`" class="design-rows__name" :title="design.name">{{ design.name }}</a></td>
                <td class="data-table__cell--truncate design-rows__gabarits" :title="gabaritsOf(design)">{{ gabaritsOf(design) }}</td>
                <td class="data-table__cell--truncate design-rows__progress" :title="progressOf(design)">
                    <ProgressBar v-if="isDeclined(design) && !isValidated(design)" :percent="percent(design)" :label="t('designs.workbench.progress', { name: design.name })" class="design-rows__bar" />
                    {{ progressOf(design) }}
                </td>
                <td>
                    <StatusBadge v-if="isValidated(design)" tone="success">{{ t('designs.validatedOn', { date: formatDate(design.validatedAt) }) }}</StatusBadge>
                    <StatusBadge v-else-if="!design.current" tone="neutral" :icon="Pause">{{ t('designs.setAside') }}</StatusBadge>
                    <StatusBadge v-else-if="isReady(design)" tone="success">{{ t('designs.rows.ready') }}</StatusBadge>
                    <StatusBadge v-else tone="warning">{{ t('designs.onBench') }}</StatusBadge>
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.design-rows__col-name { width: 12rem; }
.design-rows__col-gabarits { width: 10rem; }
.design-rows__col-progress { width: 11rem; }
.design-rows__col-status { width: 14rem; }
.design-rows__name { font-weight: 600; }
.design-rows__gabarits { color: var(--color-muted); font-size: var(--font-size-md); }
.design-rows__progress { color: var(--color-muted); font-size: var(--font-size-md); }
.design-rows__bar { --progress-height: 0.25rem; display: block; width: auto; }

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
