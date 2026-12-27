<script setup lang="ts">
import { textOr } from '../../../domain/choices.ts';
import { computed } from 'vue';
import { Check } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import { ColorSwatchPickerItem, ColorSwatchPickerItemIndicator, ColorSwatchPickerRoot } from 'reka-ui';
import CategoryCustomColor from './CategoryCustomColor.vue';
import { availableCategoryColors } from '../../composables/useCategoryColor.ts';
import type { Category } from '../../../domain/product.ts';

const color = defineModel<string>({ required: true });
const props = defineProps<{ categories: Category[] }>();
const { t } = useI18n();

const colors = computed(() => availableCategoryColors(props.categories, color.value));
</script>

<template>
    <div class="category-color-picker">
        <ColorSwatchPickerRoot :model-value="color" @update:model-value="color = textOr($event, color)" selection-behavior="replace" class="category-color-picker__swatches" :aria-label="t('products.colors.label')">
            <ColorSwatchPickerItem
                v-for="option in colors"
                :key="option.value"
                :value="option.value"
                :aria-label="option.label"
                :title="option.label"
                class="category-color-picker__swatch"
            >
                <ColorSwatchPickerItemIndicator class="category-color-picker__check">
                    <Check size="0.875rem" :stroke-width="3" aria-hidden="true" />
                </ColorSwatchPickerItemIndicator>
            </ColorSwatchPickerItem>
        </ColorSwatchPickerRoot>
        <CategoryCustomColor :initial="color" @pick="color = $event" />
    </div>
</template>

<style scoped>
.category-color-picker { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.category-color-picker :deep(.category-color-picker__swatches) { display: contents; }

.category-color-picker__swatch {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 50%;
    background: var(--reka-color-swatch-picker-item-color);
    cursor: pointer;
    transition: box-shadow var(--transition), transform var(--transition);
}

.category-color-picker__swatch:hover { transform: scale(1.08); }
.category-color-picker__swatch[data-state='checked'] { box-shadow: 0 0 0 0.125rem var(--color-surface), 0 0 0 0.25rem var(--color-ink); }
.category-color-picker__swatch:focus-visible,
.category-color-picker__swatch[data-highlighted] { outline: 0.125rem solid var(--color-accent); outline-offset: 0.25rem; }
.category-color-picker__check { display: inline-flex; color: var(--color-on-swatch); }

@media (prefers-reduced-motion: reduce) {
    .category-color-picker__swatch { transition: none; }
    .category-color-picker__swatch:hover { transform: none; }
}
</style>
