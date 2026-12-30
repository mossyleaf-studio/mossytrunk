<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import BackLink from '../components/ui/BackLink.vue';
import EventEditor from '../components/events/EventEditor.vue';
import PageMenu from '../components/layout/PageMenu.vue';
import EventHeader from '../components/events/EventHeader.vue';
import DonationForm from '../components/events/DonationForm.vue';
import ApplicationCard from '../components/events/ApplicationCard.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import ReleaseDialog from '../components/planning/ReleaseDialog.vue';
import { STATUS_ICONS, STATUS_TONES } from '../components/events/eventTexts.ts';
import type { Release } from '../../domain/planning.ts';
import EventMoney from '../components/events/EventMoney.vue';
import EventReport from '../components/events/EventReport.vue';
import ExpenseForm from '../components/events/ExpenseForm.vue';
import EventPreparation from '../components/planning/EventPreparation.vue';
import RestockEditor from '../components/planning/RestockEditor.vue';
import StockDiscrepancies from '../components/stock/StockDiscrepancies.vue';
import type { DonationPayload, EventDonation, EventExpense, EventPayload, ExpensePayload, EventDays } from '../../domain/event.ts';
import type { EventStatus } from '../../domain/eventApplication.ts';
import type { Restock } from '../../domain/planning.ts';
import type { StockCheckLine } from '../../domain/stock.ts';
import { useEvent } from '../../application/useEvent.ts';
import { useEventMoney } from '../../application/useEventMoney.ts';
import { formatCents } from '../../i18n/useMoney.ts';
import { useReleaseWrites } from '../../application/useReleaseWrites.ts';
import { useRestockWrites } from '../../application/useRestockWrites.ts';
import { useStockChecks } from '../../application/useStockChecks.ts';
import { firstError } from '../../application/loadErrors.ts';
import { listUrl } from '../../application/useQueryState.ts';
import { useMutation } from '../../application/useMutation.ts';
import { useSaved } from '../../application/useSaved.ts';
import { isCalledOff } from '../../domain/eventApplication.ts';
import { useCategoryColors } from '../composables/useCategoryColor.ts';
import { focusHeading } from '../composables/focusHeading.ts';

const props = defineProps<{ eventId: string }>();

const { event, report, target, preparation, loadError: eventError, load, update, changeStatus } = useEvent(props.eventId);
const { addExpense, reviseExpense, removeExpense, receiveDonation, removeDonation } = useEventMoney();
const { colors: categoryColors, load: loadCategories } = useCategoryColors();
const { run, hold, busy } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const { checks, loadError: checksError, load: loadChecks, dismiss } = useStockChecks(props.eventId);
const failure = firstError(eventError, checksError);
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
const confirmed = computed(() => event.value?.status === 'confirmed');
const calledOff = computed(() => Boolean(event.value && isCalledOff(event.value.status)));
const upcoming = computed(() => !calledOff.value && event.value?.timing === 'upcoming');
const hasPreparation = computed(() => event.value?.timing !== 'past'
    && (upcoming.value || (preparation.value?.releases.length ?? 0) > 0 || (preparation.value?.restocks.length ?? 0) > 0));

const askingDays = ref(false);
const releaseOpen = ref(false);
const editingRelease = ref<Release>();
const calledOffAs = computed(() => (event.value?.status === 'refused' || event.value?.status === 'dropped' ? event.value.status : null));

function openRelease(release: Release) {
    editingRelease.value = release;
    releaseOpen.value = true;
}

async function keepFocusAfterRelease() {
    await nextTick();
    if (!preparation.value?.releases.some(({ id }) => id === editingRelease.value?.id)) focusHeading('.event-detail-page__preparation .card__title', '.app-layout__title');
    else if (document.activeElement === document.body) await focusEdit();
}
const updated = () => t('events.detail.updated', { name: event.value?.name ?? '' });

async function focusOn(element: HTMLElement | null | undefined) {
    await nextTick();
    element?.focus({ preventScroll: true });
}

const focusEdit = () => focusOn(document.querySelector<HTMLElement>('.event-detail-page__edit'));

async function answer(to: EventStatus) {
    if (!event.value) return;
    const from = event.value.status;
    if (to === 'confirmed' && event.value.approximate) {
        askingDays.value = true;
        return;
    }
    let changed = false;
    if (!(await run(async () => { changed = await changeStatus(from, to); }, () => (changed ? updated() : '')))) return;
    askingDays.value = false;
    await focusEdit();
}

async function confirmDays(days: EventDays) {
    await hold(async () => {
        const changed = await changeStatus('applied', 'confirmed', days);
        askingDays.value = false;
        await focusEdit();
        if (changed) await done(updated());
        else await load();
    });
}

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
                <BaseButton class="event-detail-page__edit" variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <Transition name="status-fade">
                    <span v-if="confirmed" class="event-detail-page__actions">
                        <BaseButton variant="secondary" :href="`/events/${event.id}/stock-check`">{{ t('events.detail.stockCheck') }}</BaseButton>
                        <PageMenu :items="moreItems" />
                    </span>
                </Transition>
                <BaseButton v-if="confirmed" @click="openExpense()">{{ t('events.detail.addExpense') }}</BaseButton>
            </template>
        </template>
        <template #badge>
            <Transition name="status-fade">
                <span v-if="event && !confirmed" :key="event.status">
                    <StatusBadge :tone="STATUS_TONES[event.status]" :icon="STATUS_ICONS[event.status]">{{ t(`events.status.${event.status}`) }}</StatusBadge>
                </span>
            </Transition>
        </template>
        <template v-if="event" #meta><EventHeader :event="event" /></template>

        <div v-if="event" class="event-detail-page">
            <ApplicationCard v-if="!confirmed" :event="event" :busy="busy" :asking-days="askingDays" :submit-days="confirmDays" @answer="answer" @cancel-days="askingDays = false" />
            <BaseCard v-if="event.notes" :title="t('events.detail.notes')">
                <p class="event-detail-page__notes">{{ event.notes }}</p>
            </BaseCard>
            <StockDiscrepancies :checks="checks" @dismiss="onDismissed" />
            <EventPreparation
                v-if="preparation && hasPreparation"
                class="event-detail-page__preparation"
                :preparation="preparation"
                :can-prepare="upcoming"
                :can-edit="event.timing === 'upcoming'"
                :estimated-start="event.approximate ? event.startDate : null"
                :called-off="calledOffAs"
                :editable-releases="!confirmed"
                @edit-release="openRelease"
                @prepare="openRestock()"
                @tick-step="(release, step, done) => run(() => tick(release.id, step, done))"
                @tick-restock="(restock, done) => run(() => tickRestock(restock.id, done))"
                @edit-restock="openRestock"
                @cancel-restock="onRestockCancelled"
            />

            <EventReport v-if="confirmed && report" :report="report" :event-id="event.id" :timing="event.timing" :target="target" :category-colors="categoryColors">
                <template #aside>
                    <EventMoney :event="event" @edit="openExpense" @remove-expense="onExpenseRemoved" @remove-donation="onDonationRemoved" />
                </template>
            </EventReport>
            <BaseCard v-else-if="!confirmed" :title="t('events.detail.expenses')">
                <template #actions><BaseButton variant="secondary" @click="openExpense()">{{ t('events.detail.addExpense') }}</BaseButton></template>
                <p class="event-detail-page__note">{{ t('events.detail.notCounted') }}</p>
                <EventMoney :event="event" untitled @edit="openExpense" @remove-expense="onExpenseRemoved" @remove-donation="onDonationRemoved" />
            </BaseCard>
        </div>

        <BaseModal v-model:open="editOpen" :context="event?.name" :title="t('events.detail.editTitle')">
            <EventEditor v-if="event" :event="event" :submit="submitEvent" @saved="onEventSaved" @cancel="editOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="expenseOpen" :context="event?.name" :title="editingExpense ? t('events.detail.editExpense') : t('events.detail.newExpense')">
            <ExpenseForm :expense="editingExpense" :submit="submitExpense" @saved="onExpenseSaved" @cancel="expenseOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="restockOpen" size="lg" :context="event?.name" :title="editingRestock ? t('planning.restock.editTitle') : t('planning.restock.prepare')">
            <RestockEditor v-if="event" v-bind="editingRestock ? { restock: editingRestock } : {}" :event="calledOff ? undefined : event" @saved="onRestockSaved" @cancel="restockOpen = false" />
        </BaseModal>
        <ReleaseDialog v-model:open="releaseOpen" :release="editingRelease" :reload="load" @saved="keepFocusAfterRelease" />
        <BaseModal v-model:open="donationOpen" size="sm" :context="event?.name" :title="t('events.detail.newDonation')">
            <DonationForm :submit="submitDonation" @saved="onDonationSaved" @cancel="donationOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.event-detail-page { display: flex; flex-direction: column; gap: var(--space-5); }
.event-detail-page__actions { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.event-detail-page__note { margin: 0 0 var(--space-3); color: var(--color-muted); }
.event-detail-page__notes { margin: 0; white-space: pre-line; overflow-wrap: anywhere; }
</style>
