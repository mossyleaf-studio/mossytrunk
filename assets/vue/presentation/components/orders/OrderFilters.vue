<script setup>
import { Toggle } from 'reka-ui';
import { Unlink } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import ListToolbar from '../ui/ListToolbar.vue';
import MultiSelectFilter from '../ui/MultiSelectFilter.vue';
import EventFilter from './EventFilter.vue';

defineProps({
    unassignedCount: { type: Number, default: 0 },
    channelOptions: { type: Array, default: () => [] },
    events: { type: Array, required: true },
    count: { type: String, default: null },
    total: { type: String, default: null },
    resultLabel: { type: String, default: '' },
});
const search = defineModel('search', { type: String, required: true });
const unassigned = defineModel('unassigned', { type: Boolean, default: false });
const channel = defineModel('channel', { type: Array, default: () => [] });
const event = defineModel('event', { type: String, required: true });
const { t } = useI18n();
</script>

<template>
    <ListToolbar :count="count" :total="total">
        <input v-model="search" class="control control--compact" type="search" :placeholder="t('orders.filters.searchPlaceholder')" :aria-label="t('orders.filters.searchLabel')">
        <EventFilter v-model="event" :events="events" />
        <MultiSelectFilter
            v-if="channelOptions.length > 1"
            v-model="channel"
            :label="t('orders.filters.channel')"
            :all-label="t('orders.filters.allChannels')"
            :options="channelOptions"
            :result-label="resultLabel"
        />
        <Toggle v-if="unassignedCount > 0 || unassigned" v-model="unassigned" class="chip chip--warning">
            <Unlink size="0.875rem" aria-hidden="true" />
            {{ t('orders.filters.unassigned', unassignedCount) }}
        </Toggle>
    </ListToolbar>
</template>
