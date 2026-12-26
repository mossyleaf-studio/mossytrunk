<script setup lang="ts">
import { X } from '@lucide/vue';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import IconButton from './IconButton.vue';
import { holdActive } from '../../composables/holdFocus.ts';
import { slideThrough } from '../../composables/slide.ts';

const props = defineProps<{ open: boolean; summary: string }>();
const emit = defineEmits<{ clear: [] }>();
const { t } = useI18n();

const root = ref<HTMLElement | null>(null);
const mounted = ref(props.open);
let observer: ResizeObserver | null = null;
let host: HTMLElement | null = null;
let stamp = 0;
const contentKey = () => (props.open ? ++stamp : stamp);

function forgetSize() {
    observer?.disconnect();
    host?.style.removeProperty('--selection-bar-size');
}

watch(root, (bar) => {
    if (!bar || typeof ResizeObserver === 'undefined') return;
    observer?.disconnect();
    const scroller = bar.closest<HTMLElement>('.modal__body') ?? document.documentElement;
    host = scroller;
    observer = new ResizeObserver(() => scroller.style.setProperty('--selection-bar-size', `${bar.offsetHeight}px`));
    observer.observe(bar);
}, { flush: 'post' });

function moversAround(bar: HTMLElement) {
    const modal = bar.closest('.modal__body');
    if (!modal) return [...bar.closest('.app-layout__main')?.children ?? []] as HTMLElement[];
    const movers: HTMLElement[] = [];
    for (let node: Element = bar; node !== modal && node.parentElement; node = node.parentElement) {
        movers.push(...[...node.parentElement.children].filter((sibling) => sibling !== node) as HTMLElement[]);
    }
    return movers;
}

async function leave() {
    const bar = root.value;
    if (!bar) return;
    const restore = bar.contains(document.activeElement) ? holdActive() : null;
    await nextTick();
    restore?.();
    await Promise.allSettled((bar.getAnimations?.() ?? []).map((animation) => animation.finished));
    if (props.open || root.value !== bar) return;
    const movers = moversAround(bar);
    await slideThrough(null, () => {
        forgetSize();
        mounted.value = false;
    }, () => movers.filter((element) => element !== bar && element.isConnected));
}

watch(() => props.open, (open) => {
    if (open) mounted.value = true;
    else void leave();
});

onBeforeUnmount(forgetSize);
</script>

<template>
    <div v-if="mounted || open" ref="root" :class="['selection-bar', { 'selection-bar-leave-active': !open }]" :inert="!open" role="region" :aria-label="t('ui.selection.label')">
        <div v-memo="[contentKey()]" class="selection-bar__content">
            <span class="selection-bar__count" role="status">{{ summary }}</span>
            <slot />
            <IconButton class="selection-bar__clear" :icon="X" :label="t('ui.selection.clear')" @click="emit('clear')" />
        </div>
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
    transition: transform var(--duration-140) var(--ease-out), opacity var(--duration-140) var(--ease-out);
}

.selection-bar-leave-active { transform: translateY(0.5rem) scale(0.98); opacity: 0; pointer-events: none; }

.selection-bar__content { display: contents; }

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
    .selection-bar { animation: none; transition: none; }
}

.selection-bar__count { font-weight: 600; }
.selection-bar :deep(button) { white-space: nowrap; }
.selection-bar :deep(.selection-bar__clear) { margin-left: auto; color: var(--color-surface); }
.selection-bar :deep(.selection-bar__clear:hover) { color: var(--color-ink); }
</style>
