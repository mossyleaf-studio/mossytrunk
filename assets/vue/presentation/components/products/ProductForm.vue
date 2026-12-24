<script setup>
import { computed, reactive, ref, toRef, watch } from 'vue';
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import FormActions from '../ui/FormActions.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import CategorySelect from './CategorySelect.vue';
import VariantPicker from './VariantPicker.vue';
import VariantsInput from './VariantsInput.vue';
import { useCombinations } from '../../../composables/useCombinations.ts';
import { useFormSubmit } from '../../../composables/useFormSubmit.ts';
import { useCategories } from '../../../composables/useCategories.ts';
import { useReferenceSuggestion } from '../../../composables/useReferenceSuggestion.ts';
import { useSuggestion } from '../../../composables/useSuggestion.ts';
import { formatCents } from '../../../composables/useMoney.ts';
import { mainChannelOf, otherChannelsOf } from '../../../composables/useChannelPrices.ts';
import { hasFormat } from '../../../composables/variantLabel.ts';
import { sameVariant } from '../../../composables/useVariantStock.ts';
import { useFormDirty } from '../../../composables/useFormDirty.ts';

const props = defineProps({
    product: { type: Object, default: null },
    submit: { type: Function, required: true },
    channels: { type: Array, default: () => [] },
    kind: { type: String, default: 'article' },
});
const emit = defineEmits(['saved', 'cancel']);
const { t } = useI18n();

const KINDS = ['article', 'supply'];
const emptyForm = () => ({ kind: props.kind, categoryId: '', name: '', reference: '', sellingPrice: undefined, formatPrices: {}, variants: [], lowStockThreshold: 10, channelPrices: {} });
const fromProduct = (product) => ({
    kind: product.kind,
    categoryId: product.categoryId ?? '',
    name: product.name,
    reference: product.reference,
    sellingPrice: product.sellingPrice,
    formatPrices: {},
    variants: [...product.variants],
    lowStockThreshold: product.lowStockThreshold,
    channelPrices: Object.fromEntries((product.formats.length ? product.formats : [{ name: '', channelPrices: product.channelPrices }]).map((format) => [format.name, { ...format.channelPrices }])),
});
const combinations = useCombinations();
const { formats, options, choices, combined } = combinations;
const form = reactive({ ...(props.product ? fromProduct(props.product) : emptyForm()), variants: combinations.labels });
const { saving, errors, run } = useFormSubmit();

const isEditing = computed(() => props.product !== null);
const declared = computed(() => props.product?.designVariants ?? null);
const supply = computed(() => form.kind === 'supply');
const { categories, variantsOf, allVariantsOf, load: loadCategories } = useCategories();
const { suggestReference } = useReferenceSuggestion();
const referenceSuggestion = useSuggestion(
    toRef(form, 'reference'),
    () => [form.name, form.categoryId],
    ([name, categoryId]) => suggestReference(name, categoryId || null),
    { follow: props.product === null },
);

const category = computed(() => categories.value.find((candidate) => candidate.id === form.categoryId) ?? null);
const displayName = computed(() => [category.value?.prefixesNames ? category.value.name : null, form.name.trim()].filter(Boolean).join(' '));
const otherChannels = computed(() => otherChannelsOf(props.channels));
const mainChannel = computed(() => mainChannelOf(props.channels));
const pricedFormats = computed(() => (supply.value ? [] : formats.value.filter((format) => form.variants.some((variant) => hasFormat(variant, format)))));
const usualPrice = (format) => Object.entries(category.value?.usualPrices ?? {}).find(([name]) => sameVariant(name, format))?.[1];
const heldPrice = (format) => props.product?.formats.find((held) => sameVariant(held.name, format))?.price;
const sellingPrice = computed(() => (form.sellingPrice === undefined ? usualPrice('') ?? null : form.sellingPrice));
const formatPrice = (format) => (form.formatPrices[format] === undefined ? heldPrice(format) ?? usualPrice(format) ?? sellingPrice.value ?? props.product?.sellingPrice ?? null : form.formatPrices[format]);
const priceRows = computed(() => (pricedFormats.value.length ? pricedFormats.value : [null]).map((format, row) => ({
    format,
    key: format ?? '',
    price: format === null ? sellingPrice.value : formatPrice(format),
    first: row * otherChannels.value.length,
})));
const carriedKey = (key) => {
    const held = props.product?.formats;
    if (!held) return key;
    if (!held.length) return '';
    return key === '' ? [...held].sort((a, b) => a.price - b.price)[0].name : key;
};
const channelPricesOf = (key) => form.channelPrices[key] ?? form.channelPrices[carriedKey(key)];
const channelPriceOf = (key, channelId) => channelPricesOf(key)?.[channelId] ?? null;
const setChannelPrice = (key, channelId, price) => { form.channelPrices[key] = { ...channelPricesOf(key), [channelId]: price }; };
const setPrice = (format, price) => {
    if (format === null) form.sellingPrice = price;
    else form.formatPrices[format] = price;
};
const labelOf = (format, channel) => {
    if (format === null) return channel ? t('products.form.channelPrice', { channel: channel.name }) : t('products.form.sellingPrice');
    return channel ? t('products.form.formatChannelPrice', { channel: channel.name, format }) : t('products.form.formatPrice', { format });
};
const moreOpen = ref(false);
const summary = defineModel('summary', { type: String, default: '' });
watch(() => [displayName.value, category.value, form.variants.length], () => {
    const name = displayName.value || category.value?.name || t('products.form.summaryUncategorized');
    const count = form.variants.length;
    summary.value = `${name} · ${count ? t('products.form.summaryVariants', count) : t('products.form.summaryUnique')}`;
}, { immediate: true });
const moreSummary = computed(() => [form.reference, t('products.form.lowStockSummary', { threshold: form.lowStockThreshold ?? 0 })].filter(Boolean).join(', '));

watch(errors, (current) => {
    if (current.reference || current.lowStockThreshold) moreOpen.value = true;
});

watch(() => props.kind, (kind) => {
    if (!isEditing.value) form.kind = kind;
});

const offeredBy = (categoryId, variant) => allVariantsOf(categoryId).some((offered) => offered.toLowerCase() === variant.toLowerCase());

watch(() => form.categoryId, (categoryId, previous) => {
    if (previous) {
        formats.value = formats.value.filter((format) => offeredBy(categoryId, format));
    }
});

function onSubmit() {
    return run(async () => {
        await props.submit({
            categoryId: form.categoryId || null,
            name: form.name,
            reference: form.reference.trim() === '' && !isEditing.value ? null : form.reference,
            kind: form.kind,
            sellingPrice: supply.value || pricedFormats.value.length ? null : sellingPrice.value,
            formatPrices: Object.fromEntries(pricedFormats.value.map((format) => [format, formatPrice(format)])),
            variants: form.variants,
            lowStockThreshold: form.lowStockThreshold ?? 0,
            channelPrices: supply.value ? [] : priceRows.value.flatMap(({ format, key }) => otherChannels.value.map((channel) => ({ channelId: channel.id, format, price: channelPriceOf(key, channel.id) }))),
        });
        emit('saved', displayName.value);
        await loadCategories();
        if (!isEditing.value) {
            Object.assign(form, emptyForm());
            combinations.reset([], []);
            referenceSuggestion.reset(true);
        }
    });
}

const dirty = defineModel('dirty', { type: Boolean, default: false });
const { settle } = useFormDirty(dirty, () => form);

let seeded = props.product === null;
watch(category, (loaded) => {
    if (seeded || !loaded) return;
    seeded = true;
    combinations.reset(props.product.variants, loaded.variants, declared.value ?? []);
    settle();
}, { immediate: true });
</script>

<template>
    <form class="product-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />

            <FormSection>
                <FormField v-if="!isEditing" as="group" :label="t('products.form.kind')" :error="errors.kind" :aside="t(`products.form.kindHints.${form.kind}`)">
                    <RadioGroupRoot v-model="form.kind" class="segmented" :aria-label="t('products.form.kind')">
                        <RadioGroupItem v-for="option in KINDS" :key="option" :value="option" class="segmented__item">{{ t(`products.form.kinds.${option}`) }}</RadioGroupItem>
                    </RadioGroupRoot>
                </FormField>
                <FormRow tracks="1 2">
                    <FormField as="group" :label="t('products.form.category')" :error="errors.categoryId">
                        <CategorySelect v-model="form.categoryId" />
                    </FormField>
                    <FormField :label="t('products.form.name')" :error="errors.name">
                        <input v-model="form.name" type="text" required :placeholder="t('products.form.namePlaceholder')">
                    </FormField>
                </FormRow>
                <FormField as="group" :label="t('products.form.formats')" :error="errors.variants">
                    <VariantPicker v-model="formats" :options="variantsOf(form.categoryId)" required :empty="t(form.categoryId ? 'products.form.noFormats' : 'products.variantPicker.chooseCategoryFirst')" />
                </FormField>
                <FormField v-if="declared === null" as="group" :label="t('products.form.variants')">
                    <VariantsInput v-model="options" />
                </FormField>
                <FormField v-else-if="!formats.length" as="group" :label="t('products.form.variants')" :hint="t('products.form.designVariantsHint')">
                    <VariantPicker v-model="options" :options="declared" :empty="t('products.form.noDesignVariants')" />
                </FormField>
                <FormField v-if="combined" as="group" :label="t('products.form.combinations')" :hint="declared === null ? null : t('products.form.designVariantsHint')">
                    <VariantPicker v-model="form.variants" :options="choices" />
                </FormField>
                <template v-if="!supply">
                    <FormRow v-for="row in priceRows" :key="row.key" tracks="1 1 1">
                        <FormField
                            :label="labelOf(row.format, mainChannel)"
                            :aside="mainChannel ? t('products.form.main') : null"
                            aside-below
                            :error="row.format === null ? errors.sellingPrice : errors[`formatPrices[${row.format}]`] ?? errors.sellingPrice"
                        >
                            <BaseMoneyField :model-value="row.price" @update:model-value="(price) => setPrice(row.format, price)" />
                        </FormField>
                        <FormField
                            v-for="(channel, index) in otherChannels"
                            :key="channel.id"
                            :label="labelOf(row.format, channel)"
                            :aside="channelPriceOf(row.key, channel.id) === null ? t('products.form.followsMain', { channel: mainChannel?.name ?? '' }) : null"
                            aside-below
                            :error="errors[`channelPrices[${row.first + index}].price`]"
                        >
                            <BaseMoneyField
                                :model-value="channelPriceOf(row.key, channel.id)"
                                :placeholder="formatCents(row.price)"
                                @update:model-value="(price) => setChannelPrice(row.key, channel.id, price)"
                            />
                        </FormField>
                    </FormRow>
                </template>
            </FormSection>

            <FormDisclosure v-model:open="moreOpen" :title="t('products.form.more')" :summary="moreSummary">
                <FormRow>
                    <FormField :label="t('products.form.reference')" :error="errors.reference" :hint="isEditing ? null : t('products.form.referenceSuggested')">
                        <input v-model="form.reference" type="text" maxlength="64" autocomplete="off" @input="referenceSuggestion.edited($event.target.value)">
                    </FormField>
                    <FormField as="group" :label="t('products.form.lowStockThreshold')" :error="errors.lowStockThreshold" :hint="t('products.form.lowStockThresholdHint')">
                        <BaseNumberField v-model="form.lowStockThreshold" :min="0" :label="t('products.form.lowStockThreshold')" />
                    </FormField>
                </FormRow>
                <FormField as="group" :label="t('products.form.buyingPrice')" :hint="t('products.form.buyingPriceHint')">
                    <p class="product-form__fact">
                        <MoneyAmount v-if="isEditing && product.buyingPrice > 0" :cents="product.buyingPrice" />
                        <template v-else>{{ t('products.form.notBoughtYet') }}</template>
                    </p>
                </FormField>
            </FormDisclosure>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t(`products.form.${isEditing ? 'save' : 'add'}${supply ? 'Supply' : ''}`) }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.product-form { display: flex; flex-direction: column; gap: var(--space-5); }
.product-form__fact { margin: 0; font-size: var(--font-size-md); color: var(--color-text); }
</style>
