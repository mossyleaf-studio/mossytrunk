<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { VisuallyHidden } from 'reka-ui';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import EmptyState from '../ui/EmptyState.vue';
import ReleaseTimeline from './ReleaseTimeline.vue';
import RestockRow from './RestockRow.vue';
import Notice from '../ui/Notice.vue';
import { formatDate, formatNearDay } from '../../../i18n/useDate.ts';
import { localDay } from '../../../domain/days.ts';
import { ownerUrl } from '../../composables/planningLinks.ts';
import type { EventPreparation, Release, Restock } from '../../../domain/planning.ts';

const props = withDefaults(defineProps<{
    preparation: EventPreparation;
    canPrepare?: boolean | undefined;
    canEdit?: boolean | undefined;
    estimatedStart?: string | null | undefined;
    calledOff?: 'refused' | 'dropped' | null | undefined;
    editableReleases?: boolean | undefined;
}>(), { canPrepare: false, canEdit: false, estimatedStart: null, calledOff: null, editableReleases: false });
const emit = defineEmits<{ prepare: []; 'edit-release': [release: Release]; 'tick-step': [release: Release, step: string, done: boolean]; 'tick-restock': [item: Restock, done: boolean]; 'edit-restock': [restock: Restock]; 'cancel-restock': [restock: Restock] }>();
const { t } = useI18n();

const margin = computed(() => (props.preparation.readyDaysBefore === 0 ? t('planning.preparation.sameDay') : t('planning.preparation.margin', props.preparation.readyDaysBefore)));
const today = localDay();
const empty = computed(() => props.preparation.releases.length === 0 && props.preparation.restocks.length === 0);
</script>

<template>
    <BaseCard :title="t('planning.preparation.title')">
        <template v-if="canPrepare && !empty" #actions>
            <BaseButton variant="secondary" @click="emit('prepare')">{{ t('planning.restock.prepare') }}</BaseButton>
        </template>
        <div class="event-preparation">
            <p class="event-preparation__ready">
                <template v-if="estimatedStart">{{ t('planning.preparation.readyEstimate', { day: formatNearDay(preparation.readyBy, today, 'long'), margin, start: formatNearDay(estimatedStart, today, 'long') }) }}</template>
                <template v-else><strong>{{ t('planning.preparation.readyBy', { day: formatDate(preparation.readyBy) }) }}</strong> · {{ margin }}</template>
            </p>
            <EmptyState v-if="empty" :action="canPrepare ? t('planning.restock.prepare') : null" @action="emit('prepare')">{{ t('planning.preparation.empty') }}</EmptyState>
            <section v-if="preparation.releases.length" class="event-preparation__group">
                <VisuallyHidden as="h3">{{ t('planning.preparation.releases') }}</VisuallyHidden>
                <div v-for="release in preparation.releases" :key="release.id" class="event-preparation__release">
                    <Notice v-if="calledOff" tone="danger" as="div" :icon="false" class="event-preparation__linked">
                        {{ t(`planning.preparation.${calledOff}`) }}
                        <template #action><BaseButton variant="link" @click="emit('edit-release', release)">{{ t('planning.preparation.otherDate') }}</BaseButton></template>
                    </Notice>
                    <div class="event-preparation__heading">
                        <a :href="ownerUrl(release.owner)" class="event-preparation__owner">{{ release.owner.name }}</a>
                        <BaseButton v-if="editableReleases" variant="link" @click="emit('edit-release', release)">{{ t('planning.preparation.editRelease') }}</BaseButton>
                    </div>
                    <ReleaseTimeline :release="release" @tick="(step, done) => emit('tick-step', release, step, done)" />
                </div>
            </section>
            <section v-if="preparation.restocks.length" class="event-preparation__group">
                <VisuallyHidden as="h3">{{ t('planning.preparation.restocks') }}</VisuallyHidden>
                <ul class="event-preparation__restocks">
                    <RestockRow
                        v-for="restock in preparation.restocks"
                        :key="restock.id"
                        :restock="restock"
                        :editable="canEdit"
                        @tick="(item, done) => emit('tick-restock', item, done)"
                        @edit="emit('edit-restock', $event)"
                        @cancel="emit('cancel-restock', $event)"
                    />
                </ul>
            </section>
        </div>
    </BaseCard>
</template>

<style scoped>
.event-preparation { display: flex; flex-direction: column; gap: var(--space-4); }
.event-preparation__ready { margin: 0; color: var(--color-muted); }
.event-preparation__ready strong { color: var(--color-ink); }
.event-preparation__group { display: flex; flex-direction: column; gap: var(--space-3); }
.event-preparation__release { display: flex; flex-direction: column; gap: var(--space-2); }
.event-preparation__heading { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); }
.event-preparation__owner { min-width: 0; max-width: 100%; color: var(--color-ink); font-weight: 700; text-decoration: none; overflow-wrap: anywhere; }
.event-preparation__owner:is(:hover, :focus-visible) { text-decoration: underline; text-underline-offset: 0.1875rem; }
.event-preparation__linked { flex-wrap: wrap; }
.event-preparation__linked :deep(.notice__text) { flex-basis: 14rem; }
.event-preparation__linked :deep(.button.button--link),
.event-preparation__linked :deep(.button.button--link:hover:not(:disabled)) { color: inherit; font-weight: 700; }
.event-preparation__restocks { container-type: inline-size; margin: 0; padding: 0; list-style: none; }
</style>
