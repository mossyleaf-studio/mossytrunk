<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Check, ExternalLink, Send } from '@lucide/vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import ExactDaysForm from './ExactDaysForm.vue';
import { inDaysText, shortReading } from './eventTexts.ts';
import { formatDate } from '../../../i18n/useDate.ts';
import { readingOf } from '../../../domain/eventCalendar.ts';
import { toneOf } from '../../../domain/calendarMarks.ts';
import { daysBetween, localDay } from '../../../domain/days.ts';
import { nextStatuses, type EventStatus } from '../../../domain/eventApplication.ts';
import type { EventDays, EventDetail } from '../../../domain/event.ts';

const props = defineProps<{ event: EventDetail; busy: boolean; askingDays: boolean; submitDays: (days: EventDays) => Promise<unknown> }>();
const emit = defineEmits<{ answer: [to: EventStatus]; 'cancel-days': [] }>();
const { t } = useI18n();
const today = localDay();
const actions = ref<HTMLElement | null>(null);

const BUTTONS = {
    to_apply: { variant: 'ghost', icon: null },
    applied: { variant: 'primary', icon: Send },
    confirmed: { variant: 'primary', icon: Check },
    refused: { variant: 'secondary', icon: null },
    dropped: { variant: 'ghost', icon: null },
} as const;

const unknown = () => t('events.application.unknownDay');
const closing = computed(() => {
    if (props.event.closing === 'until_event') return t('events.application.untilTheEvent');

    return props.event.closesOn ? formatDate(props.event.closesOn) : unknown();
});
const closingNote = computed(() => {
    if (props.event.status !== 'to_apply') return null;
    const reading = readingOf(props.event, today);
    if (reading.kind === 'closed') return { text: shortReading(reading, today), tone: 'muted' };
    const { closesOn } = props.event;
    if (closesOn === null || closesOn < today) return null;
    const days = daysBetween(today, closesOn);

    return { text: inDaysText(days), tone: toneOf({ ...props.event, opensOn: null }, today) === 'danger' ? 'danger' : 'muted' };
});
const sent = computed(() => {
    if (props.event.sentOn) return formatDate(props.event.sentOn);

    return props.event.status === 'to_apply' || props.event.status === 'dropped' ? t('events.application.notYet') : unknown();
});

async function cancelDays() {
    emit('cancel-days');
    await nextTick();
    actions.value?.querySelector<HTMLElement>('button:last-of-type')?.focus({ preventScroll: true });
}
</script>

<template>
    <BaseCard :title="t('events.application.title')">
        <template #actions>
            <Transition name="status-fade">
                <span :key="event.status" ref="actions" class="application-card__answers">
                    <BaseButton v-for="to in nextStatuses(event.status)" :key="to" :variant="BUTTONS[to].variant" :disabled="busy" :keep-focus="false" @click="$event.detail > 1 || emit('answer', to)">
                        <component :is="BUTTONS[to].icon" v-if="BUTTONS[to].icon" size="1rem" aria-hidden="true" />
                        {{ t(`events.detail.answer.${to}`) }}
                    </BaseButton>
                </span>
            </Transition>
        </template>
        <Transition name="reveal">
            <div v-if="askingDays && event.status === 'applied'" class="reveal">
                <div>
                    <div class="application-card__days">
                        <p class="application-card__question">{{ t('events.application.askDays', { name: event.name }) }}</p>
                        <ExactDaysForm :submit="submitDays" @cancel="cancelDays" />
                    </div>
                </div>
            </div>
        </Transition>
        <dl class="application-card__facts">
            <div>
                <dt>{{ t('events.application.opening') }}</dt>
                <dd>{{ event.opensOn ? formatDate(event.opensOn) : unknown() }}</dd>
            </div>
            <div>
                <dt>{{ t('events.application.closing') }}</dt>
                <dd>{{ closing }}</dd>
                <dd v-if="closingNote" :class="`application-card__note application-card__note--${closingNote.tone}`">{{ closingNote.text }}</dd>
            </div>
            <div>
                <dt>{{ t('events.application.sent') }}</dt>
                <dd>{{ sent }}</dd>
            </div>
            <div>
                <dt>{{ t('events.application.form') }}</dt>
                <dd v-if="event.applicationLink">
                    <a class="application-card__link" :href="event.applicationLink" target="_blank" rel="noopener noreferrer"><ExternalLink size="1rem" aria-hidden="true" /> {{ t('events.application.openForm') }}</a>
                </dd>
                <dd v-else>{{ t('events.application.unknownForm') }}</dd>
            </div>
        </dl>
    </BaseCard>
</template>

<style scoped>
.application-card__answers { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); }
.application-card__days { margin-bottom: var(--space-4); padding-bottom: var(--space-4); border-bottom: 0.0625rem solid var(--color-border); }
.application-card__question { margin: 0 0 var(--space-3); overflow-wrap: anywhere; }
.application-card__facts { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin: 0; overflow-wrap: anywhere; }
.application-card__facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.application-card__facts dd { margin: 0; color: var(--color-ink); font-weight: 600; }
.application-card__facts dd.application-card__note { font-size: var(--font-size-sm); font-weight: 500; }
.application-card__facts dd.application-card__note--muted { color: var(--color-muted); }
.application-card__facts dd.application-card__note--danger { color: var(--color-danger); }
.application-card__link svg { vertical-align: text-bottom; }

@media (max-width: 40rem) {
    .application-card__facts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
