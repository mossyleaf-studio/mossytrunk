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
import { useCategories } from '../../composables/useCategories.ts';

const props = defineProps({
    rendition: { type: Object, required: true },
    locked: { type: Boolean, default: false },
    submit: { type: Function, required: true },
});
const emit = defineEmits(['tick', 'withdraw', 'saved']);
const { t } = useI18n();
const busy = useMutationBusy();
const { variantsOf } = useCategories();
const editing = ref(false);

const { form, dirty, settle } = useFormFrom(() => props.rendition, (rendition) => ({
    productName: rendition.productName,
    sellingPrice: rendition.sellingPrice,
    variants: [...rendition.variants],
}));
const { saving, errors, run } = useFormSubmit('productName');

const done = (adaptation) => props.rendition.doneAdaptations.includes(adaptation);

async function onSubmit() {
    if (!(await run(() => props.submit({ ...form })))) return;
    settle();
    editing.value = false;
    emit('saved');
}
</script>

<template>
    <article class="rendition" :aria-label="rendition.format.name">
        <header class="rendition__header">
            <h3 class="rendition__format">{{ rendition.format.name }}</h3>
            <a v-if="rendition.productId" :href="`/products/${rendition.productId}`" class="rendition__product-link">{{ t('designs.rendition.seeProduct') }}</a>
            <StatusBadge v-else-if="rendition.ready" tone="success">{{ t('designs.rendition.ready') }}</StatusBadge>
            <StatusBadge v-else tone="warning">{{ t('designs.rendition.toAdapt', { count: rendition.adaptations.length - rendition.doneAdaptations.length }) }}</StatusBadge>
            <ConfirmButton
                destructive
                :icon="Trash2"
                :label="t('designs.rendition.withdraw', { name: rendition.format.name })"
                :confirm-label="t('designs.rendition.withdrawConfirm')"
                :message="t(rendition.productId ? 'designs.rendition.withdrawProducedMessage' : 'designs.rendition.withdrawMessage', { product: rendition.displayName })"
                @confirm="emit('withdraw')"
            />
        </header>

        <section v-if="rendition.adaptations.length" class="rendition__checklist" :aria-label="t('designs.rendition.checklist', { name: rendition.format.name })">
            <label v-for="adaptation in rendition.adaptations" :key="adaptation" :class="['rendition__adaptation', { 'rendition__adaptation--done': done(adaptation) }]">
                <BaseCheckbox :model-value="done(adaptation)" :disabled="locked || busy" @update:model-value="emit('tick', adaptation, $event)" />
                {{ adaptation }}
            </label>
        </section>
        <p v-else class="rendition__none">{{ t('designs.rendition.noAdaptations') }}</p>

        <div class="rendition__becomes">
            <p class="rendition__line">
                <span class="rendition__muted">{{ t('designs.rendition.becomes') }}</span>
                <span aria-hidden="true">·</span>
                <strong class="rendition__name">{{ rendition.displayName }}</strong>
                <span aria-hidden="true">·</span>
                <MoneyAmount :cents="rendition.sellingPrice" />
                <span v-if="rendition.variants.length" class="rendition__muted">{{ rendition.variants.join(' / ') }}</span>
            </p>
            <IconButton v-if="!locked" :icon="Pencil" :label="t('designs.rendition.edit', { name: rendition.displayName })" :aria-expanded="editing" @click="editing = !editing" />
        </div>
        <form v-if="!locked && editing" class="rendition__form" novalidate @submit.prevent="onSubmit">
            <fieldset class="form-lock" :disabled="saving">
                <FormSection>
                    <FormField :label="t('designs.rendition.productName')" :error="errors.productName">
                        <input v-model="form.productName" type="text">
                    </FormField>
                    <FormField :label="t('designs.rendition.sellingPrice')" :error="errors.sellingPrice">
                        <BaseMoneyField v-model="form.sellingPrice" class="control--short" />
                    </FormField>
                    <FormField as="group" :label="t('designs.rendition.variants')" :error="errors.variants">
                        <VariantPicker v-model="form.variants" :options="variantsOf(rendition.format.categoryId)" />
                    </FormField>
                </FormSection>
                <FormActions v-if="dirty">
                    <BaseButton type="submit" variant="secondary" :loading="saving">{{ t('designs.rendition.save') }}</BaseButton>
                </FormActions>
            </fieldset>
        </form>
    </article>
</template>

<style scoped>
.rendition { display: flex; flex-direction: column; gap: var(--space-4); padding: var(--space-4); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
.rendition__header { display: flex; align-items: center; gap: var(--space-2); }
.rendition__format { flex: 1; margin: 0; font-size: var(--font-size-lg); }
.rendition__checklist { display: flex; flex-direction: column; gap: var(--space-1); padding: var(--space-3); border-radius: var(--radius); background: var(--color-bg); }
.rendition__adaptation { display: flex; align-items: center; gap: var(--space-2); cursor: pointer; }
.rendition__adaptation--done { color: var(--color-muted); text-decoration: line-through; }
.rendition__product-link { font-size: var(--font-size-md); white-space: nowrap; }
.rendition__becomes { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding-top: var(--space-3); border-top: 0.0625rem solid var(--color-border); }
.rendition__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); min-width: 0; margin: 0; }
.rendition__muted { color: var(--color-muted); font-size: var(--font-size-md); }
.rendition__name { overflow-wrap: anywhere; }
.rendition__none { margin: 0; color: var(--color-subtle); font-size: var(--font-size-md); }
.rendition__form { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
