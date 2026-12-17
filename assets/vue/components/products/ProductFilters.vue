<script setup>
import { Toggle, ToggleGroupItem } from 'reka-ui';
import { Archive } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import ListToolbar from '../ui/ListToolbar.vue';
import MultiSelectFilter from '../ui/MultiSelectFilter.vue';

defineProps({
    typeOptions: { type: Array, required: true },
    variantOptions: { type: Array, default: () => [] },
    archivedCount: { type: Number, default: 0 },
    count: { type: String, default: null },
    resultLabel: { type: String, default: '' },
    selecting: { type: Boolean, default: false },
});
const typeIds = defineModel('typeIds', { type: Array, default: () => [] });
const variants = defineModel('variants', { type: Array, default: () => [] });
const search = defineModel('search', { type: String, required: true });
const archived = defineModel('archived', { type: Boolean, default: false });
const kind = defineModel('kind', { type: String, required: true });
const KIND_OPTIONS = ['article', 'supply'];
const { t } = useI18n();
</script>

<template>
    <div class="product-filters">
        <ChoiceGroup v-model="kind" class="product-filters__kinds" :aria-label="t('products.filters.byKind')">
            <ToggleGroupItem v-for="option in KIND_OPTIONS" :key="option" :value="option" class="product-filters__kind">{{ t(`products.filters.kinds.${option}`) }}</ToggleGroupItem>
        </ChoiceGroup>
        <slot v-if="selecting" name="selection" />
        <ListToolbar v-else :count="count">
            <input v-model="search" class="control control--compact" type="search" :placeholder="t('products.filters.searchPlaceholder')" :aria-label="t('products.filters.searchLabel')">
            <MultiSelectFilter
                v-if="typeOptions.length > 0"
                v-model="typeIds"
                :label="t('products.filters.type')"
                :all-label="t('products.filters.allTypes')"
                :options="typeOptions"
                :result-label="resultLabel"
            />
            <MultiSelectFilter
                v-if="typeIds.length > 0 && variantOptions.length > 0"
                v-model="variants"
                :label="t('products.filters.variant')"
                :all-label="t('products.filters.allVariants')"
                :options="variantOptions"
                :result-label="resultLabel"
            />
            <Toggle v-if="archivedCount > 0 || archived" v-model="archived" class="chip chip--quiet">
                <Archive size="0.875rem" aria-hidden="true" />
                {{ t('products.filters.archived', archivedCount) }}
            </Toggle>
        </ListToolbar>
    </div>
</template>

<style scoped>
.product-filters { margin-bottom: var(--space-1); }
.product-filters__kinds { display: flex; gap: var(--space-4); border-bottom: 0.0625rem solid var(--color-border); }

.product-filters__kind {
    margin-bottom: -0.0625rem;
    padding: var(--space-2) 0;
    border: none;
    border-bottom: 0.125rem solid transparent;
    background: none;
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-md);
    cursor: pointer;
    transition: color var(--transition), border-color var(--transition);
}

.product-filters__kind:hover { color: var(--color-ink); }
.product-filters__kind[data-state="on"] { border-bottom-color: var(--color-ink); color: var(--color-ink); font-weight: 600; }
</style>
