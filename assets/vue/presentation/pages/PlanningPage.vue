<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import LateCommissionWork from '../components/planning/LateCommissionWork.vue';
import OverdueAlert from '../components/planning/OverdueAlert.vue';
import ReplanLateForm from '../components/planning/ReplanLateForm.vue';
import AgendaBlock from '../components/planning/AgendaBlock.vue';
import PlanningTimeline from '../components/planning/PlanningTimeline.vue';
import RestockEditor from '../components/planning/RestockEditor.vue';
import { useCommissionWork } from '../../application/useCommissionWork.ts';
import { useLateWork } from '../../application/useLateWork.ts';
import { usePlanning } from '../../application/usePlanning.ts';
import { useAgendaTicks } from '../../application/useAgendaTicks.ts';
import { useRestockWrites } from '../../application/useRestockWrites.ts';
import { useSaved } from '../../application/useSaved.ts';
import { useRowMotion } from '../composables/useRowMotion.ts';
import type { OverdueItem } from '../../domain/lateWork.ts';
import type { Restock } from '../../domain/planning.ts';
import { useMutation } from '../../application/useMutation.ts';

const { planning, loadError, load } = usePlanning();
const { cancel: cancelRestock, tick: tickRestock } = useRestockWrites();
const { tick: tickWork } = useCommissionWork();
const { tickSteps } = useLateWork();
const { t } = useI18n();
const { run, busy } = useMutation({ reload: load });
const { agenda, ticks, locked, tick } = useAgendaTicks({ planning, reload: load, busy });
const done = useSaved({ reload: load });

const content = useTemplateRef<HTMLElement>('content');
const rows = useRowMotion(() => agenda.value, content);
const restockOpen = ref(false);
const editingRestock = ref<Restock>();

function openRestock(restock?: Restock) {
    editingRestock.value = restock;
    restockOpen.value = true;
}

async function onRestockSaved(supplier: string) {
    restockOpen.value = false;
    await done(t(editingRestock.value ? 'planning.restock.toast.revised' : 'planning.restock.toast.planned', { supplier }));
}

const onRestockCancelled = (restock: Restock) => run(() => cancelRestock(restock.id), t('planning.restock.toast.cancelled', { supplier: restock.supplier.name }));

const replanIds = ref<string[]>();
const lateCommission = ref<OverdueItem>();

const onStepsDone = (item: OverdueItem, labels: string[]) => run(() => tickSteps(item, labels, load));
const onCommissionDone = (item: OverdueItem) => run(() => tickWork(item.id, true));
const onOrdered = (item: OverdueItem) => run(() => tickRestock(item.id, true));
const onEditLate = (item: OverdueItem) => openRestock(planning.value?.restocks.find((restock) => restock.id === item.id));

async function onReplanned() {
    replanIds.value = undefined;
    await done(t('planning.overdue.replanned'));
}

async function onDaysAdded(title: string) {
    lateCommission.value = undefined;
    await done(t('planning.commission.saved', { title }));
}

onMounted(load);
</script>

<template>
    <AppLayout :title="t('planning.page.title')" :failure="loadError" @retry="load">
        <template #actions>
            <BaseButton @click="openRestock()">{{ t('planning.restock.prepare') }}</BaseButton>
        </template>

        <div v-if="planning" ref="content" class="planning-page">
            <OverdueAlert
                v-if="planning.overdue.length"
                :items="planning.overdue"
                :busy="busy"
                @tick-steps="onStepsDone"
                @tick-commission="onCommissionDone"
                @add-days="lateCommission = $event"
                @ordered="onOrdered"
                @edit-restock="onEditLate"
                @replan="replanIds = $event"
            />

            <BaseCard :title="t('planning.agenda.title')">
                <div class="planning-page__agenda">
                    <AgendaBlock
                        v-if="rows.late.length"
                        id="planning-late"
                        :title="t('planning.page.groups.late')"
                        :rows="rows.late"
                        :ticks="ticks"
                        :unavailable="locked"
                        :today="planning.today"
                        tone="danger"
                        editable
                        @tick="tick"
                        @edit="openRestock"
                        @cancel="onRestockCancelled"
                    />
                    <AgendaBlock
                        id="planning-this-week"
                        :title="t('planning.page.groups.thisWeek')"
                        :rows="rows.thisWeek"
                        :ticks="ticks"
                        :unavailable="locked"
                        :today="planning.today"
                        :empty="t('planning.page.empty.thisWeek')"
                        tone="warning"
                        editable
                        @tick="tick"
                        @edit="openRestock"
                        @cancel="onRestockCancelled"
                    />
                    <AgendaBlock
                        v-if="rows.waiting.length"
                        id="planning-waiting"
                        :title="t('planning.page.groups.waiting')"
                        :rows="rows.waiting"
                        :ticks="ticks"
                        :unavailable="locked"
                        :today="planning.today"
                        editable
                        @tick="tick"
                    />
                    <AgendaBlock
                        v-if="rows.later.length"
                        id="planning-later"
                        :title="t('planning.page.groups.later')"
                        :rows="rows.later"
                        :ticks="ticks"
                        :unavailable="locked"
                        :today="planning.today"
                        collapsible
                        editable
                        @tick="tick"
                        @edit="openRestock"
                        @cancel="onRestockCancelled"
                    />
                </div>
            </BaseCard>

            <BaseCard class="planning-page__overview" :title="t('planning.overview.title')">
                <PlanningTimeline :planning="planning" />
            </BaseCard>
        </div>

        <BaseModal v-model:open="restockOpen" size="lg" :title="editingRestock ? t('planning.restock.editTitle') : t('planning.restock.prepare')">
            <RestockEditor v-bind="editingRestock ? { restock: editingRestock } : {}" @saved="onRestockSaved" @cancel="restockOpen = false" />
        </BaseModal>
        <BaseModal :open="!!replanIds" size="lg" :title="t('planning.overdue.formTitle')" @update:open="replanIds = undefined">
            <ReplanLateForm v-if="replanIds" :release-ids="replanIds" @saved="onReplanned" @cancel="replanIds = undefined" />
        </BaseModal>

        <BaseModal :open="!!lateCommission" :context="lateCommission?.name" :title="t('planning.commission.formTitle')" @update:open="lateCommission = undefined">
            <LateCommissionWork v-if="lateCommission" :commission-id="lateCommission.id" @saved="onDaysAdded(lateCommission.name)" @cancel="lateCommission = undefined" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.planning-page, .planning-page__agenda { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
