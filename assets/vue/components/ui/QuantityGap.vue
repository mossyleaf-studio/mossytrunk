<script setup>
import { TriangleAlert } from '@lucide/vue';
import StatusBadge from './StatusBadge.vue';

defineProps({
    gap: { type: Number, default: null },
    surplus: { type: String, default: 'warning' },
});
</script>

<template>
    <StatusBadge v-if="gap > 0" :tone="surplus" :icon="surplus === 'warning' ? TriangleAlert : null">+{{ gap }}</StatusBadge>
    <StatusBadge v-else-if="gap < 0" tone="danger">{{ gap }}</StatusBadge>
</template>
