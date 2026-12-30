<script setup lang="ts">
import { CircleAlert, CircleCheck, TriangleAlert } from '@lucide/vue';

withDefaults(defineProps<{ tone?: 'warning' | 'danger' | 'success'; as?: string; icon?: boolean }>(), { tone: 'warning', as: 'p', icon: true });

const ICONS = { warning: TriangleAlert, danger: CircleAlert, success: CircleCheck };
</script>

<template>
    <component :is="as" :class="['notice', `notice--${tone}`]">
        <component :is="ICONS[tone]" v-if="icon" class="notice__icon" size="1rem" aria-hidden="true" />
        <span class="notice__text"><slot /></span>
        <span v-if="$slots['action']" class="notice__action"><slot name="action" /></span>
    </component>
</template>

<style scoped>
.notice {
    display: flex;
    align-items: flex-start;
    gap: var(--space-2);
    min-height: 2.5rem;
    margin: 0;
    padding: var(--space-2) var(--space-3);
    border-radius: var(--radius);
}

.notice__icon { flex: none; margin-top: var(--space-1); }
.notice__text { flex: 1; min-width: 0; }
.notice__action { flex: none; margin-left: auto; font-weight: 600; white-space: nowrap; }
.notice__action :deep(a) { color: inherit; }
.notice--danger { background: var(--color-danger-soft); color: var(--color-danger); }
.notice--warning { background: var(--color-warning-soft); color: var(--color-warning); }
.notice--success { background: var(--color-accent-soft); color: var(--color-accent-strong); }
</style>
