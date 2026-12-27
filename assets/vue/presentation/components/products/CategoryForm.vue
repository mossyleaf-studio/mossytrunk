<script setup lang="ts">
import type { Committed } from '../exposed.ts';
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
import type { CategoryChangesPayload, VariantRenamingPayload } from '../../../domain/category.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { Category } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{
    category?: Category | null | undefined;
    categories: Category[];
    defaultColor: string;
    renameVariant: (id: string, renaming: VariantRenamingPayload) => Promise<unknown>;
    suggestCode: (name: string) => Promise<string>;
    submit: (payload: CategoryChangesPayload) => Promise<unknown>;
}>(), { category: null });
const emit = defineEmits<{ saved: [name: string]; cancel: []; renamed: [] }>();
const { t } = useI18n();

type CategoryFormState = Omit<CategoryChangesPayload, 'code' | 'usualPrices'> & { code: string; usualPrices: Record<string, Cents | null> };

const form = reactive<CategoryFormState>({
    name: props.category?.name ?? '',
    color: props.category?.color ?? props.defaultColor,
    code: props.category?.code ?? '',
    variants: [...(props.category?.variants ?? [])],
    archivedVariants: [...(props.category?.archivedVariants ?? [])],
    prefixesNames: props.category?.prefixesNames ?? true,
    usualPrices: { ...props.category?.usualPrices },
});
const { saving, errors, run } = useFormSubmit();
const dirty = defineModel<boolean>('dirty', { default: false });
const { rebase } = useFormDirty(dirty, () => form);
const savedVariants = ref([...(props.category?.variants ?? [])]);
const toast = useToast();
const moreOpen = ref(false);
const variantsEditor = ref<Committed | null>(null);

const codeSuggestion = useSuggestion(toRef(form, 'code'), () => form.name, props.suggestCode, { follow: !props.category });

function onCodeInput(event: Event) {
    if (!(event.target instanceof HTMLInputElement)) return;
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

const relabel = (variants: string[], from: string, to: string) => variants.map((variant) => (variant === from ? to : variant));

function movePrice(state: Pick<CategoryFormState, 'usualPrices'>, from: string, to: string) {
    const { [from]: price, ...others } = state.usualPrices;
    if (price === undefined) return;
    state.usualPrices = { ...others, [to]: price };
}

async function renameSaved(from: string, to: string) {
    if (!props.category || !savedVariants.value.includes(from)) {
        movePrice(form, from, to);
        return;
    }
    await props.renameVariant(props.category.id, { from, to });
    movePrice(form, from, to);
    rebase((saved: CategoryFormState) => {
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
    const editor = variantsEditor.value;
    if (committing || !editor) return;
    committing = true;
    const committed = await editor.commit().finally(() => (committing = false));
    if (!committed) return;
    await run(async () => {
        const usualPrices = Object.fromEntries(pricedFormats.value.flatMap((format): [string, Cents][] => {
            const price = form.usualPrices[format] ?? null;
            return price === null ? [] : [[format, price]];
        }));
        await props.submit({ ...form, usualPrices });
        emit('saved', form.name.trim());
    });
    if (errors.value['code']) {
        moreOpen.value = true;
    }
}
</script>

<template>
    <form class="category-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />

            <FormSection>
                <FormField :label="t('products.categories.name')" :error="errors['name']">
                    <input v-model="form.name" type="text" maxlength="100" :placeholder="t('products.categories.nameExample')">
                </FormField>
                <FormField as="group" :label="t('products.categories.color')" :error="errors['color']">
                    <CategoryColorPicker v-model="form.color" :categories="categories" />
                </FormField>
                <FormField as="group" :label="t('products.categories.variants.label')" :error="errors['variants']" :hint="renamesEverywhere ? t('products.categories.variants.hint') : undefined">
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
                <FormField :label="t('products.categories.code')" :error="errors['code']" :hint="t('products.categories.codeHint')">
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
