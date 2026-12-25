<script setup lang="ts">
import { vKeepFocus } from '../../composables/holdFocus.ts';
withDefaults(defineProps<{ action?: string | null | undefined }>(), { action: null });
const emit = defineEmits<{ action: [] }>();
</script>

<template>
    <p class="empty-state">
        <slot />
        <button v-keep-focus v-if="action" type="button" class="empty-state__action" @click="emit('action')">{{ action }}</button>
    </p>
</template>

<style scoped>
.empty-state { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }

.empty-state__action {
    margin-left: var(--space-2);
    padding: 0;
    border: none;
    background: none;
    color: var(--color-accent-strong);
    cursor: pointer;
}

.empty-state__action:hover { text-decoration: underline; text-underline-offset: 0.1875rem; }
</style>
