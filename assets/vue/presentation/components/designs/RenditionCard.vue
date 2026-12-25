<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Pencil, Trash2 } from '@lucide/vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormField from '../ui/FormField.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import VariantPicker from '../products/VariantPicker.vue';
import { useFormFrom } from '../../composables/useFormFrom.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { variantsOf } from '../../../domain/category.ts';
import type { Rendition, RenditionPayload } from '../../../domain/design.ts';
import type { Category } from '../../../domain/product.ts';
import { fromCents, toCents, type Cents } from '../../../domain/cents.ts';

const props = withDefaults(defineProps<{
    rendition: Rendition;
    categories: Category[];
    locked?: boolean | undefined;
    variants?: string[] | undefined;
    submit: (payload: RenditionPayload) => Promise<unknown>;
}>(), { locked: false, variants: () => [] });
const emit = defineEmits<{ withdraw: []; saved: [] }>();
const { t } = useI18n();
const editing = ref(false);
let typedIn: EventTarget | null = null;

const { form, dirty, settle } = useFormFrom(() => props.rendition, (rendition): { productName: string; formats: string[]; prices: Record<string, Cents | null> } => ({
    productName: rendition.productName,
    formats: rendition.formats.map((format) => format.name),
    prices: rendition.formats.length
        ? Object.fromEntries(rendition.formats.map((format) => [format.name, format.price]))
        : { '': rendition.sellingPrice },
}), () => typedIn !== null && typedIn === document.activeElement);
const { saving, errors, run } = useFormSubmit('formatPrices');

const formatOptions = computed(() => {
    const offered = variantsOf(props.categories, props.rendition.category.id);
    return [...offered, ...props.rendition.formats.map((format) => format.name).filter((name) => !offered.includes(name))];
});
const usualPrice = (format: string) => props.categories.find((category) => category.id === props.rendition.category.id)?.usualPrices[format];
const setPrice = (format: string, price: number | null) => { form.prices[format] = price === null ? null : toCents(fromCents(price)); };
const priceOf = (format: string): Cents | null => (form.prices[format] === undefined ? usualPrice(format) ?? props.rendition.sellingPrice : form.prices[format]);
const priced = computed(() => (formatOptions.value.length ? form.formats : ['']));
const summary = computed(() => [props.rendition.formats.map((format) => format.name).join(', '), props.variants.join(' / ')].filter(Boolean).join(' · '));

function onTyping(format: string, event: Event) {
    typedIn = event.target;
    form.prices[format] = priceOf(format);
}
const onLeft = () => { typedIn = null; };

async function onSubmit() {
    const formatPrices = Object.fromEntries(priced.value.map((format) => [format, priceOf(format)]));
    if (!(await run(() => props.submit({ productName: form.productName, formatPrices })))) return;
    settle();
    editing.value = false;
    emit('saved');
}
</script>

<template>
    <article class="rendition" :aria-label="rendition.category.name">
        <header class="rendition__header">
            <h3 class="rendition__category">{{ rendition.category.name }}</h3>
            <a v-if="rendition.productId" :href="`/products/${rendition.productId}`" class="rendition__product-link">{{ t('designs.rendition.seeProduct') }}</a>
            <ConfirmButton
                destructive
                :icon="Trash2"
                :label="t('designs.rendition.withdraw', { name: rendition.category.name })"
                :confirm-label="t('designs.rendition.withdrawConfirm')"
                :message="t(rendition.productId ? 'designs.rendition.withdrawProducedMessage' : 'designs.rendition.withdrawMessage', { product: rendition.displayName })"
                @confirm="emit('withdraw')"
            />
        </header>

        <div class="rendition__becomes">
            <p class="rendition__line">
                <span class="rendition__muted">{{ t('designs.rendition.becomes') }}</span>
                <span aria-hidden="true">·</span>
                <strong class="rendition__name">{{ rendition.displayName }}</strong>
                <span aria-hidden="true">·</span>
                <MoneyAmount :cents="rendition.sellingPrice" />
                <span v-if="summary" class="rendition__muted">{{ summary }}</span>
            </p>
            <IconButton v-if="!locked" :icon="Pencil" :label="t('designs.rendition.edit', { name: rendition.displayName })" :aria-expanded="editing" @click="editing = !editing" />
        </div>
        <form v-if="!locked && editing" class="rendition__form" novalidate @submit.prevent="onSubmit">
            <fieldset class="form-lock" :disabled="saving">
                <FormField :label="t('designs.rendition.productName')" :error="errors['productName']">
                    <input v-model="form.productName" type="text">
                </FormField>
                <FormField v-if="formatOptions.length" as="group" :label="t('designs.rendition.formats')" :error="errors['formatPrices']">
                    <VariantPicker v-model="form.formats" :options="formatOptions" required />
                </FormField>
                <FormField
                    v-for="format in priced"
                    :key="format"
                    :label="format ? t('designs.rendition.formatPrice', { format }) : t('designs.rendition.sellingPrice')"
                    :error="errors[`formatPrices[${format}]`] ?? (formatOptions.length ? undefined : errors['formatPrices'])"
                >
                    <BaseMoneyField :model-value="priceOf(format)" class="control--short" @update:model-value="(price) => setPrice(format, price)" @input="onTyping(format, $event)" @focusout="onLeft" />
                </FormField>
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
.rendition__category { flex: 1; min-width: 0; overflow-wrap: anywhere; margin: 0; font-size: var(--font-size-lg); }
.rendition__product-link { font-size: var(--font-size-md); white-space: nowrap; }
.rendition__becomes { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding-top: var(--space-3); border-top: 0.0625rem solid var(--color-border); }
.rendition__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); min-width: 0; margin: 0; }
.rendition__muted { min-width: 0; overflow-wrap: anywhere; color: var(--color-muted); font-size: var(--font-size-md); }
.rendition__name { overflow-wrap: anywhere; }
.rendition__form { display: flex; flex-direction: column; gap: var(--space-3); }
</style>
