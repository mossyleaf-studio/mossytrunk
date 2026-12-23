<script setup>
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Pencil, Trash2 } from '@lucide/vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import EditableList from '../ui/EditableList.vue';
import EmptyState from '../ui/EmptyState.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import CategorySelect from '../products/CategorySelect.vue';
import VariantPicker from '../products/VariantPicker.vue';
import VariantsInput from '../products/VariantsInput.vue';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useCategories } from '../../composables/useCategories.ts';

const props = defineProps({
    formats: { type: Array, required: true },
    save: { type: Function, required: true },
    remove: { type: Function, required: true },
});
const emit = defineEmits(['saved', 'removed']);
const { t } = useI18n();
const { variantsOf } = useCategories();

const empty = () => ({ name: '', categoryId: '', sellingPrice: null, variants: [], adaptations: [] });
const editingId = ref(null);
const form = reactive(empty());
const { saving, errors, run } = useFormSubmit('name');
const dirty = defineModel('dirty', { type: Boolean, default: false });
const { settle } = useFormDirty(dirty, () => form);

function edit(format) {
    editingId.value = format?.id ?? null;
    Object.assign(form, format
        ? { name: format.name, categoryId: format.categoryId, sellingPrice: format.sellingPrice, variants: [...format.variants], adaptations: [...format.adaptations] }
        : empty());
    errors.value = {};
    settle();
}

function onRemove(format) {
    return run(async () => {
        await props.remove(format.id);
        if (editingId.value === format.id) {
            edit(null);
        }
        emit('removed', format.name);
    });
}

function onSubmit() {
    return run(async () => {
        await props.save(editingId.value, { ...form, categoryId: form.categoryId || null, sellingPrice: form.sellingPrice });
        emit('saved', form.name);
        edit(null);
    });
}
</script>

<template>
    <div class="format-manager">
        <EmptyState v-if="formats.length === 0">{{ t('designs.formats.empty') }}</EmptyState>
        <EditableList v-else :items="formats" :editing-id="editingId">
            <template #default="{ item: format }">
                <div class="format-manager__summary">
                    <strong>{{ format.name }}</strong>
                    <span class="format-manager__meta">
                        {{ format.categoryName }}, <MoneyAmount :cents="format.sellingPrice" />
                        <template v-if="format.variants.length">, {{ format.variants.join(', ') }}</template>
                    </span>
                    <span v-if="format.adaptations.length" class="format-manager__meta">{{ t('designs.formats.toAdapt', { adaptations: format.adaptations.join(', ') }) }}</span>
                </div>
                <span class="format-manager__actions">
                    <IconButton :icon="Pencil" :label="t('designs.formats.edit', { name: format.name })" @click="edit(format)" />
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('designs.formats.remove', { name: format.name })"
                        :confirm-label="t('designs.formats.removeConfirm')"
                        :message="t('designs.formats.removeMessage')"
                        @confirm="onRemove(format)"
                    />
                </span>
            </template>
        </EditableList>

        <form class="format-manager__form" novalidate @submit.prevent="onSubmit">
            <fieldset class="form-lock" :disabled="saving">
                <FormErrors :errors="errors" />
                <FormSection :title="editingId ? t('designs.formats.editTitle') : t('designs.formats.newTitle')">
                    <FormRow tracks="1 2">
                        <FormField as="group" :label="t('designs.formats.category')" :error="errors.categoryId">
                            <CategorySelect v-model="form.categoryId" />
                        </FormField>
                        <FormField :label="t('designs.formats.name')" :error="errors.name">
                            <input v-model="form.name" type="text" :placeholder="t('designs.formats.namePlaceholder')">
                        </FormField>
                    </FormRow>
                    <FormField :label="t('designs.formats.sellingPrice')" :error="errors.sellingPrice">
                        <BaseMoneyField v-model="form.sellingPrice" class="control--short" />
                    </FormField>
                    <FormField as="group" :label="t('designs.formats.variants')" :error="errors.variants">
                        <VariantPicker v-model="form.variants" :options="variantsOf(form.categoryId)" :empty="form.categoryId ? null : t('products.variantPicker.chooseCategoryFirst')" />
                    </FormField>
                    <FormField as="group" :label="t('designs.formats.adaptations')" :error="errors.adaptations" :hint="t('designs.formats.adaptationsHint')">
                        <VariantsInput v-model="form.adaptations" :input-label="t('designs.formats.newAdaptation')" :placeholder="t('designs.formats.adaptationPlaceholder')" :item-label="t('designs.formats.adaptationItem')" />
                    </FormField>
                </FormSection>
                <FormActions>
                    <BaseButton v-if="editingId" variant="ghost" @click="edit(null)">{{ t('common.cancel') }}</BaseButton>
                    <BaseButton type="submit" :loading="saving">{{ editingId ? t('common.save') : t('designs.formats.add') }}</BaseButton>
                </FormActions>
            </fieldset>
        </form>
    </div>
</template>

<style scoped>
.format-manager { display: flex; flex-direction: column; gap: var(--space-5); }
.format-manager__actions { display: flex; flex-shrink: 0; gap: var(--space-3); }
.format-manager__summary { display: flex; flex-direction: column; }
.format-manager__meta { color: var(--color-muted); font-size: var(--font-size-sm); }
.format-manager__form { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
