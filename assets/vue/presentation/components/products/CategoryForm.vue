<script setup>
import { computed, reactive, ref, toRef } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseSwitch from '../ui/BaseSwitch.vue';
import FormActions from '../ui/FormActions.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import CategoryColorPicker from './CategoryColorPicker.vue';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useSuggestion } from '../../../application/useSuggestion.ts';
import { useToast } from '../../../application/useToast.ts';

const props = defineProps({
    category: { type: Object, default: null },
    categories: { type: Array, required: true },
    defaultColor: { type: String, required: true },
    renameVariant: { type: Function, required: true },
    suggestCode: { type: Function, required: true },
    submit: { type: Function, required: true },
});
const emit = defineEmits(['saved', 'cancel', 'renamed']);
const { t } = useI18n();

const form = reactive({
    name: props.category?.name ?? '',
    color: props.category?.color ?? props.defaultColor,
    code: props.category?.code ?? '',
    variants: [...(props.category?.variants ?? [])],
    archivedVariants: [...(props.category?.archivedVariants ?? [])],
    prefixesNames: props.category?.prefixesNames ?? true,
    usualPrices: { ...props.category?.usualPrices },
});
const { saving, errors, run } = useFormSubmit();
const dirty = defineModel('dirty', { type: Boolean, default: false });
const { rebase } = useFormDirty(dirty, () => form);
const savedVariants = ref([...(props.category?.variants ?? [])]);
const toast = useToast();
const moreOpen = ref(false);
const variantsEditor = ref(null);

const codeSuggestion = useSuggestion(toRef(form, 'code'), () => form.name, props.suggestCode, { follow: !props.category });

function onCodeInput(event) {
    form.code = event.target.value.toUpperCase();
    codeSuggestion.edited(form.code);
}

const categoryName = computed(() => form.name.trim() || t('products.categories.exampleCategory'));
const example = computed(() => (form.prefixesNames
    ? t('products.categories.prefixedExample', { category: categoryName.value })
    : t('products.categories.plainExample')));
const exampleName = computed(() => (form.prefixesNames
    ? `${categoryName.value} ${t('products.categories.exampleProduct')}`
    : t('products.categories.exampleProduct')));
const moreSummary = computed(() => [form.code, t('products.categories.displayedAs', { name: exampleName.value })].filter(Boolean).join(', '));
const renamesEverywhere = computed(() => props.category !== null && savedVariants.value.length > 0);

const pricedFormats = computed(() => (form.variants.length ? form.variants : ['']));

const relabel = (variants, from, to) => variants.map((variant) => (variant === from ? to : variant));

function movePrice(state, from, to) {
    if (state.usualPrices[from] === undefined) return;
    const { [from]: price, ...others } = state.usualPrices;
    state.usualPrices = { ...others, [to]: price };
}

async function renameSaved(from, to) {
    if (!savedVariants.value.includes(from)) {
        movePrice(form, from, to);
        return;
    }
    await props.renameVariant(props.category.id, { from, to });
    movePrice(form, from, to);
    rebase((saved) => {
        movePrice(saved, from, to);
        saved.variants = relabel(saved.variants, from, to);
        saved.archivedVariants = relabel(saved.archivedVariants, from, to);
    });
    savedVariants.value = relabel(savedVariants.value, from, to);
    toast.success(t('products.toast.variantRenamed', { from, to }));
    emit('renamed');
}

let committing = false;

async function onSubmit() {
    if (committing) return;
    committing = true;
    const committed = await variantsEditor.value.commit().finally(() => (committing = false));
    if (!committed) return;
    await run(async () => {
        const usualPrices = Object.fromEntries(pricedFormats.value.map((format) => [format, form.usualPrices[format] ?? null]).filter(([, price]) => price !== null));
        await props.submit({ ...form, usualPrices });
        emit('saved', form.name.trim());
    });
    if (errors.value.code) {
        moreOpen.value = true;
    }
}
</script>

<template>
    <form class="category-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />

            <FormSection>
                <FormField :label="t('products.categories.name')" :error="errors.name">
                    <input v-model="form.name" type="text" maxlength="100" :placeholder="t('products.categories.nameExample')">
                </FormField>
                <FormField as="group" :label="t('products.categories.color')" :error="errors.color">
                    <CategoryColorPicker v-model="form.color" :categories="categories" />
                </FormField>
                <FormField as="group" :label="t('products.categories.variants.label')" :error="errors.variants" :hint="renamesEverywhere ? t('products.categories.variants.hint') : null">
                    <CategoryVariantsEditor ref="variantsEditor" v-model="form.variants" v-model:archived="form.archivedVariants" :rename="renameSaved" />
                </FormField>
                <FormRow tracks="1 1 1">
                    <FormField
                        v-for="(format, index) in pricedFormats"
                        :key="index ? format : ''"
                        :label="format ? t('products.categories.usualFormatPrice', { format }) : t('products.categories.usualPrice')"
                        :error="errors[`usualPrices[${format}]`]"
                    >
                        <BaseMoneyField :model-value="form.usualPrices[format] ?? null" @update:model-value="(price) => (form.usualPrices[format] = price)" />
                    </FormField>
                </FormRow>
                <p class="category-form__hint">{{ t('products.categories.usualPriceHint') }}</p>
            </FormSection>

            <FormDisclosure v-model:open="moreOpen" :title="t('products.categories.more')" :summary="moreSummary">
                <FormField :label="t('products.categories.code')" :error="errors.code" :hint="t('products.categories.codeHint')">
                    <input v-model="form.code" type="text" maxlength="8" autocomplete="off" class="category-form__code control--short" @input="onCodeInput">
                </FormField>
                <FormField as="group" :label="t('products.categories.display')" :hint="example">
                    <label class="category-form__switch"><BaseSwitch v-model="form.prefixesNames" /> {{ t('products.categories.prefixesNames') }}</label>
                </FormField>
            </FormDisclosure>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ category ? t('products.categories.save') : t('products.categories.create') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.category-form { display: flex; flex-direction: column; gap: var(--space-5); }
.category-form__code { text-transform: uppercase; }
.category-form__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.category-form__switch { display: flex; align-items: center; gap: var(--space-2); min-height: 2.375rem; font-size: var(--font-size-md); cursor: pointer; }
</style>
