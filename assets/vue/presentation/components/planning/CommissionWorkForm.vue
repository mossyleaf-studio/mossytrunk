<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import FormActions from '../ui/FormActions.vue';
import FormError from '../ui/FormError.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import CommissionWorkChanges from './CommissionWorkChanges.vue';
import { useCommissionWork } from '../../../application/useCommissionWork.ts';
import { formatDays } from '../../../i18n/useDate.ts';
import { describeError } from '../../../application/describeError.ts';
import { useDebouncedQuery } from '../../../application/useDebouncedQuery.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { plannedDays, type CommissionWork, type CommissionWorkPayload, type CommissionWorkPreview } from '../../../domain/commissionWork.ts';

const PREVIEW_DELAY = 300;

const props = defineProps<{ commissionId: string; work: CommissionWork }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();
const { t } = useI18n();

const { preview, save } = useCommissionWork();
const { saving, errors, run } = useFormSubmit('form', { byField: false });

const days = ref<number | undefined>(props.work.plan?.days ?? 1);
const margin = ref<number | undefined>(props.work.plan?.margin ?? props.work.defaultMargin);
const startDay = ref(props.work.plan?.startDay ?? props.work.defaultStart);
const deliveryDay = ref(props.work.plan?.deliveryDay ?? '');

const complete = computed(() => Number.isFinite(days.value) && Number.isInteger(margin.value) && startDay.value !== '');
const payload = (): CommissionWorkPayload => ({ days: days.value, margin: margin.value, startDay: startDay.value, deliveryDay: deliveryDay.value || null });

const stale = ref(true);
const { result, error, invalidate } = useDebouncedQuery<CommissionWorkPreview>([days, margin, startDay, deliveryDay], () => preview(props.commissionId, payload()), {
    delay: PREVIEW_DELAY,
    immediate: true,
    enabled: () => complete.value,
    onSettled: () => { stale.value = false; },
});
watch([days, margin, startDay, deliveryDay], () => {
    invalidate();
    stale.value = true;
});

const dirty = ref(false);
const { settle } = useFormDirty(dirty, () => [days.value, margin.value, startDay.value, deliveryDay.value]);

const onSubmit = () => run(async () => {
    if (!complete.value) throw new Error(t('planning.commission.incomplete'));
    await save(props.commissionId, payload());
    settle();
    emit('saved');
});
</script>

<template>
    <form class="commission-work-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormRow>
                <FormField as="group" :label="t('planning.commission.estimate')">
                    <BaseNumberField v-model="days" :min="0.5" :step="0.5" :label="t('planning.commission.estimate')" />
                </FormField>
                <FormField as="group" :label="t('planning.commission.margin')">
                    <BaseNumberField v-model="margin" :min="0" :label="t('planning.commission.margin')" />
                </FormField>
            </FormRow>
            <p v-if="complete && days !== undefined && margin !== undefined" class="commission-work-form__planned" role="status">
                {{ t('planning.commission.estimated', { n: formatDays(days) }, days) }},
                {{ t('planning.commission.planned', { n: formatDays(plannedDays(days, margin)) }, plannedDays(days, margin)) }}
            </p>
            <FormRow>
                <FormField as="group" :label="t('planning.commission.start')">
                    <BaseDatePicker :disabled="saving" v-model="startDay" required />
                </FormField>
                <FormField as="group" :label="t('planning.commission.delivery')" optional>
                    <BaseDatePicker :disabled="saving" v-model="deliveryDay" />
                </FormField>
            </FormRow>
            <FormError v-if="error">{{ describeError(error).message }}</FormError>
            <CommissionWorkChanges v-else-if="result && complete" :preview="result" />
            <p v-if="work.plan" class="commission-work-form__hint">{{ t('planning.commission.noBringForward') }}</p>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving" :disabled="complete && stale">{{ t('planning.commission.save') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.commission-work-form { display: flex; flex-direction: column; gap: var(--space-4); }
.commission-work-form__planned { margin: 0; color: var(--color-ink); font-weight: 600; }
.commission-work-form__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
