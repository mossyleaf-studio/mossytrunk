<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { DiscountRule } from '../../../domain/discountRule.ts';
import { eventOn, takesEvent, type EventSummary } from '../../../domain/event.ts';
import type { PlacedOrder } from '../../../domain/order.ts';
import type { Product } from '../../../domain/product.ts';
import type { OrderPayload } from '../../../domain/orderPayload.ts';
import { unitsOf } from '../../../domain/orderUnits.ts';
import { ToggleGroupItem, ToggleGroupRoot } from 'reka-ui';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormError from '../ui/FormError.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import OrderDraftLines from './OrderDraftLines.vue';
import OrderLinePicker from './OrderLinePicker.vue';
import OrderTotals from './OrderTotals.vue';
import { useOrderDraft } from '../../../application/useOrderDraft.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { manualRulesOn } from '../../../domain/discountRule.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';

const props = withDefaults(defineProps<{
    products: Product[];
    discountRules?: DiscountRule[];
    channels?: SalesChannel[];
    events?: EventSummary[];
    submit: (payload: OrderPayload) => Promise<PlacedOrder>;
}>(), { discountRules: () => [], channels: () => [], events: () => [] });
const emit = defineEmits<{ placed: [order: PlacedOrder]; cancel: [] }>();

const { t } = useI18n();
const draft = useOrderDraft(() => props.channels.find((channel) => channel.main)?.id ?? '');
const { saving, errors, run } = useFormSubmit();

const channel = computed(() => props.channels.find((option) => option.id === draft.channelId.value));
const channelOptions = computed(() => props.channels.map((option) => ({ value: option.id, label: option.name })));
const needsEvent = computed(() => takesEvent(channel.value?.kind));

const eventOptions = computed(() => [...props.events]
    .sort((a, b) => b.startDate.localeCompare(a.startDate))
    .map((event) => ({ value: event.id, label: event.name })));
const suggestEvent = () => {
    draft.eventId.value = needsEvent.value ? eventOn(props.events, draft.placedAt.value?.slice(0, 10) ?? '') : '';
};
watch([() => draft.placedAt.value, needsEvent], suggestEvent, { immediate: true });
watch(() => props.events, () => {
    if (!props.events.some((event) => event.id === draft.eventId.value)) suggestEvent();
});
const unitCount = computed(() => unitsOf(draft.items.lines));
const itemsAside = computed(() => (draft.items.lines.length ? `${t('orders.form.itemsCount', draft.items.lines.length)} · ${t('orders.form.unitsCount', unitCount.value)}` : undefined));
const offeredDiscounts = computed(() => manualRulesOn(props.discountRules, draft.placedAt.value?.slice(0, 10) ?? ''));

const form = ref<HTMLFormElement | null>(null);
watch(() => draft.preview.value, (preview) => {
    if (preview) delete errors.value.lines;
});
const shownErrors = computed(() => (errors.value.lines ? { ...errors.value, form: errors.value.lines } : errors.value));

async function onSubmit() {
    if (draft.items.lines.length === 0) {
        errors.value = { form: t('orders.form.noLines') };
        return;
    }
    await run(async () => {
        const order = await props.submit(draft.payload());
        draft.reset();
        settle();
        emit('placed', order);
    });
    if (errors.value.lines) {
        await nextTick();
        form.value?.scrollIntoView?.();
    }
}

const dirty = defineModel<boolean>('dirty', { default: false });
const { settle } = useFormDirty(dirty, () => [draft.items.lines, draft.discountRuleIds.value, draft.note.value, draft.channelId.value, draft.placedAt.value, draft.eventId.value]);
</script>

<template>
    <form ref="form" class="order-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="shownErrors" />
            <FormError v-if="draft.previewError.value && draft.previewError.value !== errors.lines">{{ draft.previewError.value }}</FormError>

            <FormSection>
                <FormRow>
                    <FormField as="group" :label="t('orders.form.date')" :error="errors.placedAt">
                        <BaseDatePicker required v-model="draft.placedAt.value" with-time />
                    </FormField>
                    <FormField v-if="channels.length > 1" as="group" :label="t('orders.form.channel')" :error="errors.channelId">
                        <BaseSelect v-model="draft.channelId.value" :options="channelOptions" :aria-label="t('orders.form.channel')" />
                    </FormField>
                </FormRow>
                <FormField v-if="needsEvent" as="group" :label="t('orders.form.event')" :error="errors.eventId">
                    <template v-if="!draft.eventId.value" #aside>
                        {{ t('orders.form.noEventThatDay') }} · <a href="/events" :aria-label="t('orders.form.createEvent')">{{ t('orders.form.create') }}</a>
                    </template>
                    <BaseSelect v-model="draft.eventId.value" :options="eventOptions" :placeholder="t('orders.form.noEvent')" :aria-label="t('orders.form.event')" />
                </FormField>
                <FormField as="group" :label="t('orders.form.items')" :aside="itemsAside">
                    <OrderLinePicker :products="products" @add="draft.items.add" />
                    <OrderDraftLines
                        :lines="draft.items.lines"
                        :products="products"
                        @quantity="draft.items.setQuantity"
                        @remove="draft.items.remove"
                    />
                </FormField>
                <FormField v-if="offeredDiscounts.length" as="group" :label="t('orders.form.manualDiscounts')">
                    <ToggleGroupRoot v-model="draft.discountRuleIds.value" type="multiple" class="order-form__discounts" :aria-label="t('orders.form.manualDiscounts')">
                        <ToggleGroupItem v-for="rule in offeredDiscounts" :key="rule.id" :value="rule.id" class="chip chip--accent chip--name">{{ rule.name }}</ToggleGroupItem>
                    </ToggleGroupRoot>
                </FormField>
                <FormField :label="t('orders.form.note')" :error="errors.note" optional>
                    <textarea v-model="draft.note.value" rows="2" :placeholder="t('orders.form.notePlaceholder')" />
                </FormField>
            </FormSection>

            <OrderTotals
                v-if="draft.preview.value?.discounts.length"
                :subtotal="draft.preview.value.subtotal"
                :discounts="draft.preview.value.discounts"
                :total="draft.preview.value.total"
            />
            <FormActions sticky>
                <template v-if="draft.preview.value" #note>
                    <span class="order-form__total">{{ t('orders.totals.total') }} <strong data-test="order-form-total"><MoneyAmount :cents="draft.preview.value.total" /></strong></span>
                </template>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving" :disabled="draft.items.lines.length === 0">{{ t('orders.form.submit') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.order-form { display: flex; flex-direction: column; gap: var(--space-5); }

.order-form__discounts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.order-form__total { display: inline-flex; align-items: baseline; gap: var(--space-2); white-space: nowrap; }
.order-form__total strong { color: var(--color-ink); font-size: var(--font-size-lg); font-weight: 600; font-variant-numeric: tabular-nums; }
</style>
