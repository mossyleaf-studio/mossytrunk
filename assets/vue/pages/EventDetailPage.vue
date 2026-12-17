<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import BackLink from '../components/ui/BackLink.vue';
import EventForm from '../components/events/EventForm.vue';
import EventHeader from '../components/events/EventHeader.vue';
import DonationForm from '../components/events/DonationForm.vue';
import DonationList from '../components/events/DonationList.vue';
import EventReport from '../components/events/EventReport.vue';
import ExpenseForm from '../components/events/ExpenseForm.vue';
import ExpenseList from '../components/events/ExpenseList.vue';
import EventPreparation from '../components/planning/EventPreparation.vue';
import RestockForm from '../components/planning/RestockForm.vue';
import StockDiscrepancies from '../components/stock/StockDiscrepancies.vue';
import { useEvent } from '../composables/useEvents.js';
import { formatCents } from '../composables/useMoney.ts';
import { usePlanning } from '../composables/usePlanning.js';
import { useStock } from '../composables/useStock.js';
import { firstError } from '../composables/loadErrors.ts';
import { listUrl } from '../composables/useQueryState.js';
import { useMutation } from '../composables/useMutation.js';
import { useSaved } from '../composables/useSaved.js';
import { useTypeColors } from '../composables/useTypeColor.js';

const dirty = reactive({});

const props = defineProps({
    eventId: { type: String, required: true },
});

const { event, report, target, preparation, loadError: eventError, load, update, addExpense, reviseExpense, removeExpense, receiveDonation, removeDonation } = useEvent(props.eventId);
const { colors: typeColors, load: loadTypes } = useTypeColors();
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const { stockChecks, dismiss } = useStock();
const checks = ref([]);
const checksError = ref(null);
const failure = firstError(eventError, checksError);
const loadChecks = () => stockChecks(props.eventId, checks, checksError);
const editOpen = ref(false);
const expenseOpen = ref(false);
const editingExpense = ref(null);
const donationOpen = ref(false);
const restockOpen = ref(false);
const editingRestock = ref(null);
const { tick, tickRestock, cancelRestock } = usePlanning();
const upcoming = computed(() => event.value?.timing === 'upcoming');
const hasPreparation = computed(() => upcoming.value || preparation.value?.releases.length > 0 || preparation.value?.restocks.length > 0);

function openRestock(restock = null) {
    editingRestock.value = restock;
    restockOpen.value = true;
}

const onRestockCancelled = (restock) => run(() => cancelRestock(restock.id), t('planning.restock.toast.cancelled', { supplier: restock.supplier.name }));

const submitExpense = (payload) => (editingExpense.value ? reviseExpense(editingExpense.value.id, payload) : addExpense(payload));

function openExpense(expense = null) {
    editingExpense.value = expense;
    expenseOpen.value = true;
}

async function onEventSaved(name) {
    editOpen.value = false;
    await done(t('events.detail.updated', { name }));
}

async function onExpenseSaved(label) {
    expenseOpen.value = false;
    await done(t(editingExpense.value ? 'events.detail.expenseUpdated' : 'events.detail.expenseAdded', { label }));
}

async function onRestockSaved(supplier) {
    restockOpen.value = false;
    await done(t(editingRestock.value ? 'planning.restock.toast.revised' : 'planning.restock.toast.planned', { supplier }));
}

async function onDismissed(line) {
    if (await run(() => dismiss(line.checkId, line.id), t('events.detail.discrepancyDismissed', { label: line.label }))) await loadChecks();
}

async function onExpenseRemoved(expense) {
    await run(() => removeExpense(expense.id), t('events.detail.expenseRemoved', { label: expense.label }));
}

async function onDonationSaved(amount) {
    donationOpen.value = false;
    await done(t('events.detail.donationAdded', { amount: formatCents(amount) }));
}

async function onDonationRemoved(donation) {
    await run(() => removeDonation(donation.id), t('events.detail.donationRemoved', { amount: formatCents(donation.amount) }));
}

const reload = () => Promise.all([load(), loadTypes(), loadChecks()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="event?.name ?? t('events.detail.titleFallback')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/events')">{{ t('events.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="event">
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <BaseButton variant="secondary" :href="`/events/${event.id}/check`">{{ t('events.detail.checkOrders') }}</BaseButton>
                <BaseButton variant="secondary" :href="`/events/${event.id}/stock-check`">{{ t('events.detail.stockCheck') }}</BaseButton>
                <BaseButton variant="secondary" @click="donationOpen = true">{{ t('events.detail.addDonation') }}</BaseButton>
                <BaseButton @click="openExpense()">{{ t('events.detail.addExpense') }}</BaseButton>
            </template>
        </template>

        <div v-if="event" class="event-detail-page">
            <EventHeader :event="event" />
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

            <EventReport :report="report" :event-id="event.id" :timing="event.timing" :target="target" :type-colors="typeColors">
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

        <BaseModal v-model:open="editOpen" :dirty="dirty.editOpen" :title="t('events.detail.editTitle')">
            <EventForm v-model:dirty="dirty.editOpen" v-if="event" :event="event" :submit="update" @saved="onEventSaved" @cancel="editOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="expenseOpen" :dirty="dirty.expenseOpen" :title="editingExpense ? t('events.detail.editExpense') : t('events.detail.newExpense')">
            <ExpenseForm v-model:dirty="dirty.expenseOpen" :expense="editingExpense" :submit="submitExpense" @saved="onExpenseSaved" @cancel="expenseOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="restockOpen" :dirty="dirty.restockOpen" :title="editingRestock ? t('planning.restock.editTitle') : t('planning.restock.prepare')">
            <RestockForm v-model:dirty="dirty.restockOpen" v-if="event" :restock="editingRestock" :event="event" @saved="onRestockSaved" @cancel="restockOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="donationOpen" :dirty="dirty.donationOpen" :title="t('events.detail.newDonation')">
            <DonationForm v-model:dirty="dirty.donationOpen" :submit="receiveDonation" @saved="onDonationSaved" @cancel="donationOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.event-detail-page { display: flex; flex-direction: column; gap: var(--space-5); }
.event-detail-page__expenses + .event-detail-page__expenses { margin-top: var(--space-5); }
.event-detail-page__expenses-title { margin: 0 0 var(--space-2); font-size: 1.2rem; color: var(--color-muted); }
</style>
