<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'warning' | 'danger'; as?: string }>(), { tone: 'warning', as: 'div' });
</script>

<template>
    <component :is="as" :class="['callout', `callout--${tone}`]"><slot /></component>
</template>

<style scoped>
.callout {
    display: flex;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    border-radius: var(--radius);
    background: var(--callout-soft);
}

.callout--warning { --callout-soft: var(--color-warning-soft); }
.callout--danger { --callout-soft: var(--color-danger-soft); }
</style>
