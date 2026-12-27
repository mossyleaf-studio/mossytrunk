<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { ChevronDown, Tag, X } from '@lucide/vue';
import { PopoverArrow, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import BaseSelect from '../ui/BaseSelect.vue';
import CategoryMark from '../ui/CategoryMark.vue';
import VariantChoice from '../products/VariantChoice.vue';
import { targetColor, targetLabel } from '../../composables/discountWording.ts';
import { precisionOf } from '../../../domain/discountTargets.ts';
import type { DiscountTarget } from '../../../domain/discountRule.ts';
import type { TargetCategory } from '../../../domain/discountTargets.ts';
import type { ProductChoice } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{ products: ProductChoice[]; categories: TargetCategory[]; invalid?: boolean }>(), { invalid: false });
const target = defineModel<DiscountTarget>({ required: true });
const emit = defineEmits<{ remove: [] }>();
const { t } = useI18n();

const label = computed(() => targetLabel(target.value, props.categories, props.products));
const precision = computed(() => precisionOf(target.value, props.categories, props.products));
const precisable = computed(() => precision.value.collections.length > 0 || precision.value.variants.length > 0);
const collectionOptions = computed(() => [
    { value: '', label: t('discounts.form.allCollections') },
    ...precision.value.collections.map(([value, name]) => ({ value, label: name })),
]);
</script>

<template>
    <span :class="['target-chip', { 'target-chip--invalid': invalid }]">
        <CategoryMark v-if="target.kind === 'category'" :color="targetColor(target, categories, products)" />
        <Tag v-else class="target-chip__tag" size="0.875rem" aria-hidden="true" />
        <span class="target-chip__label">{{ label }}</span>
        <span v-if="target.kind === 'category'" class="target-chip__kind">{{ t('discounts.form.category') }}</span>
        <PopoverRoot v-if="precisable">
            <PopoverTrigger class="target-chip__button" :aria-label="t('discounts.form.refine', { label })">
                <ChevronDown size="0.875rem" aria-hidden="true" />
            </PopoverTrigger>
            <PopoverPortal>
                <PopoverContent class="popover target-chip__popover" align="start" :side-offset="4" :aria-label="t('discounts.form.refine', { label })">
                    <label v-if="precision.collections.length" class="target-chip__field">
                        <span class="eyebrow">{{ t('discounts.form.collection') }}</span>
                        <BaseSelect v-model="target.collectionId" :options="collectionOptions" :aria-label="t('discounts.form.collection')" />
                    </label>
                    <div v-if="precision.variants.length" class="target-chip__field">
                        <span class="eyebrow">{{ t('discounts.form.variant') }}</span>
                        <VariantChoice v-model="target.variant" :options="precision.variants" :none="t('discounts.form.allVariants')" :aria-label="t('discounts.form.variant')" />
                    </div>
                    <PopoverArrow :width="0" :height="0" />
                </PopoverContent>
            </PopoverPortal>
        </PopoverRoot>
        <button type="button" class="target-chip__button" :aria-label="t('discounts.form.removeTarget', { label })" @click="emit('remove')">
            <X size="0.875rem" aria-hidden="true" />
        </button>
    </span>
</template>

<style scoped>
.target-chip {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    max-width: 100%;
    padding: var(--space-1) var(--space-1) var(--space-1) var(--space-3);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius-pill);
    background: var(--color-bg);
    font-size: var(--font-size-md);
}

.target-chip--invalid { border-color: var(--color-danger); background: var(--color-danger-soft); color: var(--color-danger); }
.target-chip__tag { flex-shrink: 0; color: var(--color-muted); }
.target-chip__label { min-width: 0; overflow-wrap: anywhere; }
.target-chip__kind { color: var(--color-muted); font-size: var(--font-size-sm); }

.target-chip__button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.5rem;
    height: 1.5rem;
    border: none;
    border-radius: 50%;
    background: none;
    color: var(--color-muted);
    cursor: pointer;
}

.target-chip__button:hover { background: var(--color-border); color: var(--color-ink); }
</style>

<style>
.target-chip__popover { display: flex; flex-direction: column; gap: var(--space-3); width: 20rem; max-width: 90vw; padding: var(--space-3); }
.target-chip__field { display: flex; flex-direction: column; gap: var(--space-2); }
</style>
