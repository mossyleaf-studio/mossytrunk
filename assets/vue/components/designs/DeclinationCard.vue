<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Pencil, Trash2 } from '@lucide/vue';
import { useMutationBusy } from '../../composables/useMutation.ts';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import VariantPicker from '../products/VariantPicker.vue';
import { useFormFrom } from '../../composables/useFormFrom.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useProductTypes } from '../../composables/useProductTypes.ts';

const props = defineProps({
    declination: { type: Object, required: true },
    locked: { type: Boolean, default: false },
    submit: { type: Function, required: true },
});
const emit = defineEmits(['tick', 'withdraw', 'saved']);
const { t } = useI18n();
const busy = useMutationBusy();
const { variantsOf } = useProductTypes();
const editing = ref(false);

const { form, dirty, settle } = useFormFrom(() => props.declination, (declination) => ({
    productName: declination.productName,
    sellingPrice: declination.sellingPrice,
    variants: [...declination.variants],
}));
const { saving, errors, run } = useFormSubmit('productName');

const done = (adaptation) => props.declination.doneAdaptations.includes(adaptation);

async function onSubmit() {
    if (!(await run(() => props.submit({ ...form })))) return;
    settle();
    editing.value = false;
    emit('saved');
}
</script>

<template>
    <article class="declination" :aria-label="declination.gabarit.name">
        <header class="declination__header">
            <h3 class="declination__gabarit">{{ declination.gabarit.name }}</h3>
            <a v-if="declination.productId" :href="`/products/${declination.productId}`" class="declination__product-link">{{ t('designs.declination.seeProduct') }}</a>
            <StatusBadge v-else-if="declination.ready" tone="success">{{ t('designs.declination.ready') }}</StatusBadge>
            <StatusBadge v-else tone="warning">{{ t('designs.declination.toAdapt', { count: declination.adaptations.length - declination.doneAdaptations.length }) }}</StatusBadge>
            <ConfirmButton
                destructive
                :icon="Trash2"
                :label="t('designs.declination.withdraw', { name: declination.gabarit.name })"
                :confirm-label="t('designs.declination.withdrawConfirm')"
                :message="t(declination.productId ? 'designs.declination.withdrawProducedMessage' : 'designs.declination.withdrawMessage', { product: declination.displayName })"
                @confirm="emit('withdraw')"
            />
        </header>

        <section v-if="declination.adaptations.length" class="declination__checklist" :aria-label="t('designs.declination.checklist', { name: declination.gabarit.name })">
            <label v-for="adaptation in declination.adaptations" :key="adaptation" :class="['declination__adaptation', { 'declination__adaptation--done': done(adaptation) }]">
                <BaseCheckbox :model-value="done(adaptation)" :disabled="locked || busy" @update:model-value="emit('tick', adaptation, $event)" />
                {{ adaptation }}
            </label>
        </section>
        <p v-else class="declination__none">{{ t('designs.declination.noAdaptations') }}</p>

        <div class="declination__becomes">
            <p class="declination__line">
                <span class="declination__muted">{{ t('designs.declination.becomes') }}</span>
                <span aria-hidden="true">·</span>
                <strong class="declination__name">{{ declination.displayName }}</strong>
                <span aria-hidden="true">·</span>
                <MoneyAmount :cents="declination.sellingPrice" />
                <span v-if="declination.variants.length" class="declination__muted">{{ declination.variants.join(' / ') }}</span>
            </p>
            <IconButton v-if="!locked" :icon="Pencil" :label="t('designs.declination.edit', { name: declination.displayName })" :aria-expanded="editing" @click="editing = !editing" />
        </div>
        <form v-if="!locked && editing" class="declination__form" novalidate @submit.prevent="onSubmit">
            <fieldset class="form-lock" :disabled="saving">
                <FormSection>
                    <FormField :label="t('designs.declination.productName')" :error="errors.productName">
                        <input v-model="form.productName" type="text">
                    </FormField>
                    <FormField :label="t('designs.declination.sellingPrice')" :error="errors.sellingPrice">
                        <BaseMoneyField v-model="form.sellingPrice" class="control--short" />
                    </FormField>
                    <FormField as="group" :label="t('designs.declination.variants')" :error="errors.variants">
                        <VariantPicker v-model="form.variants" :options="variantsOf(declination.gabarit.typeId)" />
                    </FormField>
                </FormSection>
                <FormActions v-if="dirty">
                    <BaseButton type="submit" variant="secondary" :loading="saving">{{ t('designs.declination.save') }}</BaseButton>
                </FormActions>
            </fieldset>
        </form>
    </article>
</template>

<style scoped>
.declination { display: flex; flex-direction: column; gap: var(--space-4); padding: var(--space-4); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
.declination__header { display: flex; align-items: center; gap: var(--space-2); }
.declination__gabarit { flex: 1; margin: 0; font-size: var(--font-size-lg); }
.declination__checklist { display: flex; flex-direction: column; gap: var(--space-1); padding: var(--space-3); border-radius: var(--radius); background: var(--color-bg); }
.declination__adaptation { display: flex; align-items: center; gap: var(--space-2); cursor: pointer; }
.declination__adaptation--done { color: var(--color-muted); text-decoration: line-through; }
.declination__product-link { font-size: var(--font-size-md); white-space: nowrap; }
.declination__becomes { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding-top: var(--space-3); border-top: 0.0625rem solid var(--color-border); }
.declination__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); min-width: 0; margin: 0; }
.declination__muted { color: var(--color-muted); font-size: var(--font-size-md); }
.declination__name { overflow-wrap: anywhere; }
.declination__none { margin: 0; color: var(--color-subtle); font-size: var(--font-size-md); }
.declination__form { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
