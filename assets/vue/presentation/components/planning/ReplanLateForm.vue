<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import { formatDate } from '../../../i18n/useDate.ts';
import { estimateText, eventMark } from '../events/eventTexts.ts';
import { isCalledOff, type EventStatus } from '../../../domain/eventApplication.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useLateWork } from '../../../application/useLateWork.ts';
import { ownerUrl } from '../../composables/planningLinks.ts';
import type { ReplanItem, ReplanOption, ReplanPreview } from '../../../domain/lateWork.ts';

const props = defineProps<{ releaseIds: string[] }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();
const { t } = useI18n();

const { preview, replan } = useLateWork();
const { saving, errors, run } = useFormSubmit('form', { byField: false });
const result = ref<ReplanPreview>();
const loadError = ref<Error>();
const choices = ref<Record<string, string>>({});

const dirty = ref(false);
const { settle } = useFormDirty(dirty, () => Object.values(choices.value));

async function load() {
    loadError.value = undefined;
    try {
        const found = await preview(props.releaseIds.map((id) => ({ id, choice: null })));
        result.value = found;
    } catch (error) {
        loadError.value = error as Error;
    }
}

const chosen = (item: ReplanItem): ReplanOption | undefined => item.options.find((option) => option.choice === choices.value[item.id]);
const complete = computed(() => result.value?.releases.every((item) => !item.options.length || chosen(item)) ?? false);

const momentOf = (event: string | null | undefined, day: string, status?: EventStatus | null, approximate?: boolean) => [
    event ? t('planning.overdue.onEvent', { event, day: formatDate(day) }) : formatDate(day),
    eventMark(status)?.text,
    estimateText(approximate),
].filter(Boolean).join(' · ');
const hintOf = (item: ReplanItem) => (item.fromStatus && isCalledOff(item.fromStatus)
    ? t(`planning.overdue.calledOff.${item.fromStatus}`, { event: item.fromEvent })
    : t('planning.overdue.noLongerFits', { event: item.fromEvent }));
const optionsOf = (item: ReplanItem) => item.options.map((option, index) => ({
    value: option.choice,
    label: option.status === 'confirmed' && index === 0 ? t('planning.overdue.suggested', { moment: momentOf(option.event, option.day) }) : momentOf(option.event, option.day, option.status, option.approximate),
}));
const newMoment = (item: ReplanItem) => {
    if (!item.options.length) return momentOf(item.toEvent, item.to ?? item.from, item.toStatus, item.toApproximate);
    const option = chosen(item);
    return option ? momentOf(option.event, option.day, option.status, option.approximate) : t('planning.overdue.toChoose');
};

const onSubmit = () => run(async () => {
    await replan(props.releaseIds.map((id) => ({ id, choice: choices.value[id] ?? null })));
    settle();
    emit('saved');
});

onMounted(load);
</script>

<template>
    <form class="replan-late" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
            <ul v-else-if="result" class="replan-late__items">
                <li v-for="item in result.releases" :key="item.id" class="replan-late__item">
                    <a class="replan-late__name" :href="ownerUrl(item.owner)">{{ item.owner.name }}</a>
                    <span>{{ t('planning.overdue.moves', { from: momentOf(item.fromEvent, item.from, item.fromStatus, item.fromApproximate), to: newMoment(item) }) }}</span>
                    <template v-if="item.options.length">
                        <span class="replan-late__hint">{{ hintOf(item) }}</span>
                        <BaseSelect :model-value="choices[item.id] ?? ''" @update:model-value="choices[item.id] = $event" :options="optionsOf(item)" :aria-label="t('planning.overdue.chooseFor', { name: item.owner.name })" />
                    </template>
                </li>
            </ul>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving" :disabled="!complete">{{ t('planning.overdue.save') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.replan-late { display: flex; flex-direction: column; gap: var(--space-4); }
.replan-late__items { margin: 0; padding: 0; list-style: none; }
.replan-late__item { display: flex; flex-direction: column; gap: var(--space-1); padding: var(--space-3) 0; border-top: 0.0625rem solid var(--color-border); overflow-wrap: anywhere; }
.replan-late__item:first-child { border-top: none; }
.replan-late__name { color: var(--color-ink); font-weight: 600; }
.replan-late__hint { color: var(--color-danger); font-size: var(--font-size-sm); }
</style>
