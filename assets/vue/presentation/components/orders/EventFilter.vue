<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseSelect from '../ui/BaseSelect.vue';

const props = defineProps({
    events: { type: Array, required: true },
});
const selected = defineModel({ type: String, required: true });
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
