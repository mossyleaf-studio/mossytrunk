<script setup lang="ts">
import { computed } from 'vue';
import { TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import { ScrollAreaRoot, ScrollAreaScrollbar, ScrollAreaThumb, ScrollAreaViewport, TooltipArrow, TooltipContent, TooltipPortal, TooltipRoot, TooltipTrigger } from 'reka-ui';
import EmptyState from '../ui/EmptyState.vue';
import { rowOf } from './calendarRows.ts';
import { formatMonth } from '../../../i18n/useDate.ts';
import { calendarGroups, shiftMonth, type Period } from '../../../domain/eventCalendar.ts';
import { daysBetween } from '../../../domain/days.ts';
import type { UnconfirmedEvent } from '../../../domain/eventApplication.ts';

const MONTHS_DRAWN_AROUND = 3;

const props = defineProps<{ events: UnconfirmedEvent[]; period: Period; today: string }>();
const { t } = useI18n();

const groups = computed(() => calendarGroups(props.events, props.period, props.today)
    .map((group) => ({ key: group.key, rows: group.events.map((event) => rowOf(event, props.events, props.period, props.today)) })));

const months = computed(() => Array.from({ length: 12 + 2 * MONTHS_DRAWN_AROUND }, (_, index) => {
    const month = shiftMonth(props.period.month, index - MONTHS_DRAWN_AROUND);
    const shown = month >= props.period.month && month < shiftMonth(props.period.month, 12);
    const withYear = month === props.period.month || month.endsWith('-01');

    return {
        month,
        shown,
        name: withYear ? `${formatMonth(month)} ${month.slice(0, 4)}` : formatMonth(month),
        from: daysBetween(props.period.start, `${month}-01`),
        span: daysBetween(`${month}-01`, `${shiftMonth(month, 1)}-01`),
    };
}));

const todayAt = computed(() => daysBetween(props.period.start, props.today));
const todayShown = computed(() => props.today >= props.period.start && props.today <= props.period.end);

function reveal({ target }: Event) {
    if (target instanceof HTMLElement) target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}

function stayPut({ target }: Event) {
    if (target instanceof HTMLElement) target.scrollLeft = 0;
}
</script>

<template>
    <div class="event-calendar" :style="{ '--days': period.days, '--today': todayAt }">
        <EmptyState v-if="!groups.length">{{ t('events.calendar.emptyPeriod') }}</EmptyState>
        <ScrollAreaRoot v-else class="event-calendar__scroll" type="auto">
            <ScrollAreaViewport class="event-calendar__viewport">
                <div class="event-calendar__chart">
                    <div class="event-calendar__row event-calendar__row--months">
                        <span class="event-calendar__label" />
                        <span class="event-calendar__track" @scroll="stayPut">
                            <span class="event-calendar__slide">
                                <span v-for="month in months" :key="month.month" class="event-calendar__month" :aria-hidden="!month.shown || undefined" :style="{ '--from': month.from, '--span': month.span }">{{ month.name }}</span>
                                <span class="event-calendar__today-label" :aria-hidden="!todayShown || undefined">{{ t('events.calendar.today') }}</span>
                            </span>
                        </span>
                    </div>

                    <section v-for="group in groups" :key="group.key" class="event-calendar__group" :aria-labelledby="`event-calendar-${group.key}`">
                        <h2 :id="`event-calendar-${group.key}`" class="event-calendar__heading">{{ t(`events.calendar.groups.${group.key}`) }}</h2>
                        <ul class="event-calendar__rows">
                            <li v-for="row in group.rows" :key="row.id" class="event-calendar__row">
                                <span class="event-calendar__label">
                                    <a class="event-calendar__name" :href="`/events/${row.id}`">{{ row.name }}</a>
                                    <span class="event-calendar__meta">{{ row.dates }}</span>
                                    <span class="event-calendar__reading">{{ row.reading }}</span>
                                    <span v-if="row.unknownEnd" class="event-calendar__meta">{{ row.unknownEnd }}</span>
                                    <span v-for="text in row.overlaps" :key="text" class="event-calendar__overlap"><TriangleAlert size="0.875rem" aria-hidden="true" />{{ text }}</span>
                                </span>
                                <span class="event-calendar__track" @scroll="stayPut">
                                    <span class="event-calendar__slide">
                                        <i v-for="month in months" :key="month.month" class="event-calendar__gridline" :style="{ '--from': month.from }" />
                                        <TooltipRoot v-for="each in row.marks" :key="each.kind">
                                            <TooltipTrigger as-child>
                                                <span
                                                    role="img"
                                                    :tabindex="each.shown ? 0 : undefined"
                                                    :aria-hidden="!each.shown || undefined"
                                                    :aria-label="each.label"
                                                    @focus="reveal"
                                                    :class="['event-calendar__mark', `event-calendar__mark--${each.kind}`]"
                                                    :style="{ '--from': each.from, '--span': each.span }"
                                                />
                                            </TooltipTrigger>
                                            <TooltipPortal>
                                                <TooltipContent class="event-calendar__tooltip" side="top" :side-offset="4">
                                                    {{ each.label }}
                                                    <TooltipArrow class="event-calendar__arrow" :width="8" :height="4" />
                                                </TooltipContent>
                                            </TooltipPortal>
                                        </TooltipRoot>
                                        <i class="event-calendar__today" aria-hidden="true" />
                                    </span>
                                </span>
                            </li>
                        </ul>
                    </section>
                </div>
            </ScrollAreaViewport>
            <ScrollAreaScrollbar class="event-calendar__scrollbar" orientation="horizontal">
                <ScrollAreaThumb class="event-calendar__thumb" />
            </ScrollAreaScrollbar>
        </ScrollAreaRoot>

        <ul class="event-calendar__legend" :aria-label="t('events.calendar.legend')">
            <li><i class="event-calendar__sample event-calendar__mark--application" aria-hidden="true" />{{ t('events.calendar.legendApplication') }}</li>
            <li><i class="event-calendar__sample event-calendar__mark--days" aria-hidden="true" />{{ t('events.calendar.legendDays') }}</li>
            <li><i class="event-calendar__sample event-calendar__mark--approximate" aria-hidden="true" />{{ t('events.calendar.legendApproximate') }}</li>
            <li><span class="event-calendar__unknown" aria-hidden="true">?</span>{{ t('events.calendar.legendUnknown') }}</li>
        </ul>
    </div>
</template>

<style scoped>
.event-calendar { --label-width: 15rem; --mark-min: 0.375rem; display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.event-calendar__scroll { overflow: hidden; }
.event-calendar__scroll :deep(.event-calendar__viewport) { width: 100%; scroll-padding-left: var(--label-width); }
.event-calendar__chart { width: 100%; }

.event-calendar__rows,
.event-calendar__legend { margin: 0; padding: 0; list-style: none; }

.event-calendar__row { display: flex; min-height: 3.5rem; border-top: 0.0625rem solid var(--color-border); }
.event-calendar__row--months { min-height: 3rem; border-top: 0; }
.event-calendar__heading { position: sticky; left: 0; width: max-content; margin: 0; padding: var(--space-3) 0 var(--space-1); font-family: var(--font-body); font-size: var(--font-size-xs); font-weight: 600; letter-spacing: var(--tracking-caps); text-transform: uppercase; color: var(--color-muted); }

.event-calendar__label {
    position: sticky;
    left: 0;
    z-index: 2;
    display: flex;
    flex: 0 0 var(--label-width);
    flex-direction: column;
    justify-content: center;
    min-width: 0;
    padding: var(--space-2) var(--space-3) var(--space-2) 0;
    border-right: 0.0625rem solid var(--color-border);
    background: var(--color-surface);
    overflow-wrap: anywhere;
}

.event-calendar__name { font-weight: 600; font-size: var(--font-size-md); }
.event-calendar__meta { color: var(--color-muted); font-size: var(--font-size-xs); }
.event-calendar__reading { font-size: var(--font-size-sm); }
.event-calendar__overlap { display: flex; align-items: baseline; gap: var(--space-1); color: var(--color-ink); font-size: var(--font-size-xs); font-weight: 600; }
.event-calendar__overlap svg { flex: none; align-self: center; color: var(--color-warning); }

.event-calendar__track { position: relative; flex: 1 1 auto; min-width: 0; overflow: hidden; }
.event-calendar__slide { position: absolute; inset: 0; }

.event-calendar__month,
.event-calendar__gridline,
.event-calendar__mark { position: absolute; left: calc(100% * var(--from) / var(--days)); }

.event-calendar__month { top: 0; bottom: 0; display: flex; align-items: flex-end; width: calc(100% * var(--span) / var(--days)); padding: 0 var(--space-1) var(--space-1); border-left: 0.0625rem solid var(--color-border); color: var(--color-muted); font-size: var(--font-size-xs); line-height: 1.2; }
.event-calendar__month[aria-hidden],
.event-calendar__mark[aria-hidden],
.event-calendar__today-label[aria-hidden] { visibility: hidden; transition: visibility 0s var(--duration-240); }
.event-calendar__gridline { top: 0; bottom: 0; width: 0.0625rem; background: var(--color-border); }

.event-calendar__mark { width: max(var(--mark-min), 100% * var(--span) / var(--days)); outline: none; }
.event-calendar__mark:not([aria-hidden]) { left: min(100% * var(--from) / var(--days), 100% - var(--mark-min)); }
.event-calendar__mark:focus-visible { box-shadow: var(--focus-ring); }

.event-calendar__mark--days { top: calc(50% - 0.0625rem); height: 1rem; background: var(--color-accent); border-radius: var(--radius-sm); }
.event-calendar__mark--approximate { top: calc(50% - 0.0625rem); height: 1rem; border: 0.125rem dashed var(--color-ink); background: repeating-linear-gradient(135deg, var(--color-accent-soft) 0 0.25rem, transparent 0.25rem 0.5rem); }

.event-calendar__mark--application,
.event-calendar__mark--opening,
.event-calendar__mark--closing { top: calc(50% - var(--space-3)); height: 0.5rem; }
.event-calendar__mark--application { border-inline: 0.125rem solid var(--color-ink); background: linear-gradient(var(--color-ink), var(--color-ink)) center / 100% 0.125rem no-repeat; }
.event-calendar__mark--opening,
.event-calendar__mark--closing { background: var(--color-ink); width: 0.1875rem; }
.event-calendar__mark--opening::after,
.event-calendar__mark--closing::before,
.event-calendar__unknown { color: var(--color-ink); font-size: var(--font-size-xs); font-weight: 700; line-height: 0.5rem; white-space: nowrap; }
.event-calendar__mark--opening::after { position: absolute; left: 100%; content: "┄?"; }
.event-calendar__mark--closing::before { position: absolute; right: 100%; content: "?┄"; }

.event-calendar__today { position: absolute; top: 0; bottom: 0; left: calc(100% * (var(--today) + 0.5) / var(--days)); width: 0.125rem; margin-left: -0.0625rem; background: var(--color-danger); pointer-events: none; }
.event-calendar__today-label { position: absolute; top: 0; left: calc(100% * (var(--today) + 0.5) / var(--days)); padding: 0 var(--space-1); border-radius: var(--radius-sm); background: var(--color-danger); color: var(--color-surface); font-size: var(--font-size-2xs); font-weight: 600; white-space: nowrap; transform: translateX(calc(-100% * var(--today) / var(--days))); }

.event-calendar__legend { display: flex; flex-wrap: wrap; gap: var(--space-4); color: var(--color-muted); font-size: var(--font-size-sm); }
.event-calendar__legend li { display: flex; align-items: center; gap: var(--space-2); }
.event-calendar__legend .event-calendar__sample { position: static; width: 1.5rem; }

.event-calendar__scrollbar { display: flex; height: 0.5rem; padding: 0.0625rem; touch-action: none; user-select: none; }
.event-calendar__thumb { flex: 1; border-radius: var(--radius-pill); background: var(--color-border-strong); }

@media (max-width: 48rem) {
    .event-calendar { --label-width: 9rem; }
    .event-calendar__chart { width: 46rem; }
}
</style>

<style>
.event-calendar__tooltip {
    z-index: var(--z-tooltip);
    max-width: 18rem;
    padding: var(--space-2) var(--space-3);
    border-radius: var(--radius-inner);
    background: var(--color-ink);
    color: var(--color-surface);
    font-size: var(--font-size-sm);
    animation: fade-in var(--transition);
}

.event-calendar__arrow { fill: var(--color-ink); }
</style>
