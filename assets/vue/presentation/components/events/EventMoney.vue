<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import DonationList from './DonationList.vue';
import ExpenseList from './ExpenseList.vue';
import type { EventDetail, EventDonation, EventExpense } from '../../../domain/event.ts';

defineProps<{ event: EventDetail; untitled?: boolean }>();
const emit = defineEmits<{ edit: [expense: EventExpense]; 'remove-expense': [expense: EventExpense]; 'remove-donation': [donation: EventDonation] }>();
const { t } = useI18n();
</script>

<template>
    <section class="event-money" :aria-label="t('events.detail.expenses')">
        <h3 v-if="!untitled" class="event-money__title">{{ t('events.detail.expenses') }}</h3>
        <ExpenseList :expenses="event.expenses" :total="event.expensesTotal" @edit="emit('edit', $event)" @remove="emit('remove-expense', $event)" />
    </section>
    <section v-if="event.donations.length" class="event-money" aria-labelledby="event-donations">
        <h3 id="event-donations" class="event-money__title">{{ t('events.detail.donations') }}</h3>
        <DonationList :donations="event.donations" :total="event.donationsTotal" @remove="emit('remove-donation', $event)" />
    </section>
</template>

<style scoped>
.event-money + .event-money { margin-top: var(--space-5); }
.event-money__title { margin: 0 0 var(--space-2); font-size: var(--font-size-xl); color: var(--color-muted); }
</style>
