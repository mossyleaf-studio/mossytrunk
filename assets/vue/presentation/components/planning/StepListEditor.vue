<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { nextTick } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import EmptyState from '../ui/EmptyState.vue';
import IconButton from '../ui/IconButton.vue';
import { holdActive } from '../../composables/holdFocus.ts';
import { rowKey } from '../../composables/useRowKey.ts';
import type { PlanningStepSetting } from '../../../domain/planning.ts';
import { present } from '../../../domain/present.ts';

const steps = defineModel<(PlanningStepSetting & { done?: boolean })[]>({ required: true });
const { t } = useI18n();

async function move(index: number, offset: number) {
    const giveBack = holdActive();
    const next = [...steps.value];
    [next[index], next[index + offset]] = [present(next[index + offset]), present(next[index])];
    steps.value = next;
    await nextTick();
    giveBack?.();
}

const remove = (index: number) => { steps.value = steps.value.filter((_, position) => position !== index); };
const add = () => { steps.value = [...steps.value, { label: '', days: 1, perDesign: false, waiting: false }]; };
</script>

<template>
    <div class="step-list-editor">
        <ol v-if="steps.length" class="step-list-editor__steps">
            <li v-for="(step, index) in steps" :key="rowKey(step)" class="step-list-editor__step">
                <span class="step-list-editor__line">
                <input v-model="step.label" type="text" maxlength="255" class="control step-list-editor__label" :aria-label="t('planning.steps.label', { n: index + 1 })">
                <BaseNumberField v-model="step.days" :min="0.5" :step="0.5" :label="t('planning.steps.days', { n: index + 1 })" class="step-list-editor__days" />
                <span class="step-list-editor__unit">{{ t(step.perDesign ? 'planning.steps.unitPerDesign' : 'planning.steps.unit', step.days ?? 0) }}{{ step.waiting ? `, ${t('planning.steps.waitingUnit')}` : '' }}</span>
                </span>
                <label class="step-list-editor__per-design">
                    <BaseCheckbox v-model="step.perDesign" :aria-label="t('planning.steps.perDesignOf', { n: index + 1 })" />
                    {{ t('planning.steps.perDesign') }}
                </label>
                <label class="step-list-editor__per-design">
                    <BaseCheckbox v-model="step.waiting" :aria-label="t('planning.steps.waitingOf', { n: index + 1 })" />
                    {{ t('planning.steps.waiting') }}
                </label>
                <span class="step-list-editor__actions">
                    <IconButton :icon="ArrowUp" :label="t('planning.steps.moveUp', { n: index + 1 })" :disabled="index === 0" @click="move(index, -1)" />
                    <IconButton :icon="ArrowDown" :label="t('planning.steps.moveDown', { n: index + 1 })" :disabled="index === steps.length - 1" @click="move(index, 1)" />
                    <IconButton :icon="Trash2" variant="danger" :label="t('planning.steps.remove', { n: index + 1 })" @click="remove(index)" />
                </span>
            </li>
        </ol>
        <EmptyState v-else>{{ t('planning.steps.empty') }}</EmptyState>
        <BaseButton variant="secondary" class="step-list-editor__add" @click="add"><Plus size="1rem" aria-hidden="true" /> {{ t('planning.steps.add') }}</BaseButton>
    </div>
</template>

<style scoped>
.step-list-editor { display: flex; flex-direction: column; gap: var(--space-3); }
.step-list-editor__steps { display: flex; flex-direction: column; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.step-list-editor__step { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.step-list-editor__line { display: flex; flex: 1 1 100%; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.step-list-editor__label { flex: 1 1 8rem; width: auto; }
.step-list-editor__days { flex: none; width: 7rem; }
.step-list-editor__unit { min-width: 6.5rem; color: var(--color-muted); font-size: var(--font-size-sm); }
.step-list-editor__per-design { display: inline-flex; align-items: center; gap: var(--space-2); color: var(--color-muted); font-size: var(--font-size-sm); }
.step-list-editor__actions { display: inline-flex; gap: var(--space-1); }
.step-list-editor__add { align-self: flex-start; }
</style>
