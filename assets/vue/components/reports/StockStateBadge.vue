<script setup>
import { Ban, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import StatusBadge from '../ui/StatusBadge.vue';

defineProps({
    state: { type: String, default: null },
});

const { t } = useI18n();
const BADGES = { out: { tone: 'danger', icon: Ban }, low: { tone: 'warning', icon: TriangleAlert } };
</script>

<template>
    <StatusBadge v-if="BADGES[state]" :tone="BADGES[state].tone" :icon="BADGES[state].icon">{{ t(`reports.analysis.stock.${state}`) }}</StatusBadge>
</template>
