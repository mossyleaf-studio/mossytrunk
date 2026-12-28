<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import EventMarks from './EventMarks.vue';
import { ownerUrl } from '../../composables/planningLinks.ts';
import type { OverdueItem, OverdueKind } from '../../../domain/lateWork.ts';

const props = defineProps<{ items: OverdueItem[]; busy: boolean }>();
const emit = defineEmits<{
    tickSteps: [item: OverdueItem, labels: string[]];
    tickCommission: [item: OverdueItem];
    addDays: [item: OverdueItem];
    ordered: [item: OverdueItem];
    editRestock: [item: OverdueItem];
    replan: [ids: string[]];
}>();
const { t } = useI18n();

const KINDS: OverdueKind[] = ['design', 'collection', 'commission', 'restock'];

const groups = computed(() => KINDS.map((kind) => ({ kind, items: props.items.filter((item) => item.kind === kind) })).filter((group) => group.items.length));
const releases = computed(() => props.items.filter((item) => item.kind === 'design' || item.kind === 'collection'));
const isRelease = (item: OverdueItem) => item.kind === 'design' || item.kind === 'collection';
const urlOf = (item: OverdueItem) => {
    if (item.kind === 'commission') return `/commissions/${item.id}`;
    return item.kind === 'restock' ? null : ownerUrl({ kind: item.kind, id: item.ownerId ?? '' });
};
const nameOf = (item: OverdueItem) => (item.kind === 'restock' ? t('planning.restock.item.title', { supplier: item.name }) : item.name);
const labelsOf = (item: OverdueItem) => item.steps.map((step) => step.label);
const forEvent = (item: OverdueItem) => (item.event ? t('planning.agenda.for', { name: item.event }) : null);
const restockName = (item: OverdueItem) => [item.name, forEvent(item), item.detail].filter(Boolean).join(', ');
const lateBy = (days: number) => t('planning.overdue.daysLate', { n: days }, days);
</script>

<template>
    <BaseCard class="overdue" :title="t('planning.overdue.title')">
        <template v-if="releases.length > 1" #actions>
            <BaseButton :disabled="busy" @click="emit('replan', releases.map((item) => item.id))">{{ t('planning.overdue.replanAll') }}</BaseButton>
        </template>
        <p class="overdue__intro">{{ t('planning.overdue.intro') }}</p>
        <section v-for="group in groups" :key="group.kind" class="overdue__group">
            <h3 class="subheading">{{ t(`planning.overdue.groups.${group.kind}`) }}</h3>
            <ul class="overdue__items">
                <li v-for="item in group.items" :key="item.id" class="overdue__item">
                    <div class="overdue__head">
                        <span class="overdue__what">
                            <a v-if="urlOf(item)" class="overdue__name" :href="urlOf(item) ?? undefined">{{ nameOf(item) }}</a>
                            <span v-else class="overdue__name">{{ nameOf(item) }}</span>
                            <span v-if="item.event" class="overdue__detail">{{ forEvent(item) }}</span>
                            <EventMarks :status="item.eventStatus" />
                            <span v-if="item.detail" class="overdue__detail">{{ item.detail }}</span>
                            <span class="overdue__late">{{ lateBy(item.daysLate) }}</span>
                        </span>
                        <span class="overdue__actions">
                            <template v-if="isRelease(item)">
                                <BaseButton v-if="item.steps.length > 1" variant="secondary" :disabled="busy" :aria-label="t('planning.overdue.allDoneOf', { name: item.name })" @click="emit('tickSteps', item, labelsOf(item))">{{ t('planning.overdue.allDone') }}</BaseButton>
                                <BaseButton variant="secondary" :disabled="busy" :aria-label="t('planning.overdue.replanOf', { name: item.name })" @click="emit('replan', [item.id])">{{ t('planning.overdue.replan') }}</BaseButton>
                            </template>
                            <template v-else-if="item.kind === 'commission'">
                                <BaseButton variant="secondary" :disabled="busy" :aria-label="t('planning.overdue.doneOf', { name: item.name })" @click="emit('tickCommission', item)">{{ t('planning.overdue.done') }}</BaseButton>
                                <BaseButton variant="secondary" :disabled="busy" :aria-label="t('planning.overdue.addDaysOf', { name: item.name })" @click="emit('addDays', item)">{{ t('planning.overdue.addDays') }}</BaseButton>
                            </template>
                            <template v-else>
                                <BaseButton variant="secondary" :disabled="busy" :aria-label="t('planning.overdue.orderedOf', { name: restockName(item) })" @click="emit('ordered', item)">{{ t('planning.restock.item.ordered') }}</BaseButton>
                                <BaseButton variant="secondary" :disabled="busy" :aria-label="t('planning.restock.item.edit', { supplier: restockName(item) })" @click="emit('editRestock', item)">{{ t('planning.overdue.edit') }}</BaseButton>
                            </template>
                        </span>
                    </div>
                    <ul v-if="item.steps.length" class="overdue__steps">
                        <li v-for="step in item.steps" :key="step.label" class="overdue__step">
                            <span class="overdue__label">{{ step.label }}</span>
                            <span class="overdue__detail">{{ lateBy(step.daysLate) }}</span>
                            <BaseButton variant="link" :disabled="busy" :aria-label="t('planning.overdue.doneOf', { name: `${step.label}, ${item.name}` })" @click="emit('tickSteps', item, [step.label])">{{ t('planning.overdue.done') }}</BaseButton>
                        </li>
                    </ul>
                </li>
            </ul>
        </section>
    </BaseCard>
</template>

<style scoped>
.overdue { border-color: var(--color-danger); }
.overdue__intro { margin: 0 0 var(--space-4); color: var(--color-muted); }
.overdue__group + .overdue__group { margin-top: var(--space-4); }
.overdue__items, .overdue__steps { margin: 0; padding: 0; list-style: none; }
.overdue__item { padding: var(--space-2) 0; border-top: 0.0625rem solid var(--color-border); }
.overdue__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.overdue__what { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-width: 0; }
.overdue__name { color: var(--color-ink); font-weight: 600; overflow-wrap: anywhere; }
.overdue__detail { color: var(--color-muted); font-size: var(--font-size-sm); overflow-wrap: anywhere; }
.overdue__late { color: var(--color-danger); font-weight: 600; font-variant-numeric: tabular-nums; }
.overdue__actions { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.overdue__step { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); padding: var(--space-1) 0 0 var(--space-4); }
.overdue__label { min-width: 0; overflow-wrap: anywhere; }
</style>
