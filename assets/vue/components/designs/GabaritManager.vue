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
import TypeSelect from '../products/TypeSelect.vue';
import VariantPicker from '../products/VariantPicker.vue';
import VariantsInput from '../products/VariantsInput.vue';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.js';
import { useProductTypes } from '../../composables/useProductTypes.js';

const props = defineProps({
    gabarits: { type: Array, required: true },
    save: { type: Function, required: true },
    remove: { type: Function, required: true },
});
const emit = defineEmits(['saved', 'removed']);
const { t } = useI18n();
const { variantsOf } = useProductTypes();

const empty = () => ({ name: '', typeId: '', sellingPrice: null, variants: [], adaptations: [] });
const editingId = ref(null);
const form = reactive(empty());
const { saving, errors, run } = useFormSubmit('name');
const dirty = defineModel('dirty', { type: Boolean, default: false });
const { settle } = useFormDirty(dirty, () => form);

function edit(gabarit) {
    editingId.value = gabarit?.id ?? null;
    Object.assign(form, gabarit
        ? { name: gabarit.name, typeId: gabarit.typeId, sellingPrice: gabarit.sellingPrice, variants: [...gabarit.variants], adaptations: [...gabarit.adaptations] }
        : empty());
    errors.value = {};
    settle();
}

function onRemove(gabarit) {
    return run(async () => {
        await props.remove(gabarit.id);
        if (editingId.value === gabarit.id) {
            edit(null);
        }
        emit('removed', gabarit.name);
    });
}

function onSubmit() {
    return run(async () => {
        await props.save(editingId.value, { ...form, typeId: form.typeId || null, sellingPrice: form.sellingPrice });
        emit('saved', form.name);
        edit(null);
    });
}
</script>

<template>
    <div class="gabarit-manager">
        <EmptyState v-if="gabarits.length === 0">{{ t('designs.gabarits.empty') }}</EmptyState>
        <EditableList v-else :items="gabarits" :editing-id="editingId">
            <template #default="{ item: gabarit }">
                <div class="gabarit-manager__summary">
                    <strong>{{ gabarit.name }}</strong>
                    <span class="gabarit-manager__meta">
                        {{ gabarit.typeName }}, <MoneyAmount :cents="gabarit.sellingPrice" />
                        <template v-if="gabarit.variants.length">, {{ gabarit.variants.join(', ') }}</template>
                    </span>
                    <span v-if="gabarit.adaptations.length" class="gabarit-manager__meta">{{ t('designs.gabarits.toAdapt', { adaptations: gabarit.adaptations.join(', ') }) }}</span>
                </div>
                <span class="gabarit-manager__actions">
                    <IconButton :icon="Pencil" :label="t('designs.gabarits.edit', { name: gabarit.name })" @click="edit(gabarit)" />
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('designs.gabarits.remove', { name: gabarit.name })"
                        :confirm-label="t('designs.gabarits.removeConfirm')"
                        :message="t('designs.gabarits.removeMessage')"
                        @confirm="onRemove(gabarit)"
                    />
                </span>
            </template>
        </EditableList>

        <form class="gabarit-manager__form" novalidate @submit.prevent="onSubmit">
            <fieldset class="form-lock" :disabled="saving">
                <FormErrors :errors="errors" />
                <FormSection :title="editingId ? t('designs.gabarits.editTitle') : t('designs.gabarits.newTitle')">
                    <FormRow tracks="1 2">
                        <FormField as="group" :label="t('designs.gabarits.type')" :error="errors.typeId">
                            <TypeSelect v-model="form.typeId" />
                        </FormField>
                        <FormField :label="t('designs.gabarits.name')" :error="errors.name">
                            <input v-model="form.name" type="text" :placeholder="t('designs.gabarits.namePlaceholder')">
                        </FormField>
                    </FormRow>
                    <FormField :label="t('designs.gabarits.sellingPrice')" :error="errors.sellingPrice">
                        <BaseMoneyField v-model="form.sellingPrice" class="control--short" />
                    </FormField>
                    <FormField as="group" :label="t('designs.gabarits.variants')" :error="errors.variants">
                        <VariantPicker v-model="form.variants" :options="variantsOf(form.typeId)" :empty="form.typeId ? null : t('products.variantPicker.chooseTypeFirst')" />
                    </FormField>
                    <FormField as="group" :label="t('designs.gabarits.adaptations')" :error="errors.adaptations" :hint="t('designs.gabarits.adaptationsHint')">
                        <VariantsInput v-model="form.adaptations" :input-label="t('designs.gabarits.newAdaptation')" :placeholder="t('designs.gabarits.adaptationPlaceholder')" :item-label="t('designs.gabarits.adaptationItem')" />
                    </FormField>
                </FormSection>
                <FormActions>
                    <BaseButton v-if="editingId" variant="ghost" @click="edit(null)">{{ t('common.cancel') }}</BaseButton>
                    <BaseButton type="submit" :loading="saving">{{ editingId ? t('common.save') : t('designs.gabarits.add') }}</BaseButton>
                </FormActions>
            </fieldset>
        </form>
    </div>
</template>

<style scoped>
.gabarit-manager { display: flex; flex-direction: column; gap: var(--space-5); }
.gabarit-manager__actions { display: flex; flex-shrink: 0; gap: var(--space-3); }
.gabarit-manager__summary { display: flex; flex-direction: column; }
.gabarit-manager__meta { color: var(--color-muted); font-size: var(--font-size-sm); }
.gabarit-manager__form { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
