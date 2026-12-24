<script setup lang="ts">
import { computed } from 'vue';
import { ArrowDown, ArrowUp, Minus } from '@lucide/vue';

const props = defineProps<{ value: number; text: string; lowerIsBetter?: boolean }>();
const icon = computed(() => (props.value === 0 ? Minus : props.value > 0 ? ArrowUp : ArrowDown));
const tone = computed(() => {
    if (props.value === 0) return 'flat';
    return (props.value > 0) !== props.lowerIsBetter ? 'good' : 'bad';
});
</script>

<template>
    <span :class="['change-mark', 'tabular', `change-mark--${tone}`]">
        <component :is="icon" size="0.875rem" aria-hidden="true" />{{ text }}
    </span>
</template>

<style scoped>
.change-mark { display: inline-flex; align-items: center; gap: var(--space-1); font-size: var(--font-size-sm); white-space: nowrap; }
.change-mark--good { color: var(--color-success); }
.change-mark--bad { color: var(--color-danger); }
.change-mark--flat { color: var(--color-muted); }
</style>
