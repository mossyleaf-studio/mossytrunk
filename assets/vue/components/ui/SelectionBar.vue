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
    top: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--space-2) var(--space-3);
    min-height: 3.5rem;
    padding: var(--space-2) var(--space-2) var(--space-2) var(--space-4);
    background: var(--color-ink);
    color: var(--color-surface);
    border-radius: var(--radius);
}

.selection-bar__count { font-weight: 600; white-space: nowrap; }
.selection-bar :deep(button) { white-space: nowrap; }
.selection-bar :deep(.selection-bar__clear) { margin-left: auto; color: var(--color-surface); }
.selection-bar :deep(.selection-bar__clear:hover) { color: var(--color-ink); }
</style>
