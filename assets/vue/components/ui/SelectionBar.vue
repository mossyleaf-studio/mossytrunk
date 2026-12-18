<script setup>
import { X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import IconButton from './IconButton.vue';

defineProps({
    summary: { type: String, required: true },
});
const emit = defineEmits(['clear']);
const { t } = useI18n();
</script>

<template>
    <div class="selection-bar" role="region" :aria-label="t('ui.selection.label')">
        <span class="selection-bar__count" role="status">{{ summary }}</span>
        <slot />
        <IconButton class="selection-bar__clear" :icon="X" :label="t('ui.selection.clear')" @click="emit('clear')" />
    </div>
</template>

<style scoped>
.selection-bar {
    position: sticky;
    bottom: calc(var(--selection-bar-bottom, var(--space-4)) + env(safe-area-inset-bottom));
    z-index: 2;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--space-2) var(--space-3);
    width: fit-content;
    max-width: 100%;
    min-height: var(--selection-bar-height);
    margin: var(--space-4) auto 0;
    padding: var(--space-2) var(--space-2) var(--space-2) var(--space-4);
    background: var(--color-ink);
    color: var(--color-surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    animation: rise-in var(--transition);
}

@media (max-width: 40rem) {
    .selection-bar { width: 100%; }
}

@media (prefers-reduced-motion: reduce) {
    .selection-bar { animation: none; }
}

.selection-bar__count { font-weight: 600; }
.selection-bar :deep(button) { white-space: nowrap; }
.selection-bar :deep(.selection-bar__clear) { margin-left: auto; color: var(--color-surface); }
.selection-bar :deep(.selection-bar__clear:hover) { color: var(--color-ink); }
</style>
