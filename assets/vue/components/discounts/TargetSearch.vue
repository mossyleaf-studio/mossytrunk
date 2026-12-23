<script setup>
import { computed, ref } from 'vue';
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
    useFilter,
} from 'reka-ui';
import TargetChip from './TargetChip.vue';
import CategoryMark from '../ui/CategoryMark.vue';
import { formatsOf, pickTargets, targetKey } from '../../composables/discountTargets.ts';
import { rowKey } from '../../composables/useRowKey.ts';

const props = defineProps({
    products: { type: Array, required: true },
    categories: { type: Array, required: true },
    label: { type: String, required: true },
    invalidAt: { type: Function, default: () => false },
});
const targets = defineModel({ type: Array, required: true });
const { t } = useI18n();

const search = ref('');
const picked = computed({
    get: () => [...new Set(targets.value.map(targetKey))],
    set: (keys) => {
        targets.value = pickTargets(targets.value, keys);
        search.value = '';
    },
});
const held = computed(() => new Set(picked.value));
const { contains } = useFilter({ sensitivity: 'base' });
const matches = (text) => contains(text, search.value);
const offeredCategories = computed(() => props.categories.filter((category) => (!category.archived || held.value.has(`category:${category.id}`)) && matches(category.name)));
const offeredFormats = computed(() => formatsOf(props.categories).filter((format) => (!format.category.archived || held.value.has(`format:${format.id}`)) && matches(format.name)));
const offeredProducts = computed(() => props.products.filter((product) => (!product.archived || held.value.has(`product:${product.id}`)) && matches(`${product.displayName} ${product.categoryName}`)));
</script>

<template>
    <ComboboxRoot v-model="picked" multiple ignore-filter open-on-focus open-on-click>
        <ComboboxAnchor class="control target-search">
            <TargetChip
                v-for="(target, position) in targets"
                :key="rowKey(target)"
                v-model="targets[position]"
                :products="products"
                :categories="categories"
                :invalid="invalidAt(position)"
                @remove="targets.splice(position, 1)"
            />
            <ComboboxInput v-model="search" class="target-search__input" :placeholder="t('discounts.form.addTarget')" :aria-label="label" />
        </ComboboxAnchor>
        <ComboboxPortal>
            <ComboboxContent class="popover target-search__content" position="popper" :side-offset="4">
                <ComboboxViewport class="target-search__viewport">
                    <ComboboxEmpty class="target-search__empty">{{ t('ui.combobox.empty') }}</ComboboxEmpty>
                    <ComboboxGroup v-if="offeredCategories.length">
                        <ComboboxLabel class="eyebrow target-search__group">{{ t('discounts.form.categories') }}</ComboboxLabel>
                        <ComboboxItem v-for="category in offeredCategories" :key="category.id" :value="`category:${category.id}`" class="popover__item">
                            <span class="target-search__option"><CategoryMark :color="category.color" /> {{ category.name }}</span>
                            <ComboboxItemIndicator class="popover__indicator"><Check size="0.875rem" aria-hidden="true" /></ComboboxItemIndicator>
                        </ComboboxItem>
                    </ComboboxGroup>
                    <ComboboxGroup v-if="offeredFormats.length">
                        <ComboboxLabel class="eyebrow target-search__group">{{ t('discounts.form.formats') }}</ComboboxLabel>
                        <ComboboxItem v-for="format in offeredFormats" :key="format.id" :value="`format:${format.id}`" class="popover__item">
                            <span class="target-search__option"><CategoryMark :color="format.category.color" /> {{ format.name }}</span>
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
