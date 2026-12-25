<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseSelect from '../ui/BaseSelect.vue';
import type { EventSummary } from '../../../domain/event.ts';

const props = defineProps<{ events: Pick<EventSummary, 'id' | 'name'>[] }>();
const selected = defineModel<string>({ required: true });
const { t } = useI18n();

const options = computed(() => [{ value: '', label: t('orders.eventFilter.all') }, ...props.events.map((event) => ({ value: event.id, label: event.name }))]);
</script>

<template>
    <div class="event-filter">
        <BaseSelect v-model="selected" :options="options" size="small" :aria-label="t('orders.eventFilter.label')" />
    </div>
</template>

<style scoped>
.event-filter { flex: 0 0 12rem; width: 12rem; }
.event-filter :deep(.select) { width: 100%; }
</style>
