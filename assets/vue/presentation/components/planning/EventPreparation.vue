<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import EmptyState from '../ui/EmptyState.vue';
import ReleaseTimeline from './ReleaseTimeline.vue';
import RestockRow from './RestockRow.vue';
import EventMarks from './EventMarks.vue';
import { formatDate } from '../../../i18n/useDate.ts';
import { ownerUrl } from '../../composables/planningLinks.ts';
import type { EventPreparation, Release, Restock } from '../../../domain/planning.ts';

const props = withDefaults(defineProps<{
    preparation: EventPreparation;
    canPrepare?: boolean | undefined;
    canEdit?: boolean | undefined;
    approximate?: boolean | undefined;
}>(), { canPrepare: false, canEdit: false, approximate: false });
const emit = defineEmits<{ prepare: []; 'tick-step': [release: Release, step: string, done: boolean]; 'tick-restock': [item: Restock, done: boolean]; 'edit-restock': [restock: Restock]; 'cancel-restock': [restock: Restock] }>();
const { t } = useI18n();

const empty = computed(() => props.preparation.releases.length === 0 && props.preparation.restocks.length === 0);
</script>

<template>
    <BaseCard :title="t('planning.preparation.title')">
        <template v-if="canPrepare && !empty" #actions>
            <BaseButton variant="secondary" @click="emit('prepare')">{{ t('planning.restock.prepare') }}</BaseButton>
        </template>
        <div class="event-preparation">
            <p class="event-preparation__ready">
                <strong>{{ t('planning.preparation.readyBy', { day: formatDate(preparation.readyBy) }) }}</strong>
                · {{ preparation.readyDaysBefore === 0 ? t('planning.preparation.sameDay') : t('planning.preparation.margin', preparation.readyDaysBefore) }}
                <EventMarks :approximate="approximate" />
            </p>
            <EmptyState v-if="empty" :action="canPrepare ? t('planning.restock.prepare') : null" @action="emit('prepare')">{{ t('planning.preparation.empty') }}</EmptyState>
            <section v-if="preparation.releases.length" class="event-preparation__group">
                <h3 class="subheading">{{ t('planning.preparation.releases') }}</h3>
                <div v-for="release in preparation.releases" :key="release.id" class="event-preparation__release">
                    <a :href="ownerUrl(release.owner)" class="event-preparation__owner">{{ release.owner.name }}</a>
                    <ReleaseTimeline :release="release" @tick="(step, done) => emit('tick-step', release, step, done)" />
                </div>
            </section>
            <section v-if="preparation.restocks.length" class="event-preparation__group">
                <h3 class="subheading">{{ t('planning.preparation.restocks') }}</h3>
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
.event-preparation__owner { align-self: flex-start; max-width: 100%; color: var(--color-ink); font-weight: 600; overflow-wrap: anywhere; }
.event-preparation__restocks { container-type: inline-size; margin: 0; padding: 0; list-style: none; }
</style>
