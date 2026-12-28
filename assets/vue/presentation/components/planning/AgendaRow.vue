<script setup lang="ts">
import { computed } from 'vue';
import { vKeepFocus } from '../../composables/holdFocus.ts';
import { ArrowRight, Brush, Clock, Pencil, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import RowActions from '../ui/RowActions.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import EventMarks from './EventMarks.vue';
import { formatDate, formatDays } from '../../../i18n/useDate.ts';
import { dueOf, itemKey } from '../../../domain/agenda.ts';
import { orderRestockUrl, ownerUrl } from '../../composables/planningLinks.ts';
import { daysBetween } from '../../../domain/days.ts';
import { useRelativeDay } from '../../../i18n/useRelativeDay.ts';
import type { AgendaEntry } from '../../../domain/agenda.ts';
import type { RestockItem, StepState } from '../../../domain/planning.ts';

const props = withDefaults(defineProps<{
    item: AgendaEntry;
    today: string;
    ticked: boolean;
    unavailable: boolean;
    motion: 'entering' | 'leaving' | null;
    editable?: boolean | undefined;
}>(), { editable: false });
const emit = defineEmits<{ tick: [item: AgendaEntry, done: boolean]; edit: [restock: RestockItem]; cancel: [restock: RestockItem] }>();
const { t } = useI18n();
const relativeDay = useRelativeDay();

type Tone = 'danger' | 'warning' | 'neutral' | 'success';
const TONES: Partial<Record<StepState, Tone>> = { late: 'danger', ongoing: 'warning', waiting: 'neutral', upcoming: 'neutral' };
const ICONS: Partial<Record<StepState, typeof Clock>> = { waiting: Clock, upcoming: Clock };
const RESTOCK_TONES: Partial<Record<StepState, Tone>> = { late: 'danger', upcoming: 'neutral', done: 'success' };

const due = computed(() => dueOf(props.item));
const restockTitle = computed(() => (props.item.kind === 'restock' ? t('planning.restock.item.title', { supplier: props.item.supplier.name }) : ''));
const span = computed(() => (props.item.kind === 'restock' ? 1 : daysBetween(props.item.start, props.item.end) + 1));
const menuOf = (restock: RestockItem) => [
    { label: t('planning.restock.item.edit', { supplier: restock.supplier.name }), icon: Pencil, run: () => emit('edit', restock) },
    {
        label: t('planning.restock.item.cancel', { supplier: restock.supplier.name }),
        title: t('planning.restock.item.cancelTitle', { item: t('planning.restock.item.title', { supplier: restock.supplier.name }) }),
        message: t('planning.restock.item.cancelMessage'),
        confirmLabel: t('planning.restock.item.confirmCancel'),
        icon: Trash2,
        destructive: true,
        run: () => emit('cancel', restock),
    },
];
const dayOfStep = computed(() => (props.item.kind !== 'restock' && ['ongoing', 'waiting'].includes(props.item.state) && span.value > 1 ? daysBetween(props.item.start, props.today) + 1 : null));
</script>

<template>
    <li
        v-keep-focus
        :class="['agenda-row', `agenda-row--${item.state}`, { 'agenda-row--ticked': ticked, 'agenda-row-enter-active': motion === 'entering', 'agenda-row-leave-active': motion === 'leaving' }]"
        :data-key="itemKey(item)"
        :inert="motion === 'leaving'"
    >
        <BaseCheckbox drawn :model-value="ticked" :aria-label="item.kind === 'restock' ? t('planning.restock.item.ordered') : item.kind === 'commission' ? item.title : item.label" :unavailable="unavailable" @update:model-value="emit('tick', item, $event === true)" />

        <span class="agenda-row__what">
            <span class="agenda-row__title">
                <template v-if="item.kind === 'restock'">
                    {{ restockTitle }}
                    <span v-if="item.note" class="agenda-row__note">{{ item.note }}</span>
                </template>
                <a v-else-if="item.kind === 'commission'" :href="`/commissions/${item.id}`">{{ item.title }}</a>
                <template v-else>{{ item.label }}</template>
                <span class="agenda-row__strike" aria-hidden="true">
                    <span class="agenda-row__stroke">
                        <template v-if="item.kind === 'restock'"><span :data-text="restockTitle" /> <span v-if="item.note" class="agenda-row__note" :data-text="item.note" /></template>
                        <span v-else :data-text="item.kind === 'commission' ? item.title : item.label" />
                    </span>
                </span>
            </span>
            <span class="agenda-row__context">
                <template v-if="item.kind === 'restock'">
                    {{ item.event ? t('planning.agenda.for', { name: item.event.name }) : t('planning.restock.item.target', { day: formatDate(item.day) }) }}
                    <EventMarks :status="item.event?.status" :approximate="item.event?.approximate" />
                </template>
                <template v-else-if="item.kind === 'commission'">
                    <span class="agenda-row__kind"><Brush size="0.875rem" aria-hidden="true" />{{ t('planning.commission.tag') }}</span>
                    <span>· {{ item.customer }}</span>
                    <span>· {{ t('planning.agenda.duration', { n: formatDays(item.plannedDays) }, item.plannedDays) }}</span>
                    <span v-if="item.afterDelivery" class="agenda-row__warning">· {{ t('planning.commission.afterDelivery') }}</span>
                </template>
                <template v-else>
                    <a :href="ownerUrl(item.owner)">{{ item.owner.name }}</a>
                    <ArrowRight class="agenda-row__arrow" size="0.875rem" aria-hidden="true" />
                    <span>{{ item.event?.name ?? t('planning.timeline.releaseOn', { day: formatDate(item.release.day) }) }}</span>
                    <EventMarks :status="item.event?.status" :approximate="item.event?.approximate" />
                    <span v-if="item.duration > 1" class="agenda-row__duration">· {{ t('planning.agenda.duration', { n: formatDays(item.duration) }, item.duration) }}</span>
                </template>
                <span v-if="dayOfStep" class="agenda-row__progress">· {{ t('planning.agenda.dayOf', { day: dayOfStep, days: span }) }}</span>
            </span>
        </span>

        <span class="agenda-row__when">
            <span class="agenda-row__date">{{ formatDate(due) }}</span>
            <span class="agenda-row__relative">{{ relativeDay(today, due) }}</span>
        </span>

        <span class="agenda-row__end">
            <span class="agenda-row__status">
                <StatusBadge v-if="item.kind === 'restock'" :tone="RESTOCK_TONES[item.state] ?? 'neutral'" :icon="ICONS[item.state] ?? null">{{ t(`planning.restock.states.${item.state}`, { day: formatDate(item.orderedOn) }) }}</StatusBadge>
                <StatusBadge v-else :tone="TONES[item.state] ?? 'neutral'" :icon="ICONS[item.state] ?? null">{{ t(`planning.states.${item.state}`) }}</StatusBadge>
            </span>
            <span v-if="item.kind === 'restock'" class="agenda-row__actions">
                <BaseButton v-if="!item.ordered" variant="secondary" :href="orderRestockUrl(item)">{{ t('planning.restock.item.order') }}</BaseButton>
                <RowActions v-if="editable" :name="item.supplier.name" :items="menuOf(item)" />
            </span>
        </span>
    </li>
</template>

<style scoped>
.agenda-row {
    display: grid;
    grid-column: 1 / -1;
    grid-template-columns: subgrid;
    align-items: center;
    gap: var(--space-4);
    min-height: 3rem;
    padding: var(--space-2) 0;
    border-top: 0.0625rem solid var(--color-border);
}

.agenda-row:first-child { border-top: none; }
.agenda-row__what { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-width: 0; }
.agenda-row__title { position: relative; color: var(--color-ink); font-weight: 600; overflow-wrap: anywhere; }
.agenda-row__strike, .agenda-row__stroke { display: block; }
.agenda-row__strike { position: absolute; inset: 0; overflow: hidden; color: transparent; text-decoration: line-through var(--color-ink); pointer-events: none; user-select: none; translate: -100% 0; }
.agenda-row__stroke { translate: 100% 0; }
.agenda-row__stroke [data-text]::before { content: attr(data-text); }
.agenda-row__stroke .agenda-row__note { color: transparent; }
.agenda-row--ticked .agenda-row__strike, .agenda-row--ticked .agenda-row__stroke { translate: 0 0; }
.agenda-row__title a { color: inherit; }
.agenda-row__kind { display: inline-flex; align-items: center; gap: var(--space-1); color: var(--color-ink); font-weight: 600; }
.agenda-row__warning { color: var(--color-danger); font-weight: 600; }
.agenda-row__note { margin-left: var(--space-1); color: var(--color-muted); font-weight: 400; }
.agenda-row__context { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); color: var(--color-muted); font-size: var(--font-size-sm); }
.agenda-row__context a { color: var(--color-text); }
.agenda-row__arrow { flex-shrink: 0; color: var(--color-subtle); }
.agenda-row__progress { color: var(--color-warning); font-weight: 600; font-variant-numeric: tabular-nums; }
.agenda-row__when { display: flex; gap: var(--space-3); white-space: nowrap; font-variant-numeric: tabular-nums; }
.agenda-row__date { flex: 0 0 6.5rem; color: var(--color-muted); font-size: var(--font-size-sm); }
.agenda-row__relative { color: var(--color-ink); font-weight: 600; }
.agenda-row--late .agenda-row__relative { color: var(--color-danger); }
.agenda-row__end { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
.agenda-row__actions { display: flex; align-items: center; justify-content: flex-end; gap: var(--space-3); }

.agenda-row.agenda-row-leave-active { opacity: 0; pointer-events: none; }

@media (prefers-reduced-motion: no-preference) {
    .agenda-row__strike, .agenda-row__stroke { transition: translate var(--duration-200) var(--ease-out); }
    .agenda-row.agenda-row-leave-active { animation: agenda-row-leave var(--duration-120) var(--ease-out); }
    .agenda-row-enter-active { animation: fade-in var(--duration-120) var(--ease-out); }
}

@keyframes agenda-row-leave { from { opacity: 1; } }

@container (max-width: 56rem) {
    .agenda-row { gap: var(--space-2) var(--space-3); }
    .agenda-row > :nth-child(n + 2) { grid-column: 2; }
    .agenda-row__end { flex-wrap: wrap; justify-content: flex-start; gap: var(--space-2) var(--space-4); }
}
</style>
