<script setup>
import { X } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import IconButton from './IconButton.vue';

defineProps({
    summary: { type: String, required: true },
});
const emit = defineEmits(['clear']);
const { t } = useI18n();

const root = ref(null);
let observer = null;
let host = null;

onMounted(() => {
    if (typeof ResizeObserver === 'undefined') return;
    host = root.value.closest('.modal__body') ?? document.documentElement;
    observer = new ResizeObserver(() => host.style.setProperty('--selection-bar-size', `${root.value.offsetHeight}px`));
    observer.observe(root.value);
});

onBeforeUnmount(() => {
    observer?.disconnect();
    host?.style.removeProperty('--selection-bar-size');
});
</script>

<template>
    <div ref="root" class="selection-bar" role="region" :aria-label="t('ui.selection.label')">
        <span class="selection-bar__count" role="status">{{ summary }}</span>
        <slot />
        <IconButton class="selection-bar__clear" :icon="X" :label="t('ui.selection.clear')" @click="emit('clear')" />
    </div>
</template>

<style scoped>
.selection-bar {
    position: fixed;
    bottom: calc(var(--space-4) + env(safe-area-inset-bottom));
    left: calc(var(--sidebar-width) + var(--space-4));
    right: var(--space-4);
    z-index: 2;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--space-2) var(--space-3);
    width: fit-content;
    min-height: var(--selection-bar-height);
    margin: 0 auto;
    padding: var(--space-2) var(--space-2) var(--space-2) var(--space-4);
    background: var(--color-ink);
    color: var(--color-surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    animation: rise-in var(--transition);
}

@media (max-width: 53.75rem) {
    .selection-bar { left: var(--space-4); }
}

@media (max-width: 40rem) {
    .selection-bar { width: auto; }
}

.modal__body .selection-bar {
    position: sticky;
    bottom: calc(var(--selection-bar-bottom, var(--space-4)) + env(safe-area-inset-bottom));
    left: auto;
    right: auto;
    max-width: 100%;
    margin: var(--space-4) auto 0;
}

@media (prefers-reduced-motion: reduce) {
    .selection-bar { animation: none; }
}

.selection-bar__count { font-weight: 600; }
.selection-bar :deep(button) { white-space: nowrap; }
.selection-bar :deep(.selection-bar__clear) { margin-left: auto; color: var(--color-surface); }
.selection-bar :deep(.selection-bar__clear:hover) { color: var(--color-ink); }
</style>
