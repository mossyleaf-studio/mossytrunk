<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import LoadFailure from '../ui/LoadFailure.vue';
import { useReadyEvent } from '../../../application/useReadyEvent.ts';
import { daysBetween } from '../../../domain/days.ts';
import { isCalledOff } from '../../../domain/eventApplication.ts';
import { formatLongDay } from '../../../i18n/useDate.ts';

const props = defineProps<{ eventId: string }>();
const { t } = useI18n();
const { event, loadError, load } = useReadyEvent(() => props.eventId);

const texts = computed(() => {
    const found = event.value;
    if (!found) return null;
    const day = formatLongDay(found.readyBy);
    if (found.approximate) return { title: t('planning.readyBy.estimate', { day }), detail: t('planning.readyBy.fromMonth', { day: formatLongDay(found.startDate) }) };
    const margin = daysBetween(found.readyBy, found.startDate);
    const pending = found.status !== 'confirmed' && !isCalledOff(found.status);
    const detail = margin
        ? t(`planning.readyBy.${pending ? 'beforeUnconfirmed' : 'before'}`, { n: margin }, margin)
        : t(`planning.readyBy.${pending ? 'sameDayUnconfirmed' : 'sameDay'}`);

    return { title: t('planning.readyBy.title', { day }), detail };
});
</script>

<template>
    <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
    <div aria-live="polite" aria-atomic="true">
        <Transition name="reveal">
            <div v-if="texts" class="reveal">
                <div>
                    <p class="ready-by-box"><strong>{{ texts.title }}</strong><span class="ready-by-box__detail">{{ texts.detail }}</span></p>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.ready-by-box { display: flex; flex-direction: column; margin: 0; padding: var(--space-3); border-radius: var(--radius); background: var(--color-success-soft); }
.ready-by-box__detail { color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
