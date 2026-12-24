<script setup>
import { computed, reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import { ToggleGroupItem, ToggleGroupRoot } from 'reka-ui';
import BaseButton from '../ui/BaseButton.vue';
import CreatableSelect from '../ui/CreatableSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import VariantsInput from '../products/VariantsInput.vue';
import { useFormSubmit } from '../../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../../composables/useFormDirty.ts';

const props = defineProps({
    design: { type: Object, default: null },
    collections: { type: Array, required: true },
    categories: { type: Array, default: () => [] },
    collectionId: { type: String, default: '' },
    submit: { type: Function, required: true },
    createCollection: { type: Function, required: true },
});
const emit = defineEmits(['saved', 'cancel']);
const { t } = useI18n();

const form = reactive(props.design
    ? { name: props.design.name, collectionId: props.design.collection?.id ?? '', notes: props.design.notes ?? '' }
    : { name: '', collectionId: props.collectionId, notes: '', categoryIds: [], variants: [] });
const { saving, errors, run } = useFormSubmit('name');

const collectionOptions = computed(() => [{ value: '', label: t('designs.noCollection') }, ...props.collections.map((c) => ({ value: c.id, label: c.name }))]);

function onSubmit() {
    return run(async () => {
        const result = await props.submit({ name: form.name, collectionId: form.collectionId || null, notes: form.notes || null, categoryIds: form.categoryIds, variants: form.variants });
        emit('saved', { name: form.name, id: result?.id ?? props.design?.id });
    });
}

const dirty = defineModel('dirty', { type: Boolean, default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="design-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <FormField :label="t('designs.form.name')" :error="errors.name" :aside="t('designs.form.nameHint')">
                    <input v-model="form.name" type="text">
                </FormField>
                <FormField as="group" :label="t('designs.form.collection')" :error="errors.collectionId" optional>
                    <CreatableSelect
                        v-model="form.collectionId"
                        :options="collectionOptions"
                        :create="createCollection"
                        :label="t('designs.form.collection')"
                        :placeholder="t('designs.noCollection')"
                        :create-label="t('designs.form.newCollection')"
                        :name-label="t('designs.form.newCollectionName')"
                        :name-placeholder="t('designs.form.newCollectionPlaceholder')"
                    />
                </FormField>
                <FormField v-if="!design && categories.length" as="group" :label="t('designs.form.declineOn')" optional>
                    <ToggleGroupRoot v-model="form.categoryIds" type="multiple" class="design-form__categories" :aria-label="t('designs.form.categories')">
                        <ToggleGroupItem v-for="category in categories" :key="category.id" :value="category.id" class="chip chip--accent chip--name">{{ category.name }}</ToggleGroupItem>
                    </ToggleGroupRoot>
                </FormField>
                <FormField v-if="!design" as="group" :label="t('designs.form.variants')" :error="errors.variants" :hint="t('designs.form.variantsHint')" optional>
                    <VariantsInput v-model="form.variants" />
                </FormField>
                <FormField :label="t('designs.form.notes')" :error="errors.notes" optional>
                    <textarea v-model="form.notes" rows="3" :placeholder="t('designs.form.notesPlaceholder')" />
                </FormField>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ design ? t('designs.form.save') : t('designs.form.start') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.design-form { display: flex; flex-direction: column; gap: var(--space-5); }
.design-form__categories { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-top: 0.125rem; }
</style>
