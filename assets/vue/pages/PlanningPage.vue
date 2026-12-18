<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import FormModal from '../components/ui/FormModal.vue';
import AgendaBlock from '../components/planning/AgendaBlock.vue';
import PlanningSummary from '../components/planning/PlanningSummary.vue';
import PlanningTimeline from '../components/planning/PlanningTimeline.vue';
import RestockForm from '../components/planning/RestockForm.vue';
import { agendaOf, usePlanning, useReleaseActions } from '../composables/usePlanning.ts';
import { useSaved } from '../composables/useSaved.ts';
import type { Restock } from '../types/planning.ts';
import { useMutation } from '../composables/useMutation.ts';

const { planning, loadError, load, cancelRestock } = usePlanning();
const { tickedItem: onTick } = useReleaseActions({ reload: load });
const { t } = useI18n();
const { run } = useMutation({ reload: load });
const done = useSaved({ reload: load });

const agenda = computed(() => {
    const current = planning.value;
    return {
        late: current ? agendaOf(current, 'late') : [],
        thisWeek: current ? agendaOf(current, 'thisWeek') : [],
        later: current ? agendaOf(current, 'later') : [],
        waiting: current ? agendaOf(current, 'waiting') : [],
    };
});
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

onMounted(load);
</script>

<template>
    <AppLayout :title="t('planning.page.title')" :failure="loadError" @retry="load">
        <template #actions>
            <BaseButton @click="openRestock()">{{ t('planning.restock.prepare') }}</BaseButton>
        </template>

        <div v-if="planning" class="planning-page">
            <PlanningSummary :planning="planning" />

            <BaseCard :title="t('planning.overview.title')">
                <PlanningTimeline :planning="planning" />
            </BaseCard>

            <BaseCard :title="t('planning.agenda.title')">
                <div class="planning-page__agenda">
                    <AgendaBlock
                        v-if="agenda.late.length"
                        id="planning-late"
                        :title="t('planning.page.groups.late')"
                        :items="agenda.late"
                        :today="planning.today"
                        tone="danger"
                        editable
                        @tick="onTick"
                        @edit="openRestock"
                        @cancel="onRestockCancelled"
                    />
                    <AgendaBlock
                        id="planning-this-week"
                        :title="t('planning.page.groups.thisWeek')"
                        :items="agenda.thisWeek"
                        :today="planning.today"
                        :empty="t('planning.page.empty.thisWeek')"
                        tone="warning"
                        editable
                        @tick="onTick"
                        @edit="openRestock"
                        @cancel="onRestockCancelled"
                    />
                    <AgendaBlock
                        v-if="agenda.waiting.length"
                        id="planning-waiting"
                        :title="t('planning.page.groups.waiting')"
                        :items="agenda.waiting"
                        :today="planning.today"
                        editable
                        @tick="onTick"
                    />
                    <AgendaBlock
                        v-if="agenda.later.length"
                        id="planning-later"
                        :title="t('planning.page.groups.later')"
                        :items="agenda.later"
                        :today="planning.today"
                        collapsible
                        editable
                        @tick="onTick"
                        @edit="openRestock"
                        @cancel="onRestockCancelled"
                    />
                </div>
            </BaseCard>
        </div>

        <FormModal v-model:open="restockOpen" size="lg" :title="editingRestock ? t('planning.restock.editTitle') : t('planning.restock.prepare')">
            <RestockForm :restock="editingRestock" @saved="onRestockSaved" @cancel="restockOpen = false" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.planning-page, .planning-page__agenda { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
