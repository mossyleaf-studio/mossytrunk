<script setup>
import { computed, reactive, ref, toRef } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseSwitch from '../ui/BaseSwitch.vue';
import FormActions from '../ui/FormActions.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import FormError from '../ui/FormError.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import CategoryColorPicker from './CategoryColorPicker.vue';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useCategories } from '../../composables/useCategories.ts';
import { useSuggestion } from '../../composables/useSuggestion.ts';
import { useToast } from '../../composables/useToast.ts';

const props = defineProps({
    category: { type: Object, default: null },
    defaultColor: { type: String, required: true },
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
});
const { saving, errors, run } = useFormSubmit();
const dirty = defineModel('dirty', { type: Boolean, default: false });
useFormDirty(dirty, () => form);
const savedVariants = ref([...(props.category?.variants ?? [])]);
const toast = useToast();
const moreOpen = ref(false);

const { suggestCode, renameVariant } = useCategories();
const codeSuggestion = useSuggestion(toRef(form, 'code'), () => form.name, suggestCode, { follow: !props.category });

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

async function renameSaved(from, to) {
    if (!savedVariants.value.includes(from)) return;
    await renameVariant(props.category.id, from, to);
    savedVariants.value = savedVariants.value.map((variant) => (variant === from ? to : variant));
    toast.success(t('products.toast.variantRenamed', { from, to }));
    emit('renamed');
}

async function onSubmit() {
    await run(async () => {
        await props.submit({ ...form });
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
            <FormError v-if="errors.form">{{ errors.form }}</FormError>

            <FormSection>
                <FormField :label="t('products.categories.name')" :error="errors.name">
                    <input v-model="form.name" type="text" maxlength="100" :placeholder="t('products.categories.nameExample')">
                </FormField>
                <FormField as="group" :label="t('products.categories.color')" :error="errors.color">
                    <CategoryColorPicker v-model="form.color" />
                </FormField>
                <FormField as="group" :label="t('products.categories.variants.label')" :error="errors.variants" :hint="renamesEverywhere ? t('products.categories.variants.hint') : null">
                    <CategoryVariantsEditor v-model="form.variants" v-model:archived="form.archivedVariants" :rename="renameSaved" />
                </FormField>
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
.category-form__switch { display: flex; align-items: center; gap: var(--space-2); min-height: 2.375rem; font-size: var(--font-size-md); cursor: pointer; }
</style>
