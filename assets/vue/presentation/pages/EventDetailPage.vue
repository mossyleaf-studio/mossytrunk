<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import BackLink from '../components/ui/BackLink.vue';
import EventEditor from '../components/events/EventEditor.vue';
import PageMenu from '../components/layout/PageMenu.vue';
import EventHeader from '../components/events/EventHeader.vue';
import DonationForm from '../components/events/DonationForm.vue';
import DonationList from '../components/events/DonationList.vue';
import EventReport from '../components/events/EventReport.vue';
import ExpenseForm from '../components/events/ExpenseForm.vue';
import ExpenseList from '../components/events/ExpenseList.vue';
import EventPreparation from '../components/planning/EventPreparation.vue';
import RestockEditor from '../components/planning/RestockEditor.vue';
import StockDiscrepancies from '../components/stock/StockDiscrepancies.vue';
import type { DonationPayload, EventDonation, EventExpense, EventPayload, ExpensePayload } from '../../domain/event.ts';
import type { Restock } from '../../domain/planning.ts';
import type { StockCheck, StockCheckLine } from '../../domain/stock.ts';
import { useEvent } from '../../application/useEvent.ts';
import { useEventMoney } from '../../application/useEventMoney.ts';
import { formatCents } from '../../i18n/useMoney.ts';
import { useReleaseWrites } from '../../application/useReleaseWrites.ts';
import { useRestockWrites } from '../../application/useRestockWrites.ts';
import { useStock } from '../../composables/useStock.ts';
import { firstError } from '../../application/loadErrors.ts';
import { listUrl } from '../../application/useQueryState.ts';
import { useMutation } from '../../application/useMutation.ts';
import { useSaved } from '../../application/useSaved.ts';
import { useCategoryColors } from '../composables/useCategoryColor.ts';

const props = defineProps<{ eventId: string }>();

const { event, report, target, preparation, loadError: eventError, load, update } = useEvent(props.eventId);
const { addExpense, reviseExpense, removeExpense, receiveDonation, removeDonation } = useEventMoney();
const { colors: categoryColors, load: loadCategories } = useCategoryColors();
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const { stockChecks, dismiss } = useStock();
const checks = ref<StockCheck[]>([]);
const checksError = ref<Error | null>(null);
const failure = firstError(eventError, checksError);
const loadChecks = () => stockChecks(props.eventId, checks, checksError);
const editOpen = ref(false);
const expenseOpen = ref(false);
const editingExpense = ref<EventExpense>();
const donationOpen = ref(false);
const restockOpen = ref(false);
const editingRestock = ref<Restock>();
const { tick } = useReleaseWrites();
const { tick: tickRestock, cancel: cancelRestock } = useRestockWrites();
const moreItems = computed(() => (event.value ? [
    { label: t('events.detail.checkOrders'), href: `/events/${event.value.id}/check` },
    { label: t('events.detail.addDonation'), select: () => { donationOpen.value = true; } },
] : []));
const upcoming = computed(() => event.value?.timing === 'upcoming');
const hasPreparation = computed(() => event.value?.timing !== 'past'
    && (upcoming.value || (preparation.value?.releases.length ?? 0) > 0 || (preparation.value?.restocks.length ?? 0) > 0));

function openRestock(restock?: Restock) {
    editingRestock.value = restock;
    restockOpen.value = true;
}

const onRestockCancelled = (restock: Restock) => run(() => cancelRestock(restock.id), t('planning.restock.toast.cancelled', { supplier: restock.supplier.name }));

const submitEvent = (payload: EventPayload) => update(props.eventId, payload);
const submitExpense = (payload: ExpensePayload) => (editingExpense.value ? reviseExpense(props.eventId, editingExpense.value.id, payload) : addExpense(props.eventId, payload));
const submitDonation = (payload: DonationPayload) => receiveDonation(props.eventId, payload);

function openExpense(expense?: EventExpense) {
    editingExpense.value = expense;
    expenseOpen.value = true;
}

async function onEventSaved(name: string) {
    editOpen.value = false;
    await done(t('events.detail.updated', { name }));
}

async function onExpenseSaved(label: string) {
    expenseOpen.value = false;
    await done(t(editingExpense.value ? 'events.detail.expenseUpdated' : 'events.detail.expenseAdded', { label }));
}

async function onRestockSaved(supplier: string) {
    restockOpen.value = false;
    await done(t(editingRestock.value ? 'planning.restock.toast.revised' : 'planning.restock.toast.planned', { supplier }));
}

async function onDismissed(line: StockCheckLine & { checkId: string }) {
    if (await run(() => dismiss(line.checkId, line.id), t('events.detail.discrepancyDismissed', { label: line.label }))) await loadChecks();
}

async function onExpenseRemoved(expense: EventExpense) {
    await run(() => removeExpense(props.eventId, expense.id), t('events.detail.expenseRemoved', { label: expense.label }));
}

async function onDonationSaved(amount: number) {
    donationOpen.value = false;
    await done(t('events.detail.donationAdded', { amount: formatCents(amount) }));
}

async function onDonationRemoved(donation: EventDonation) {
    await run(() => removeDonation(props.eventId, donation.id), t('events.detail.donationRemoved', { amount: formatCents(donation.amount) }));
}

const reload = () => Promise.all([load(), loadCategories(), loadChecks()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="event?.name ?? t('events.detail.titleFallback')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/events')">{{ t('events.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="event">
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <BaseButton variant="secondary" :href="`/events/${event.id}/stock-check`">{{ t('events.detail.stockCheck') }}</BaseButton>
                <PageMenu :items="moreItems" />
                <BaseButton @click="openExpense()">{{ t('events.detail.addExpense') }}</BaseButton>
            </template>
        </template>
        <template v-if="event" #meta><EventHeader :event="event" /></template>

        <div v-if="event" class="event-detail-page">
            <StockDiscrepancies :checks="checks" @dismiss="onDismissed" />
            <EventPreparation
                v-if="preparation && hasPreparation"
                :preparation="preparation"
                :can-prepare="upcoming"
                @prepare="openRestock()"
                @tick-step="(release, step, done) => run(() => tick(release.id, step, done))"
                @tick-restock="(restock, done) => run(() => tickRestock(restock.id, done))"
                @edit-restock="openRestock"
                @cancel-restock="onRestockCancelled"
            />

            <EventReport v-if="report" :report="report" :event-id="event.id" :timing="event.timing" :target="target ?? undefined" :category-colors="categoryColors">
                <template #aside>
                    <section class="event-detail-page__expenses" aria-labelledby="event-expenses">
                        <h3 id="event-expenses" class="event-detail-page__expenses-title">{{ t('events.detail.expenses') }}</h3>
                        <ExpenseList :expenses="event.expenses" :total="event.expensesTotal" @edit="openExpense" @remove="onExpenseRemoved" />
                    </section>
                    <section v-if="event.donations.length" class="event-detail-page__expenses" aria-labelledby="event-donations">
                        <h3 id="event-donations" class="event-detail-page__expenses-title">{{ t('events.detail.donations') }}</h3>
                        <DonationList :donations="event.donations" :total="event.donationsTotal" @remove="onDonationRemoved" />
                    </section>
                </template>
            </EventReport>
        </div>

        <BaseModal v-model:open="editOpen" :context="event?.name" :title="t('events.detail.editTitle')">
            <EventEditor v-if="event" :event="event" :submit="submitEvent" @saved="onEventSaved" @cancel="editOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="expenseOpen" :context="event?.name" :title="editingExpense ? t('events.detail.editExpense') : t('events.detail.newExpense')">
            <ExpenseForm :expense="editingExpense" :submit="submitExpense" @saved="onExpenseSaved" @cancel="expenseOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="restockOpen" size="lg" :context="event?.name" :title="editingRestock ? t('planning.restock.editTitle') : t('planning.restock.prepare')">
            <RestockEditor v-if="event" :restock="editingRestock" :event="event" @saved="onRestockSaved" @cancel="restockOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="donationOpen" size="sm" :context="event?.name" :title="t('events.detail.newDonation')">
            <DonationForm :submit="submitDonation" @saved="onDonationSaved" @cancel="donationOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.event-detail-page { display: flex; flex-direction: column; gap: var(--space-5); }
.event-detail-page__expenses + .event-detail-page__expenses { margin-top: var(--space-5); }
.event-detail-page__expenses-title { margin: 0 0 var(--space-2); font-size: var(--font-size-xl); color: var(--color-muted); }
</style>
