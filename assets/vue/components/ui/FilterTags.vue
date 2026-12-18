<script setup>
import { X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import IconButton from './IconButton.vue';
import TypeMark from './TypeMark.vue';

defineProps({
    tags: { type: Array, required: true },
});
const emit = defineEmits(['remove', 'clear']);
const { t } = useI18n();

const text = (tag) => t('ui.filter.tag', { filter: tag.filter, value: tag.label });
</script>

<template>
    <div v-if="tags.length > 0 || $slots.default" class="filter-tags">
        <ul class="filter-tags__list" :aria-label="t('ui.filter.tags')">
            <li v-for="tag in tags" :key="`${tag.filter}:${tag.value}`" class="filter-tags__tag" :title="text(tag)">
                <TypeMark v-if="tag.color" :color="tag.color" />
                <span class="filter-tags__text">{{ text(tag) }}</span>
                <IconButton class="filter-tags__remove" :icon="X" :label="t('ui.filter.remove', { label: text(tag) })" @click="emit('remove', tag)" />
            </li>
            <li v-if="tags.length > 0"><button type="button" class="filter-tags__clear" @click="emit('clear')">{{ t('ui.filter.clearAll') }}</button></li>
        </ul>
        <div v-if="$slots.default" class="filter-tags__extra"><slot /></div>
    </div>
</template>

<style scoped>
.filter-tags { display: flex; align-items: center; gap: var(--space-3); padding-bottom: var(--space-3); }
.filter-tags__list { display: flex; flex: 1; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.filter-tags__extra { display: flex; flex-shrink: 0; gap: var(--space-2); margin-left: auto; }

.filter-tags__tag {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    max-width: 16rem;
    height: 1.75rem;
    padding: 0 var(--space-1) 0 var(--space-3);
    border: 0.0625rem solid var(--color-border-strong);
    border-radius: var(--radius-pill);
    background: var(--color-surface);
    font-size: var(--font-size-sm);
}

.filter-tags__text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.filter-tags__tag :deep(.filter-tags__remove) { width: 1.375rem; height: 1.375rem; border-radius: var(--radius-pill); }

.filter-tags__clear {
    padding: 0;
    border: none;
    background: none;
    color: var(--color-accent-strong);
    font: inherit;
    font-size: var(--font-size-sm);
    text-decoration: underline;
    cursor: pointer;
}
</style>
