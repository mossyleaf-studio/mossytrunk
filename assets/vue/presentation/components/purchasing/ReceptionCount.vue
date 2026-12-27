<script setup lang="ts">
import { computed } from 'vue';
import { TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import StatusBadge from '../ui/StatusBadge.vue';

const props = defineProps<{ ordered: number }>();
const emit = defineEmits<{ conform: []; next: [] }>();
const count = defineModel<number | null | undefined>({ required: true });
const { t } = useI18n();

const delta = computed(() => (count.value === null || count.value === undefined ? null : count.value - props.ordered));
const verdict = computed(() => {
    if (delta.value === null) return null;
    if (delta.value > 0) return { tone: 'warning' as const, icon: TriangleAlert, text: t('purchasing.reception.more', { count: delta.value }) };
    if (delta.value < 0) return { tone: 'danger' as const, icon: null, text: t('purchasing.reception.less', { count: -delta.value }) };
    return { tone: 'success' as const, icon: null, text: t('purchasing.reception.conform') };
});
</script>

<template>
    <div class="reception-count">
        <BaseButton variant="secondary" data-focus="conform" @click="emit('conform')">{{ t('purchasing.reception.allArrived', { count: ordered }) }}</BaseButton>
        <span class="reception-count__or">{{ t('purchasing.reception.or') }}</span>
        <label class="reception-count__received">
            <span>{{ t('purchasing.reception.receivedQuantity') }}</span>
            <BaseNumberField v-model="count" :min="0" :label="t('purchasing.reception.receivedQuantity')" @keydown.enter.prevent="$event.repeat || emit('next')" />
        </label>
        <Transition name="reception-count__verdict">
            <StatusBadge v-if="verdict" :tone="verdict.tone" :icon="verdict.icon" class="reception-count__verdict">{{ verdict.text }}</StatusBadge>
        </Transition>
    </div>
</template>

<style scoped>
.reception-count { display: flex; align-items: flex-end; gap: var(--space-3); flex-wrap: wrap; padding: var(--space-4); border-radius: var(--radius); background: var(--color-bg); }
.reception-count__or { padding-bottom: var(--space-2); color: var(--color-muted); }
.reception-count__received { display: flex; flex-direction: column; gap: var(--space-1); width: 9rem; font-size: var(--font-size-md); }
.reception-count__verdict { margin-bottom: var(--space-2); }

@media (prefers-reduced-motion: no-preference) {
    .reception-count__verdict-enter-active { transition: transform var(--duration-160) var(--ease-out), opacity var(--duration-160) var(--ease-out); }
    .reception-count__verdict-enter-from { transform: scale(0.95); opacity: 0; }
}
</style>
