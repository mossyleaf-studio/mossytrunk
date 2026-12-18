<script setup>
import { Pause } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { formatDate } from '../../composables/useDate.js';

defineProps({
    designs: { type: Array, required: true },
    empty: { type: String, default: null },
    resettable: { type: Boolean, default: false },
});
const emit = defineEmits(['reset']);

const { t } = useI18n();
const gabaritsOf = (design) => design.declinations.map((declination) => declination.gabarit.name).join(', ');
</script>

<template>
    <EmptyState v-if="designs.length === 0">
        {{ empty ?? t('designs.rows.empty') }}
        <BaseButton v-if="resettable" variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
    </EmptyState>
    <DataTable v-else fit fixed class="design-rows">
        <template #head>
            <tr>
                <th class="design-rows__col-name">{{ t('designs.rows.name') }}</th>
                <th>{{ t('designs.rows.gabarits') }}</th>
                <th class="design-rows__col-status">{{ t('designs.rows.status') }}</th>
            </tr>
        </template>
        <tr v-for="design in designs" :key="design.id">
            <td class="data-table__cell--truncate"><a :href="`/designs/${design.id}`" class="design-rows__name" :title="design.name">{{ design.name }}</a></td>
            <td class="data-table__cell--truncate design-rows__gabarits" :title="gabaritsOf(design)">{{ gabaritsOf(design) || t('designs.notDeclined') }}</td>
            <td>
                <StatusBadge v-if="design.status === 'validated'" tone="success">{{ t('designs.validatedOn', { date: formatDate(design.validatedAt) }) }}</StatusBadge>
                <StatusBadge v-else-if="design.current" tone="warning">{{ t('designs.onBench') }}</StatusBadge>
                <StatusBadge v-else tone="neutral" :icon="Pause">{{ t('designs.setAside') }}</StatusBadge>
            </td>
        </tr>
    </DataTable>
</template>

<style scoped>
.design-rows__col-name { width: 14rem; }
.design-rows__col-status { width: 14rem; }
.design-rows__name { font-weight: 600; }
.design-rows__gabarits { color: var(--color-muted); font-size: var(--font-size-md); }
</style>
