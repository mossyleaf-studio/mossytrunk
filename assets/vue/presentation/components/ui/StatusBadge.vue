<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Check, Circle, Clock, TriangleAlert } from '@lucide/vue';

const props = withDefaults(defineProps<{ tone?: 'neutral' | 'warning' | 'danger' | 'success'; icon?: Component | false | null | undefined }>(), { tone: 'neutral', icon: null });

const DEFAULT_ICONS = { neutral: Circle, warning: Clock, danger: TriangleAlert, success: Check };
const drawn = computed(() => (props.icon === false ? null : props.icon ?? DEFAULT_ICONS[props.tone]));
</script>

<template>
    <span :class="['status-badge', `status-badge--${tone}`]">
        <component :is="drawn" v-if="drawn" size="0.75rem" :stroke-width="2" aria-hidden="true" />
        <slot />
    </span>
</template>

<style scoped>
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    height: 1.25rem;
    padding: 0 var(--space-2);
    border-radius: var(--radius-pill);
    background: var(--color-bg);
    color: var(--color-muted);
    font-size: var(--font-size-xs);
    font-weight: 500;
    white-space: nowrap;
}

.status-badge svg { flex-shrink: 0; }
.status-badge--warning { background: var(--color-warning-soft); color: var(--color-warning); }
.status-badge--danger { background: var(--color-danger-soft); color: var(--color-danger); }
.status-badge--success { background: var(--color-success-soft); color: var(--color-success); }
</style>
