<script setup lang="ts">
import { ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormSection from '../ui/FormSection.vue';
import OrderDraftLines from '../orders/OrderDraftLines.vue';
import OrderLinePicker from '../orders/OrderLinePicker.vue';
import { useDraftLines } from '../../../application/useDraftLines.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import type { ExternalItem, LinkedLine } from '../../../domain/serviceImport.ts';
import type { ProductChoice } from '../../../domain/product.ts';

const props = defineProps<{
    item: ExternalItem;
    products: ProductChoice[];
    submit: (id: string, lines: LinkedLine[], outsideCatalogue: boolean) => Promise<unknown>;
}>();
const emit = defineEmits<{ saved: [item: ExternalItem]; cancel: [] }>();
const { t } = useI18n();
const draft = useDraftLines();
const { saving, errors, run } = useFormSubmit();
const outsideCatalogue = ref(props.item.outsideCatalogue);
const hintId = useId();

props.item.components.forEach(({ productId, variant, quantity }) => draft.add({ productId, variant, quantity }));
const dirty = ref(false);
useFormDirty(dirty, () => [draft.requested(), outsideCatalogue.value]);

async function onSubmit() {
    await run(async () => {
        await props.submit(props.item.id, draft.requested(), outsideCatalogue.value);
        emit('saved', { ...props.item, outsideCatalogue: outsideCatalogue.value });
    });
}
</script>

<template>
    <form class="item-link-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <div class="item-link-form__outside">
                <label class="item-link-form__outside-label">
                    <BaseCheckbox v-model="outsideCatalogue" :aria-describedby="hintId" />
                    {{ t('import.form.outsideCatalogue') }}
                </label>
                <p :id="hintId" class="item-link-form__hint">{{ t('import.form.outsideCatalogueHint') }}</p>
            </div>
            <FormSection v-if="!outsideCatalogue" :description="t('import.form.intro')">
                <OrderLinePicker :products="products" v-bind="item.variation ? { preferredVariant: item.variation } : {}" @add="draft.add" />
                <OrderDraftLines :lines="draft.lines" :products="products" @quantity="draft.setQuantity" @remove="draft.remove" />
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving" :disabled="!outsideCatalogue && draft.lines.length === 0">{{ t('import.form.save') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.item-link-form { display: flex; flex-direction: column; gap: var(--space-4); padding-top: var(--space-2); }
.item-link-form__outside { display: flex; flex-direction: column; gap: var(--space-1); }
.item-link-form__outside-label { display: flex; align-items: center; gap: var(--space-2); font-weight: 600; cursor: pointer; }
.item-link-form__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
