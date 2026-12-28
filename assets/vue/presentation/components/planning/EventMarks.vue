<script setup lang="ts">
import { computed } from 'vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { estimateText, eventMark } from '../events/eventTexts.ts';
import type { EventStatus } from '../../../domain/eventApplication.ts';

const props = defineProps<{ status?: EventStatus | null | undefined; approximate?: boolean | undefined }>();
const mark = computed(() => eventMark(props.status));
const estimate = computed(() => estimateText(props.approximate));
</script>

<template>
    <StatusBadge v-if="mark" :tone="mark.tone">{{ mark.text }}</StatusBadge>
    <StatusBadge v-if="estimate">{{ estimate }}</StatusBadge>
</template>
