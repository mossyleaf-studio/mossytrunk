<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import BaseModal from '../ui/BaseModal.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import CommissionWorkForm from './CommissionWorkForm.vue';
import { useCommissionWork } from '../../composables/useCommissionWork.ts';
import { formatDate, formatDateSpan, formatDays } from '../../composables/useDate.ts';
import { useMutation } from '../../composables/useMutation.ts';
import { useSaved } from '../../composables/useSaved.ts';
import type { CommissionWork } from '../../types/planning.ts';

const props = defineProps<{ commissionId: string; title: string }>();
const { t } = useI18n();

const { load: loadWork, tick, remove } = useCommissionWork(props.commissionId);
const work = ref<CommissionWork | null>(null);
const loadError = ref<Error | null>(null);
const load = () => loadWork(work, loadError);
const { run, busy } = useMutation({ reload: load });
const done = useSaved({ reload: load });
const open = ref(false);

async function onSaved() {
    open.value = false;
    await done(t('planning.commission.saved', { title: props.title }));
}

const onTick = (finished: boolean) => run(() => tick(finished));
const onRemove = () => run(() => remove(), t('planning.commission.removed', { title: props.title }));

onMounted(load);
</script>

<template>
    <BaseCard :title="t('planning.commission.heading')">
        <template v-if="work" #actions>
            <BaseButton v-if="work.plan" variant="secondary" @click="open = true">{{ t('planning.commission.edit') }}</BaseButton>
            <BaseButton v-else variant="secondary" @click="open = true">{{ t('planning.commission.plan') }}</BaseButton>
        </template>
        <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
        <div v-else-if="work?.plan" class="commission-work">
            <p class="commission-work__days">
                {{ t('planning.commission.estimated', { n: formatDays(work.plan.days) }, work.plan.days) }},
                {{ t('planning.commission.planned', { n: formatDays(work.plan.plannedDays) }, work.plan.plannedDays) }}
            </p>
            <p>{{ t('planning.commission.span', { dates: formatDateSpan(work.plan.start, work.plan.end) }) }}</p>
            <p v-if="work.plan.deliveryDay">{{ t('planning.commission.deliveryOn', { day: formatDate(work.plan.deliveryDay) }) }}</p>
            <StatusBadge v-if="work.plan.afterDelivery" tone="danger">{{ t('planning.commission.afterDelivery') }}</StatusBadge>
            <label class="commission-work__done">
                <BaseCheckbox :model-value="work.plan.done" :disabled="busy" @update:model-value="onTick" />
                {{ t('planning.commission.done') }}
            </label>
            <ConfirmButton
                destructive
                :label="t('planning.commission.remove')"
                :title="t('planning.commission.removeTitle')"
                :message="t('planning.commission.removeMessage')"
                :confirm-label="t('planning.commission.remove')"
                @confirm="onRemove"
            />
            <p class="commission-work__hint">{{ t('planning.commission.noBringForward') }}</p>
        </div>
        <p v-else-if="work" class="commission-work__hint">{{ t('planning.commission.none') }}</p>

        <BaseModal v-model:open="open" :context="title" :title="t('planning.commission.formTitle')">
            <CommissionWorkForm v-if="work" :commission-id="commissionId" :work="work" @saved="onSaved" @cancel="open = false" />
        </BaseModal>
    </BaseCard>
</template>

<style scoped>
.commission-work { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-2); }
.commission-work p { margin: 0; }
.commission-work__days { color: var(--color-ink); font-weight: 600; }
.commission-work__done { display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer; }
.commission-work__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
