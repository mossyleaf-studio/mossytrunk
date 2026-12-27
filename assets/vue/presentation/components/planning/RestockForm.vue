<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import SupplierSelect from '../purchasing/SupplierSelect.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { restockEventOptions } from '../../../domain/event.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { Restock, RestockPayload } from '../../../domain/planning.ts';
import type { EventSummary } from '../../../domain/event.ts';
import type { Supplier, SupplierPayload } from '../../../domain/supplier.ts';

const props = withDefaults(defineProps<{
    restock?: Restock | null | undefined;
    event?: { id: string; name: string } | null | undefined;
    suppliers: Supplier[];
    suppliersError?: Error | null | undefined;
    saveSupplier: (id: string | null, payload: SupplierPayload) => Promise<Supplier>;
    events: EventSummary[];
    eventsLoaded?: boolean | undefined;
    eventsError?: Error | null | undefined;
    submit: (payload: RestockPayload) => Promise<unknown>;
}>(), { restock: null, event: null, suppliersError: null, eventsLoaded: false, eventsError: null });
const emit = defineEmits<{ saved: [supplier: string]; cancel: []; 'retry-suppliers': []; 'retry-events': [] }>();
const { t } = useI18n();

const { saving, errors, run } = useFormSubmit('form');

const supplierId = ref(props.restock?.supplier.id ?? '');
const note = ref(props.restock?.note ?? '');
const leadDays = ref<number | null | undefined>(props.restock?.leadDays ?? null);
const eventId = ref(props.event?.id ?? props.restock?.event.id ?? '');
const eventOptions = computed(() => restockEventOptions(props.events, props.restock?.event).map((event) => ({ value: event.id, label: event.name })));
const supplierOf = (id: string) => props.suppliers.find((supplier) => supplier.id === id);
const followsSupplier = computed(() => Boolean(supplierOf(supplierId.value)?.leadDays) && supplierOf(supplierId.value)?.leadDays === leadDays.value);

watch(supplierId, (id) => {
    const lead = supplierOf(id)?.leadDays;
    if (lead) leadDays.value = lead;
});

const onSubmit = () => run(async () => {
    const payload = { supplierId: supplierId.value, note: note.value || null, eventId: eventId.value || null, leadDays: leadDays.value || 0 };
    await props.submit(payload);
    emit('saved', supplierOf(supplierId.value)?.name ?? '');
});

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => [supplierId.value, note.value, leadDays.value, eventId.value]);
</script>

<template>
    <form class="restock-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <LoadFailure v-if="suppliersError" :error="suppliersError" @retry="emit('retry-suppliers')" />
            <LoadFailure v-if="eventsError" :error="eventsError" @retry="emit('retry-events')" />
            <FormSection>
                <FormRow>
                    <FormField as="group" :label="t('purchasing.form.supplier')" :error="errors['supplierId']">
                        <SupplierSelect v-model="supplierId" :suppliers="suppliers" :save="saveSupplier" />
                    </FormField>
                    <FormField v-if="!event" as="group" :label="t('planning.restock.form.event')" :error="errors['eventId']">
                        <BaseSelect v-model="eventId" :options="eventOptions" :placeholder="eventOptions.length || !eventsLoaded ? undefined : t('planning.restock.form.noUpcomingEvent')" :aria-label="t('planning.restock.form.event')" />
                    </FormField>
                </FormRow>
                <FormRow>
                    <FormField :label="t('planning.restock.form.note')" :error="errors['note']" optional>
                        <input v-model="note" type="text" maxlength="255" :placeholder="t('planning.restock.form.notePlaceholder')">
                    </FormField>
                    <FormField as="group" :label="t('planning.restock.form.leadTime')" :error="errors['leadDays']" :aside="t(followsSupplier ? 'planning.restock.form.leadTimeFromSupplier' : 'planning.restock.form.leadTimeUnit')">
                        <BaseNumberField v-model="leadDays" :min="1" :label="t('planning.restock.form.leadTimeDays')" />
                    </FormField>
                </FormRow>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ restock ? t('planning.restock.form.save') : t('planning.restock.form.submit') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.restock-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
