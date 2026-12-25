<script setup lang="ts">
import { computed } from 'vue';
import { formatCents } from '../../../i18n/useMoney.ts';

const props = withDefaults(defineProps<{ cents: number; signed?: boolean; currency?: string }>(), { signed: false, currency: 'EUR' });

const formatted = computed(() => formatCents(props.cents, props.currency));
</script>

<template>
    <span :class="['money', 'tabular', { 'money--negative': signed && cents < 0, 'money--positive': signed && cents > 0 }]">{{ formatted }}</span>
</template>

<style scoped>
.money { white-space: nowrap; }
.money--negative { color: var(--color-danger); }
.money--positive { color: var(--color-success); }
</style>
