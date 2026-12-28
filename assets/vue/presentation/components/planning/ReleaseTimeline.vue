<script setup lang="ts">
import { CalendarClock, Clock, Pencil } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import { useMutationBusy } from '../../../application/useMutation.ts';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import IconButton from '../ui/IconButton.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import EventMarks from './EventMarks.vue';
import { formatDate, formatDateSpan, formatDays } from '../../../i18n/useDate.ts';
import type { Release, StepState } from '../../../domain/planning.ts';

withDefaults(defineProps<{
    release: Release;
    editable?: boolean | undefined;
    readonly?: boolean | undefined;
}>(), { editable: false, readonly: false });
const emit = defineEmits<{ tick: [step: string, done: boolean]; edit: []; cancel: [] }>();
const { t } = useI18n();
const busy = useMutationBusy();

const ICONS: Partial<Record<StepState, typeof Clock>> = { waiting: Clock, upcoming: Clock };
const TONES: Record<StepState, 'danger' | 'warning' | 'neutral' | 'success'> = { late: 'danger', ongoing: 'warning', waiting: 'neutral', done: 'success', upcoming: 'neutral' };
</script>

<template>
    <section class="release-timeline" :aria-label="t('planning.timeline.label')">
        <header class="release-timeline__header">
            <p class="release-timeline__release">
                <CalendarClock size="1rem" aria-hidden="true" />
                {{ t('planning.timeline.releaseOn', { day: formatDate(release.day) }) }}
                <span v-if="release.event" class="release-timeline__event">· {{ release.event.name }}</span>
                <EventMarks :status="release.event?.status" :approximate="release.event?.approximate" />
            </p>
            <StatusBadge v-if="release.tight" tone="danger">{{ t('planning.timeline.tight') }}</StatusBadge>
            <div v-if="editable" class="release-timeline__actions">
                <IconButton :icon="Pencil" :label="t('planning.timeline.edit', { day: formatDate(release.day) })" @click="emit('edit')" />
                <ConfirmButton
                    destructive
                    :label="t('planning.timeline.cancel')"
                    :title="t('planning.timeline.cancelTitle', { day: formatDate(release.day) })"
                    :cancel-label="t('planning.timeline.keep')"
                    :message="t('planning.timeline.cancelMessage')"
                    @confirm="emit('cancel')"
                />
            </div>
        </header>
        <ol v-if="release.steps.length" class="release-timeline__steps">
            <li v-for="step in release.steps" :key="step.label" :class="['release-timeline__step', { 'release-timeline__step--done': step.done }]">
                <BaseCheckbox :model-value="step.done" :aria-label="step.label" :disabled="readonly" :unavailable="busy" @update:model-value="emit('tick', step.label, $event)" />
                <span class="release-timeline__label">
                    {{ step.label }}
                    <span v-if="step.waiting" class="release-timeline__hint">{{ t('planning.timeline.waiting') }}</span>
                    <span v-if="step.perDesign" class="release-timeline__hint">{{ t('planning.timeline.perDesign', { total: formatDays(step.duration), days: formatDays(step.days) }, step.duration) }}</span>
                </span>
                <span class="release-timeline__dates">{{ formatDateSpan(step.start, step.end) }}</span>
                <StatusBadge :tone="TONES[step.state]" :icon="ICONS[step.state]">{{ t(`planning.states.${step.state}`) }}</StatusBadge>
            </li>
        </ol>
        <p v-else class="release-timeline__empty">{{ t('planning.timeline.noSteps') }}</p>
    </section>
</template>

<style scoped>
.release-timeline { container-type: inline-size; display: flex; flex-direction: column; gap: var(--space-3); padding: var(--space-4); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
.release-timeline__header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); }
.release-timeline__release { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); min-width: 0; margin: 0; color: var(--color-ink); font-weight: 600; overflow-wrap: anywhere; }
.release-timeline__release svg { flex: none; }
.release-timeline__event { color: var(--color-muted); font-weight: 400; }
.release-timeline__actions { display: flex; align-items: center; gap: var(--space-3); }
.release-timeline__steps { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.release-timeline__step { display: grid; grid-template-columns: 1.5rem minmax(10rem, 1fr) 14rem 7rem; align-items: center; gap: var(--space-3); min-height: 3rem; padding: var(--space-2) 0; border-top: 0.0625rem solid var(--color-border); }
.release-timeline__label { min-width: 0; overflow-wrap: anywhere; }
.release-timeline__step--done .release-timeline__label { color: var(--color-muted); }
.release-timeline__hint { color: var(--color-muted); font-size: var(--font-size-sm); }
.release-timeline__step :deep(.status-badge) { justify-self: start; }
.release-timeline__dates { white-space: nowrap; color: var(--color-muted); font-size: var(--font-size-sm); font-variant-numeric: tabular-nums; text-align: right; }

@container (max-width: 40rem) {
    .release-timeline__step { grid-template-columns: auto minmax(0, 1fr); padding: var(--space-2) 0; }
    .release-timeline__step > :nth-child(n + 3) { grid-column: 2; justify-self: start; }
}
.release-timeline__empty { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
