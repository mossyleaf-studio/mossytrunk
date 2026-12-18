<script setup>
defineProps({
    count: { type: String, default: null },
});
</script>

<template>
    <div class="list-toolbar">
        <slot />
        <span v-if="count" class="list-toolbar__count" role="status">{{ count }}</span>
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
.list-toolbar__count { margin-left: auto; color: var(--color-muted); font-size: var(--font-size-md); white-space: nowrap; }

@media (min-width: 48rem) {
    .list-toolbar { flex-wrap: nowrap; }
}
</style>
