<script setup lang="ts">
import { computed, reactive } from 'vue';
import { Info } from '@lucide/vue';
import { PopoverArrow, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import IconButton from '../ui/IconButton.vue';
import BatchChannelPrice from './BatchChannelPrice.vue';
import PriceFormatSelect from './PriceFormatSelect.vue';
import VariantPicker from './VariantPicker.vue';
import VariantsInput from './VariantsInput.vue';
import { NO_FORMAT, UNCHANGED, channelPriceChangePayload, emptyChannelPriceChange, mainChannelOf } from '../../../domain/useChannelPrices.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { allVariantsOf, variantsOf } from '../../../domain/category.ts';
import { activeOf } from '../../../domain/product.ts';
import { holds, partsOf } from '../../../domain/variantLabel.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { Category, Product } from '../../../domain/product.ts';
import type { ProductBatchChanges } from '../../../domain/productPayload.ts';
import type { ChannelPriceChange } from '../../../domain/useChannelPrices.ts';

const props = withDefaults(defineProps<{
    count: number;
    products: Product[];
    categories: Category[];
    channels?: SalesChannel[];
    submit: (changes: ProductBatchChanges) => Promise<{ updated: number }>;
}>(), { channels: () => [] });
const emit = defineEmits<{ saved: [updated: number]; cancel: [] }>();
const { t } = useI18n();

const categoryOptions = computed(() => [
    { value: UNCHANGED, label: t('products.batch.unchanged') },
    ...activeOf(props.categories).map((category) => ({ value: category.id, label: category.name })),
]);

interface BatchFormState {
    sellingPrice: Cents | null;
    categoryId: string;
    addFormats: string[];
    addVariants: string[];
    removeVariants: string[];
    lowStockThreshold: number | null | undefined;
    channelPrice: ChannelPriceChange;
    priceSince: string | null;
    priceFormat: string;
}

const form = reactive<BatchFormState>({ sellingPrice: null, categoryId: UNCHANGED, addFormats: [], addVariants: [], removeVariants: [], lowStockThreshold: null, channelPrice: emptyChannelPriceChange(), priceSince: null, priceFormat: NO_FORMAT });
const { saving, errors, run } = useFormSubmit();

const mainChannel = computed(() => mainChannelOf(props.channels));
const priced = computed(() => props.products.some((product) => product.kind !== 'supply'));
const channelPriceable = computed(() => priced.value && props.channels.length > 0);
const channelOptions = computed(() => [{ value: UNCHANGED, label: t('products.batch.unchanged') }, ...props.channels.map((channel) => ({ value: channel.id, label: channel.name }))]);
const changeCategory = computed(() => form.categoryId !== UNCHANGED);
const union = (lists: string[][]) => [...new Set(lists.flat())];
const everyProductHas = (part: string) => props.products.every((product) => product.variants.some((existing) => holds(existing, part)));
const addable = computed(() => (changeCategory.value
    ? variantsOf(props.categories, form.categoryId)
    : union(props.products.map((product) => variantsOf(props.categories, product.categoryId)))).filter((variant) => !everyProductHas(variant)));
const removable = computed(() => union(props.products.map((product) => {
    const known = allVariantsOf(props.categories, product.categoryId);
    return [...partsOf(product.variants, known, 0), ...partsOf(product.variants, known, 1)];
})));

function onSubmit() {
    return run(async () => {
        const result = await props.submit({
            sellingPrice: form.sellingPrice,
            changeCategory: changeCategory.value,
            categoryId: changeCategory.value ? form.categoryId : null,
            addVariants: [...form.addFormats, ...form.addVariants],
            removeVariants: form.removeVariants,
            lowStockThreshold: Number.isFinite(form.lowStockThreshold) ? form.lowStockThreshold : null,
            channelPrice: channelPriceChangePayload(form.channelPrice),
            priceSince: form.priceSince,
            priceFormat: form.priceFormat === NO_FORMAT ? null : form.priceFormat,
        });
        emit('saved', result.updated);
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="product-batch-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />

            <FormSection>
                <PriceFormatSelect v-if="priced" v-model="form.priceFormat" :products="products" :error="errors['priceFormat']" />
                <FormRow v-if="priced">
                    <FormField
                        :label="mainChannel ? t('products.form.channelPrice', { channel: mainChannel.name }) : t('products.form.sellingPrice')"
                        :aside="mainChannel ? t('products.form.main') : undefined"
                        aside-below
                        :error="errors['sellingPrice']"
                    >
                        <BaseMoneyField v-model="form.sellingPrice" :placeholder="t('products.batch.unchanged')" />
                    </FormField>
                    <FormField as="group" :label="t('products.batch.priceSince')" :error="errors['priceSince']">
                        <template #aside>
                            {{ t('products.batch.priceSinceAside') }}
                            <PopoverRoot>
                                <PopoverTrigger as-child><IconButton :icon="Info" :label="t('products.batch.priceSinceInfo', { field: t('products.batch.priceSince') })" /></PopoverTrigger>
                                <PopoverPortal>
                                    <PopoverContent class="popover product-batch-form__info" side="bottom" align="end" :side-offset="4">{{ t('products.batch.priceSinceDetail') }}<PopoverArrow :width="0" :height="0" /></PopoverContent>
                                </PopoverPortal>
                            </PopoverRoot>
                        </template>
                        <BaseDatePicker :disabled="saving" :model-value="form.priceSince ?? ''" @update:model-value="form.priceSince = $event" :aria-label="t('products.batch.priceSince')" />
                    </FormField>
                </FormRow>
                <FormRow :tracks="channelPriceable ? '1 1 1' : '1 1'">
                    <FormField as="group" :label="t('products.form.lowStockThreshold')" :error="errors['lowStockThreshold']">
                        <BaseNumberField v-model="form.lowStockThreshold" :min="0" :label="t('products.form.lowStockThreshold')" :placeholder="t('products.batch.unchanged')" />
                    </FormField>
                    <FormField as="group" :label="t('products.form.category')" :error="errors['categoryId']">
                        <BaseSelect v-model="form.categoryId" :options="categoryOptions" :aria-label="t('products.batch.newCategory')" :class="{ 'product-batch-form__category--unchanged': !changeCategory }" />
                    </FormField>
                    <FormField v-if="channelPriceable" as="group" :label="t('products.channelPrice.title')" :error="errors['channelPrice.channelId']">
                        <BaseSelect v-model="form.channelPrice.target" :options="channelOptions" :aria-label="t('products.channelPrice.title')" :class="{ 'product-batch-form__category--unchanged': form.channelPrice.target === UNCHANGED }" />
                    </FormField>
                </FormRow>
                <FormField v-if="addable.length > 0 || form.addFormats.length > 0" as="group" :label="t('products.batch.addFormats')">
                    <VariantPicker v-model="form.addFormats" :options="addable" />
                </FormField>
                <FormField as="group" :label="t('products.batch.addVariants')" :error="errors['addVariants']">
                    <VariantsInput v-model="form.addVariants" :input-label="t('products.batch.addVariants')" />
                </FormField>
                <FormField v-if="removable.length > 0" as="group" :label="t('products.batch.removeVariants')" :error="errors['removeVariants']">
                    <VariantPicker v-model="form.removeVariants" :options="removable" />
                </FormField>
            </FormSection>

            <BatchChannelPrice v-if="channelPriceable && form.channelPrice.target !== UNCHANGED" v-model="form.channelPrice" :channels="channels" :products="products" :format="form.priceFormat" :errors="errors" />

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('products.batch.apply', count) }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.product-batch-form { display: flex; flex-direction: column; gap: var(--space-5); }
.product-batch-form :deep(.product-batch-form__category--unchanged) { color: var(--color-muted); }
</style>

<style>
.product-batch-form__info { max-width: 20rem; padding: var(--space-3); color: var(--color-text); font-size: var(--font-size-sm); line-height: 1.4; }
</style>
