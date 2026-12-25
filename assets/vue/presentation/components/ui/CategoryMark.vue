<script setup lang="ts">
withDefaults(defineProps<{ color?: string | null | undefined }>(), { color: null });
</script>

<template>
    <span :class="['category-mark', { 'category-mark--none': !color }]" :style="color ? { background: color } : undefined" aria-hidden="true" />
</template>

<style scoped>
.category-mark {
    display: inline-block;
    flex-shrink: 0;
    width: 0.625rem;
    height: 0.625rem;
    border-radius: 50%;
}

.category-mark--none { border: 0.0625rem dashed var(--color-border-strong); }
</style>
