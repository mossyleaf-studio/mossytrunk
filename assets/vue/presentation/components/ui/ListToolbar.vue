<script setup lang="ts">
withDefaults(defineProps<{ count?: string | null | undefined; total?: string | null | undefined }>(), { count: null, total: null });
</script>

<template>
    <div class="list-toolbar">
        <slot />
        <span v-if="count" class="list-toolbar__count" role="status">{{ count }}<template v-if="total"> · <strong class="list-toolbar__total">{{ total }}</strong></template></span>
    </div>
</template>

<style scoped>
.list-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    min-height: 3.5rem;
}

.list-toolbar :deep(input[type="search"]) { flex: 0 1 16rem; min-width: 10rem; }
.list-toolbar :deep(.chip) { max-width: 100%; white-space: normal; }
.list-toolbar__total { color: var(--color-text); font-weight: 600; white-space: nowrap; }
.list-toolbar__count { margin-left: auto; color: var(--color-muted); font-size: var(--font-size-md); text-align: right; }
</style>
