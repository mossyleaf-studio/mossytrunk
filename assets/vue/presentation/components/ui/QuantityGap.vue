<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import StatusBadge from './StatusBadge.vue';

withDefaults(defineProps<{ gap?: number | null | undefined; surplus?: 'neutral' | 'warning' | 'danger' | 'success' }>(), { gap: null, surplus: 'warning' });
</script>

<template>
    <StatusBadge v-if="(gap ?? 0) > 0" :tone="surplus" :icon="surplus === 'warning' ? TriangleAlert : null">+{{ gap }}</StatusBadge>
    <StatusBadge v-else-if="(gap ?? 0) < 0" tone="danger">{{ gap }}</StatusBadge>
</template>
