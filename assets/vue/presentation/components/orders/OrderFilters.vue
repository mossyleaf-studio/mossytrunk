<script setup lang="ts">
import { Toggle } from 'reka-ui';
import { Unlink } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import ListToolbar from '../ui/ListToolbar.vue';
import MultiSelectFilter from '../ui/MultiSelectFilter.vue';
import EventFilter from './EventFilter.vue';
import type { EventSummary } from '../../../domain/event.ts';
import type { FilterOption } from '../../composables/useProductFilters.ts';

withDefaults(defineProps<{
    unassignedCount?: number;
    channelOptions?: FilterOption[];
    events: Pick<EventSummary, 'id' | 'name'>[];
    count?: string | null | undefined;
    total?: string | null | undefined;
    resultLabel?: string;
}>(), { unassignedCount: 0, channelOptions: () => [], count: null, total: null, resultLabel: '' });
const search = defineModel<string>('search', { required: true });
const unassigned = defineModel<boolean>('unassigned', { default: false });
const channel = defineModel<string[]>('channel', { default: () => [] });
const event = defineModel<string>('event', { required: true });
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
