<script setup>
import { computed, reactive, ref, toRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import FormActions from '../ui/FormActions.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import FormError from '../ui/FormError.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import ProductTag from './ProductTag.vue';
import TypeSelect from './TypeSelect.vue';
import VariantPicker from './VariantPicker.vue';
import ServiceOptions from '../settings/ServiceOptions.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.js';
import { useProductTypes } from '../../composables/useProductTypes.js';
import { useProducts } from '../../composables/useProducts.js';
import { useSuggestion } from '../../composables/useSuggestion.js';
import { formatCents } from '../../composables/useMoney.ts';
import { mainChannelOf, otherChannelsOf } from '../../composables/useChannelPrices.js';
import { useFormDirty } from '../../composables/useFormDirty.ts';

const props = defineProps({
    product: { type: Object, default: null },
    submit: { type: Function, required: true },
    channels: { type: Array, default: () => [] },
    kind: { type: String, default: 'article' },
});
const emit = defineEmits(['saved', 'cancel']);
const { t } = useI18n();

const KIND_OPTIONS = ['article', 'supply'].map((kind) => ({ value: kind, label: `products.form.kinds.${kind}`, description: `products.form.kindHints.${kind}` }));
const emptyForm = () => ({ kind: props.kind, typeId: '', name: '', reference: '', sellingPrice: null, variants: [], lowStockThreshold: 10, channelPrices: {} });
const fromProduct = (product) => ({
    kind: product.kind,
    typeId: product.typeId ?? '',
    name: product.name,
    reference: product.reference,
    sellingPrice: product.sellingPrice,
    variants: [...product.variants],
    lowStockThreshold: product.lowStockThreshold,
    channelPrices: { ...product.channelPrices },
});
const form = reactive(props.product ? fromProduct(props.product) : emptyForm());
const { saving, errors, run } = useFormSubmit();

const isEditing = computed(() => props.product !== null);
const supply = computed(() => form.kind === 'supply');
const { types, variantsOf, allVariantsOf, load: loadTypes } = useProductTypes();
const { suggestReference } = useProducts();
const referenceSuggestion = useSuggestion(
    toRef(form, 'reference'),
    () => [form.name, form.typeId],
    ([name, typeId]) => suggestReference(name, typeId || null),
    { follow: props.product === null },
);

const type = computed(() => types.value.find((candidate) => candidate.id === form.typeId) ?? null);
const displayName = computed(() => [type.value?.prefixesNames ? type.value.name : null, form.name.trim()].filter(Boolean).join(' '));
const otherChannels = computed(() => otherChannelsOf(props.channels));
const mainChannel = computed(() => mainChannelOf(props.channels));
const moreOpen = ref(false);
const moreSummary = computed(() => [form.reference, t('products.form.lowStockSummary', { threshold: form.lowStockThreshold ?? 0 })].filter(Boolean).join(', '));

watch(() => props.kind, (kind) => {
    if (!isEditing.value) form.kind = kind;
});

const offeredBy = (typeId, variant) => allVariantsOf(typeId).some((offered) => offered.toLowerCase() === variant.toLowerCase());

watch(() => form.typeId, (typeId, previous) => {
    if (previous) {
        form.variants = form.variants.filter((variant) => offeredBy(typeId, variant));
    }
});

function onSubmit() {
    return run(async () => {
        await props.submit({
            typeId: form.typeId || null,
            name: form.name,
            reference: form.reference.trim() === '' && !isEditing.value ? null : form.reference,
            kind: form.kind,
            sellingPrice: supply.value ? null : form.sellingPrice,
            variants: form.variants,
            lowStockThreshold: form.lowStockThreshold ?? 0,
            channelPrices: supply.value ? [] : otherChannels.value.map((channel) => ({ channelId: channel.id, price: form.channelPrices[channel.id] ?? null })),
        });
        emit('saved', displayName.value);
        await loadTypes();
        if (!isEditing.value) {
            Object.assign(form, emptyForm());
            referenceSuggestion.reset(true);
        }
    });
}

const dirty = defineModel('dirty', { type: Boolean, default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="product-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormError v-if="errors.form">{{ errors.form }}</FormError>

            <ProductTag :name="displayName" :reference="form.reference" :price="supply ? null : form.sellingPrice" :variants="form.variants" :color="type?.color" />

            <FormSection>
                <FormField v-if="!isEditing" as="group" :label="t('products.form.kind')" :error="errors.kind">
                    <ServiceOptions v-model="form.kind" :options="KIND_OPTIONS" :label="t('products.form.kind')" />
                </FormField>
                <FormField as="group" :label="t('products.form.type')" :error="errors.typeId">
                    <TypeSelect v-model="form.typeId" />
                </FormField>
                <FormField :label="t('products.form.name')" :error="errors.name">
                    <input v-model="form.name" type="text" required :placeholder="t('products.form.namePlaceholder')">
                </FormField>
                <FormField v-if="!supply" :label="mainChannel ? t('products.form.mainPrice', { channel: mainChannel.name }) : t('products.form.sellingPrice')" :error="errors.sellingPrice">
                    <BaseMoneyField v-model="form.sellingPrice" class="control--short" />
                </FormField>
                <FormField
                    v-for="(channel, index) in supply ? [] : otherChannels"
                    :key="channel.id"
                    :label="t('products.form.channelPrice', { channel: channel.name })"
                    :error="errors[`channelPrices[${index}].price`]"
                    :hint="t('products.form.channelPriceHint', { channel: mainChannel?.name ?? '' })"
                >
                    <BaseMoneyField
                        :model-value="form.channelPrices[channel.id] ?? null"
                        :placeholder="formatCents(form.sellingPrice)"
                        class="control--short"
                        @update:model-value="(price) => (form.channelPrices[channel.id] = price)"
                    />
                </FormField>
                <FormField as="group" :label="t('products.form.variants')" :error="errors.variants">
                    <VariantPicker v-model="form.variants" :options="variantsOf(form.typeId)" required :empty="form.typeId ? null : t('products.variantPicker.chooseTypeFirst')" />
                </FormField>
            </FormSection>

            <FormDisclosure v-model:open="moreOpen" :title="t('products.form.more')" :summary="moreSummary">
                <FormField :label="t('products.form.reference')" :error="errors.reference" :hint="isEditing ? null : t('products.form.referenceSuggested')">
                    <input v-model="form.reference" type="text" maxlength="64" autocomplete="off" @input="referenceSuggestion.edited($event.target.value)">
                </FormField>
                <FormField as="group" :label="t('products.form.lowStockThreshold')" :error="errors.lowStockThreshold" :hint="t('products.form.lowStockThresholdHint')">
                    <BaseNumberField v-model="form.lowStockThreshold" :min="0" :label="t('products.form.lowStockThreshold')" class="control--short" />
                </FormField>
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
.product-form__fact { margin: 0; padding-top: 0.5625rem; font-size: var(--font-size-md); color: var(--color-text); }
</style>
