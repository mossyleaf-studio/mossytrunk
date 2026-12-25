<script setup lang="ts">
import { computed } from 'vue';
import { Ban, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import StatusBadge from '../ui/StatusBadge.vue';
import type { StockLevel } from '../../../domain/productReport.ts';

const props = withDefaults(defineProps<{
    state?: StockLevel | null | undefined;
}>(), { state: null });

const { t } = useI18n();
const BADGES: Partial<Record<StockLevel, { tone: 'danger' | 'warning'; icon: typeof Ban }>> = { out: { tone: 'danger', icon: Ban }, low: { tone: 'warning', icon: TriangleAlert } };
const badge = computed(() => (props.state ? BADGES[props.state] : undefined));
</script>

<template>
    <StatusBadge v-if="badge" :tone="badge.tone" :icon="badge.icon">{{ t(`reports.analysis.stock.${state}`) }}</StatusBadge>
</template>
