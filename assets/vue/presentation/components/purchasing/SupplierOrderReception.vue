<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, useTemplateRef } from 'vue';
import { Check } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import type { ReceivedLinePayload, SupplierOrder, SupplierOrderLine } from '../../../domain/supplierOrder.ts';
import ReceptionLine from './ReceptionLine.vue';
import ReceptionReview from './ReceptionReview.vue';
import { inEuros, prorate } from '../../../domain/cents.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';

const { t } = useI18n();

const props = defineProps<{
    order: SupplierOrder;
    submit: (lines: ReceivedLinePayload[]) => Promise<unknown>;
}>();
const emit = defineEmits<{ received: []; cancel: [] }>();

const counts = reactive<Record<string, number | null>>(Object.fromEntries(props.order.lines.map((line) => [line.id, null])));
const step = ref(0);
const direction = ref<'forward' | 'back' | null>(null);
const stage = useTemplateRef<HTMLElement>('stage');
const { saving, errors, run } = useFormSubmit();

const lines = computed(() => props.order.lines);
const review = computed(() => lines.value.map((line, index) => ({ line, count: counts[line.id], gap: delta(line) ?? undefined, unitCost: realUnitCost(line), error: errors.value[`lines[${index}].received`] })));
const reviewing = computed(() => step.value === lines.value.length);
const counted = (line: SupplierOrderLine) => counts[line.id] !== null && counts[line.id] !== undefined;
const allCounted = computed(() => lines.value.every(counted));
const delta = (line: SupplierOrderLine) => {
    const count = counts[line.id];
    return count === null || count === undefined ? null : count - line.orderedQuantity;
};
const gap = (line: SupplierOrderLine) => delta(line) ?? 0;
const realUnitCost = (line: SupplierOrderLine) => {
    const count = counts[line.id];
    return count ? inEuros(prorate(line.landedCost, 1, count), props.order.exchangeRate) : null;
};

const panelState = (index: number) => {
    if (index === step.value) return 'reception__panel--current';
    return index < step.value ? 'reception__panel--before' : 'reception__panel--after';
};

async function goTo(index: number, focused?: string) {
    if (index === step.value) return;
    direction.value = index > step.value ? 'forward' : 'back';
    step.value = index;
    if (!focused) return;
    await nextTick();
    const target = reviewing.value ? '.reception-review__title' : focused;
    stage.value?.querySelector<HTMLElement>(`.reception__panel--current ${target}`)?.focus();
}

function next(line: SupplierOrderLine, focused: string) {
    if (counted(line)) void goTo(step.value + 1, focused);
}

function conform(line: SupplierOrderLine) {
    counts[line.id] = line.orderedQuantity;
    next(line, '[data-focus=conform]');
}

function pick(index: number, event: MouseEvent) {
    (event.currentTarget as HTMLElement).focus();
    void goTo(index);
}

const DOUBLE_PRESS_MS = 400;
const DOUBLE_PRESS_PX = 10;
const PRESS_EVENTS = ['pointerdown', 'mousedown', 'click'] as const;
let lastClick: { at: number; x: number; y: number; step: number } | null = null;

function isSecondPress(event: MouseEvent) {
    if (event.detail > 1 && (event.target as Element).closest('.reception [data-focus], .reception__step')) return true;
    return lastClick !== null
        && step.value !== lastClick.step
        && event.timeStamp - lastClick.at < DOUBLE_PRESS_MS
        && Math.hypot(event.clientX - lastClick.x, event.clientY - lastClick.y) < DOUBLE_PRESS_PX;
}

function guardPress(event: MouseEvent) {
    if (!isSecondPress(event)) {
        if (event.type === 'click' && event.detail > 0) lastClick = { at: event.timeStamp, x: event.clientX, y: event.clientY, step: step.value };
    } else if (event.type !== 'mousedown') {
        event.stopPropagation();
    } else if (!(event.target instanceof HTMLInputElement)) {
        event.preventDefault();
    }
}

onMounted(() => PRESS_EVENTS.forEach((type) => window.addEventListener(type, guardPress, true)));
onBeforeUnmount(() => PRESS_EVENTS.forEach((type) => window.removeEventListener(type, guardPress, true)));

function ignoreHeldEnter(event: KeyboardEvent) {
    if (event.repeat) event.preventDefault();
}

async function validate() {
    await run(async () => {
        await props.submit(lines.value.map((line) => ({ lineId: line.id, received: counts[line.id] ?? null })));
        emit('received');
    });
}
</script>

<template>
    <div class="reception">
        <ol class="reception__steps" :aria-label="t('purchasing.reception.steps')">
            <li v-for="(line, index) in lines" :key="line.id">
                <button
                    type="button"
                    :class="['reception__step', { 'reception__step--current': index === step, 'reception__step--done': counted(line) }]"
                    :aria-current="index === step ? 'step' : undefined"
                    @click="pick(index, $event)"
                >
                    <span class="reception__step-mark">
                        <Check v-if="counted(line)" class="reception__tick" size="0.75rem" :stroke-width="3" aria-hidden="true" />
                        <template v-else>{{ index + 1 }}</template>
                    </span>
                    <span class="reception__step-label">{{ line.label }}</span>
                    <span v-if="delta(line)" :class="['reception__step-delta', gap(line) > 0 ? 'reception__step-delta--more' : 'reception__step-delta--less']">
                        {{ gap(line) > 0 ? `+${gap(line)}` : gap(line) }}
                    </span>
                </button>
            </li>
            <li>
                <button
                    type="button"
                    :class="['reception__step', { 'reception__step--current': reviewing }]"
                    :disabled="!allCounted"
                    :aria-current="reviewing ? 'step' : undefined"
                    @click="pick(lines.length, $event)"
                >
                    <span class="reception__step-mark"><Check size="0.75rem" :stroke-width="3" aria-hidden="true" /></span>
                    <span class="reception__step-label">{{ t('purchasing.reception.review') }}</span>
                </button>
            </li>
        </ol>

        <div ref="stage" :class="['reception__stage', direction && `reception__stage--${direction}`]" @keydown.enter="ignoreHeldEnter">
            <ReceptionLine
                v-for="(line, index) in lines"
                :key="line.id"
                :class="['reception__panel', panelState(index)]"
                :inert="index !== step"
                :aria-hidden="index !== step || undefined"
                :line="line"
                :position="index + 1"
                :total="lines.length"
                :currency="order.currency"
                :unit-cost="realUnitCost(line)"
                :model-value="counts[line.id] ?? null"
                @update:model-value="counts[line.id] = $event"
                @conform="conform(line)"
                @enter="next(line, 'input')"
                @next="next(line, '[data-focus=next]')"
                @previous="index === 0 ? emit('cancel') : goTo(index - 1, '[data-focus=previous]')"
            />

            <ReceptionReview
                :class="['reception__panel', panelState(lines.length)]"
                :inert="!reviewing"
                :aria-hidden="!reviewing || undefined"
                :aria-label="t('purchasing.reception.review')"
                :rows="review"
                :errors="errors"
                :saving="saving"
                @previous="goTo(lines.length - 1, '[data-focus=previous]')"
                @validate="validate"
            />
        </div>
    </div>
</template>

<style scoped>
.reception { display: grid; grid-template-columns: minmax(12rem, 16rem) minmax(0, 1fr); gap: var(--space-5); align-items: start; }

.reception__steps { display: flex; flex-direction: column; gap: 0.125rem; margin: 0; padding: 0; list-style: none; }

.reception__step {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    width: 100%;
    padding: var(--space-2);
    border: none;
    border-radius: var(--radius);
    background: none;
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-md);
    text-align: left;
    cursor: pointer;
    transition: background var(--transition), color var(--transition);
}

.reception__step:hover:not(:disabled) { background: var(--color-bg); }
.reception__step:disabled { cursor: default; opacity: 0.5; }
.reception__step:focus-visible { outline-offset: 0.0625rem; }
.reception__step--current { background: var(--color-accent-soft); color: var(--color-ink); font-weight: 600; }
.reception__step--done { color: var(--color-text); }

.reception__step-mark {
    display: inline-flex;
    flex: none;
    align-items: center;
    justify-content: center;
    width: 1.375rem;
    height: 1.375rem;
    border: 0.0625rem solid var(--color-border-strong);
    border-radius: 50%;
    background: var(--color-surface);
    font-size: var(--font-size-2xs);
    font-variant-numeric: tabular-nums;
}

.reception__step--done .reception__step-mark { border-color: var(--color-accent); background: var(--color-accent); color: var(--color-surface); }
.reception__step-label { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.reception__step-delta { font-size: var(--font-size-xs); font-variant-numeric: tabular-nums; }
.reception__step-delta--more { color: var(--color-warning); }
.reception__step-delta--less { color: var(--color-danger); }

.reception__stage { position: relative; min-width: 0; overflow: clip; }
.reception__panel { display: flex; flex-direction: column; gap: var(--space-4); padding: var(--space-5); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
.reception :deep(.reception-line__label),
.reception :deep(.reception-review__title) { margin: calc(-1 * var(--space-3)) 0 0; font-family: var(--font-display); font-size: 1.75rem; font-weight: 400; line-height: 1.2; overflow-wrap: anywhere; }

.reception :deep(.reception-line__figures dd) { margin: 0; font-size: 1.35rem; font-variant-numeric: tabular-nums; }

.reception__panel--before,
.reception__panel--after { display: none; position: absolute; top: 0; right: 0; left: 0; }

@media (prefers-reduced-motion: no-preference) {
    .reception__tick :deep(path) { stroke-dasharray: 23; animation: tick-draw var(--duration-240) var(--ease-out); }

    .reception__stage--forward .reception__panel--current,
    .reception__stage--back .reception__panel--current { transition: transform var(--duration-240) var(--ease-out), opacity var(--duration-240) var(--ease-out); }

    .reception__stage--forward .reception__panel:not(.reception__panel--current),
    .reception__stage--back .reception__panel:not(.reception__panel--current) { opacity: 0; transition: transform var(--duration-100) var(--ease-out), opacity var(--duration-100) var(--ease-out), display var(--duration-100) allow-discrete; }

    .reception__stage--forward .reception__panel--before,
    .reception__stage--back .reception__panel--before { transform: translateX(calc(-1 * var(--space-4))); }

    .reception__stage--forward .reception__panel--after,
    .reception__stage--back .reception__panel--after { transform: translateX(var(--space-4)); }

    @starting-style {
        .reception__stage--forward .reception__panel--current { transform: translateX(var(--space-4)); opacity: 0; }
        .reception__stage--back .reception__panel--current { transform: translateX(calc(-1 * var(--space-4))); opacity: 0; }
    }
}

@media (max-width: 48rem) {
    .reception { grid-template-columns: minmax(0, 1fr); }
}
</style>
