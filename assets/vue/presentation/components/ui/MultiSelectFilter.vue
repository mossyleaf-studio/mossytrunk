<script setup lang="ts" generic="Value extends string">
import { computed, watch } from 'vue';
import { Check, ChevronDown, Minus } from '@lucide/vue';
import { ListboxContent, ListboxItem, ListboxRoot, PopoverArrow, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger, VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from './BaseButton.vue';
import CategoryMark from './CategoryMark.vue';
import type { FilterOption } from '../../composables/useProductFilters.ts';

const props = withDefaults(defineProps<{
    label: string;
    allLabel: string;
    options: (FilterOption & { value: Value })[];
    resultLabel?: string;
}>(), { resultLabel: '' });
const model = defineModel<Value[]>({ default: () => [] });
const { t } = useI18n();

const picked = computed(() => model.value.length);
const allState = computed(() => (picked.value === 0 ? true : 'indeterminate'));

watch(() => props.options, (options) => {
    if (options.length === 0) return;
    const known = new Set(options.map((option) => option.value));
    const kept = model.value.filter((value) => known.has(value));
    if (kept.length !== picked.value) model.value = kept;
}, { immediate: true });

const clear = () => { model.value = []; };
const isOffered = (value: unknown): value is Value => props.options.some((option) => option.value === value);
const pick = (values: unknown) => { model.value = Array.isArray(values) ? values.filter(isOffered) : []; };
</script>

<template>
    <PopoverRoot>
        <PopoverTrigger :class="['control', 'multi-select__trigger', { 'multi-select__trigger--picked': picked > 0 }]">
            <span class="multi-select__label">{{ label }}</span>
            <span v-if="picked > 0" class="multi-select__badge" aria-hidden="true">{{ picked }}</span>
            <VisuallyHidden v-if="picked > 0">, {{ t('ui.filter.selected', picked) }}</VisuallyHidden>
            <ChevronDown class="multi-select__chevron" size="1rem" aria-hidden="true" />
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent class="popover multi-select__content" :side-offset="4" align="start">
                <button type="button" class="multi-select__all" role="checkbox" :aria-checked="picked === 0 ? 'true' : 'mixed'" @click="clear">
                    <span class="multi-select__box multi-select__box--on" :data-state="picked === 0 ? 'checked' : 'indeterminate'">
                        <Check v-if="allState === true" size="0.75rem" :stroke-width="3" aria-hidden="true" />
                        <Minus v-else size="0.75rem" :stroke-width="3" aria-hidden="true" />
                    </span>
                    {{ t('ui.filter.allOf', { all: allLabel, count: picked === 0 ? options.length : picked, total: options.length }) }}
                </button>
                <ListboxRoot :model-value="model" @update:model-value="pick" multiple class="multi-select__list">
                    <ListboxContent class="multi-select__options">
                        <ListboxItem v-for="option in options" :key="option.value" :value="option.value" class="multi-select__option" :title="option.label">
                            <span class="multi-select__box"><Check class="multi-select__tick" size="0.75rem" :stroke-width="3" aria-hidden="true" /></span>
                            <CategoryMark v-if="option.color" :color="option.color" />
                            <span class="multi-select__text">{{ option.label }}</span>
                            <span class="multi-select__count">{{ option.count }}</span>
                        </ListboxItem>
                    </ListboxContent>
                </ListboxRoot>
                <div class="multi-select__footer">
                    <BaseButton class="multi-select__clear" variant="ghost" :disabled="picked === 0" @click="clear">{{ t('ui.filter.clear') }}</BaseButton>
                    <span class="multi-select__result">{{ resultLabel }}</span>
                </div>
                <PopoverArrow :width="0" :height="0" />
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>

<style scoped>
.multi-select__trigger {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    flex: 0 0 9rem;
    width: 9rem;
    min-height: 2.125rem;
    padding-block: var(--space-1);
    color: var(--color-text);
    cursor: pointer;
}

.multi-select__trigger--picked { border-color: var(--color-ink); }
.multi-select__label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.multi-select__chevron { margin-left: auto; flex-shrink: 0; }

.multi-select__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 var(--space-1);
    border-radius: var(--radius-pill);
    background: var(--color-ink);
    color: var(--color-surface);
    font-size: var(--font-size-xs);
    font-weight: 600;
}
</style>

<style>
.multi-select__content { width: 16rem; padding: var(--space-1); }

.multi-select__all,
.multi-select__option {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    width: 100%;
    padding: var(--space-2) var(--space-3);
    border: none;
    border-radius: var(--radius-inner);
    background: none;
    color: var(--color-text);
    font: inherit;
    text-align: left;
    cursor: pointer;
    outline: none;
}

.multi-select__all { border-bottom: 0.0625rem solid var(--color-border); border-radius: 0; font-weight: 600; }
.multi-select__all:hover,
.multi-select__all:focus-visible,
.multi-select__option[data-highlighted] { background: var(--color-bg); }

.multi-select__options { max-height: 20rem; overflow-y: auto; }

.multi-select__box {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 1.125rem;
    height: 1.125rem;
    border: 0.0625rem solid var(--color-border-strong);
    border-radius: var(--radius-sm);
    background: var(--color-surface);
    color: var(--color-on-accent);
}

.multi-select__box--on,
.multi-select__option[data-state="checked"] .multi-select__box { background: var(--color-accent); border-color: var(--color-accent); }
.multi-select__tick { visibility: hidden; }
.multi-select__option[data-state="checked"] .multi-select__tick { visibility: visible; }

.multi-select__text { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.multi-select__count { color: var(--color-muted); font-variant-numeric: tabular-nums; }

.multi-select__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-2) var(--space-3) var(--space-1);
    border-top: 0.0625rem solid var(--color-border);
    color: var(--color-muted);
    font-size: var(--font-size-md);
}
</style>
