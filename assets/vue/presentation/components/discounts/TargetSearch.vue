<script setup lang="ts">
import { textsOr } from '../../../domain/choices.ts';
import { computed, useTemplateRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { Check, Tag } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxGroup,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxLabel,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxViewport,
} from 'reka-ui';
import TargetChip from './TargetChip.vue';
import CategoryMark from '../ui/CategoryMark.vue';
import { pickTargets, targetKey } from '../../../domain/discountTargets.ts';
import { rowKey } from '../../composables/useRowKey.ts';
import { useTypedFilter } from '../../composables/useTypedFilter.ts';
import type { DiscountTarget } from '../../../domain/discountRule.ts';
import type { TargetCategory } from '../../../domain/discountTargets.ts';
import type { ProductChoice } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{
    products: ProductChoice[];
    categories: TargetCategory[];
    label: string;
    invalidAt?: (position: number) => boolean;
}>(), { invalidAt: () => false });
const targets = defineModel<DiscountTarget[]>({ required: true });
const { t } = useI18n();

const { open, opening, search, setOpen, type, clear, matches } = useTypedFilter(() => '');
const picked = computed({
    get: () => [...new Set(targets.value.map(targetKey))],
    set: (keys: string[]) => {
        targets.value = pickTargets(targets.value, keys);
        search.value = '';
        clear();
    },
});
const held = computed(() => new Set(picked.value));
const anchor = useTemplateRef('anchor');

function remove(position: number) {
    const field = anchor.value?.$el as HTMLElement;
    const buttons = field.querySelectorAll<HTMLElement>('.target-chip > button:last-child');
    (buttons[position + 1] ?? buttons[position - 1] ?? field.querySelector('input'))?.focus({ preventScroll: true });
    targets.value.splice(position, 1);
}
const offeredCategories = computed(() => props.categories.filter((category) => (!category.archived || held.value.has(`category:${category.id}`)) && matches(category.name)));
const offeredProducts = computed(() => props.products.filter((product) => (!product.archived || held.value.has(`product:${product.id}`)) && matches(`${product.displayName} ${product.categoryName}`)));
</script>

<template>
    <ComboboxRoot :model-value="picked" @update:model-value="picked = textsOr($event, picked)" :open="open" @update:open="setOpen" multiple ignore-filter open-on-focus open-on-click :reset-search-term-on-blur="false">
        <ComboboxAnchor ref="anchor" class="control target-search">
            <TargetChip
                v-for="(target, position) in targets"
                :key="rowKey(target)"
                :model-value="target"
                @update:model-value="(updated) => (targets[position] = updated)"
                :products="products"
                :categories="categories"
                :invalid="invalidAt(position)"
                @remove="remove(position)"
            />
            <ComboboxInput v-model="search" as-child @keydown.enter.prevent :aria-label="label" @input="type">
                <input class="target-search__input" :placeholder="t('discounts.form.addTarget')">
            </ComboboxInput>
        </ComboboxAnchor>
        <ComboboxPortal>
            <ComboboxContent :key="opening" class="popover target-search__content" position="popper" :side-offset="4" aria-live="off">
                <ComboboxViewport class="target-search__viewport">
                    <ComboboxEmpty class="target-search__empty">{{ t('ui.combobox.empty') }}</ComboboxEmpty>
                    <ComboboxGroup v-if="offeredCategories.length">
                        <ComboboxLabel class="eyebrow target-search__group">{{ t('discounts.form.categories') }}</ComboboxLabel>
                        <ComboboxItem v-for="category in offeredCategories" :key="category.id" :value="`category:${category.id}`" class="popover__item">
                            <span class="target-search__option"><CategoryMark :color="category.color" /> {{ category.name }}</span>
                            <ComboboxItemIndicator class="popover__indicator"><Check size="0.875rem" aria-hidden="true" /></ComboboxItemIndicator>
                        </ComboboxItem>
                    </ComboboxGroup>
                    <ComboboxGroup v-if="offeredProducts.length">
                        <ComboboxLabel class="eyebrow target-search__group">{{ t('discounts.form.products') }}</ComboboxLabel>
                        <ComboboxItem v-for="product in offeredProducts" :key="product.id" :value="`product:${product.id}`" class="popover__item">
                            <span class="target-search__option"><Tag size="0.875rem" aria-hidden="true" /> {{ product.displayName }}</span>
                            <span class="target-search__category">{{ product.categoryName }}</span>
                            <ComboboxItemIndicator class="popover__indicator"><Check size="0.875rem" aria-hidden="true" /></ComboboxItemIndicator>
                        </ComboboxItem>
                    </ComboboxGroup>
                </ComboboxViewport>
            </ComboboxContent>
        </ComboboxPortal>
    </ComboboxRoot>
</template>

<style scoped>
.target-search { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); min-height: 2.5rem; padding: var(--space-1) var(--space-2); }
.target-search__input { flex: 1 1 10rem; min-width: 8rem; padding: var(--space-1); border: none; background: none; }
.target-search__input:focus { outline: none; }
</style>

<style>
.target-search__content { width: var(--reka-combobox-trigger-width); max-height: min(20rem, var(--reka-combobox-content-available-height)); overflow: hidden; }
.target-search__viewport { max-height: inherit; padding: var(--space-1); overflow-y: auto; }
.target-search__group { padding: var(--space-2) var(--space-3) var(--space-1); }
.target-search__empty { padding: var(--space-2) var(--space-3); color: var(--color-muted); font-size: var(--font-size-md); }
.target-search__option { display: inline-flex; align-items: center; gap: var(--space-2); min-width: 0; margin-right: auto; }
.target-search__category { color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
