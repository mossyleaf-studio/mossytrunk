<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatCents, formatWholeCents } from '../../../i18n/useMoney.ts';
import { monthName } from '../../composables/dashboardWording.ts';
import type { Dashboard } from '../../../domain/dashboard.ts';

const props = defineProps<{
    months: Dashboard['months'];
}>();

const { t } = useI18n();

const hovered = ref<number | null>(null);

const scale = computed(() => {
    const values = props.months.map((m) => m.result);
    const max = Math.max(0, ...values);
    const min = Math.min(0, ...values);
    const span = max - min || 1;
    return { span, zero: max / span, gains: max > 0, losses: min < 0 };
});

const position = (index: number) => index / (props.months.length - 1);

const reach = (result: number) => {
    if (result === 0) return '0rem';
    const size = `round(max(var(--bar-min), var(--track-height) * ${Math.abs(result) / scale.value.span}), 0.0625rem)`;
    return result > 0 ? size : `calc(-1 * ${size})`;
};
</script>

<template>
    <figure :class="['monthly-chart', { 'monthly-chart--gains': scale.gains, 'monthly-chart--losses': scale.losses }]" :aria-label="t('dashboard.chart.label')">
        <div class="monthly-chart__plot" role="list" :style="{ '--zero': scale.zero }">
            <div
                v-for="(month, index) in months"
                :key="month.month"
                class="monthly-chart__slot"
                role="listitem"
                tabindex="0"
                :style="{ '--at': position(index), '--reach': reach(month.result) }"
                :aria-label="t('dashboard.chart.slot', { month: monthName(month.month), result: formatCents(month.result) })"
                @mouseenter="hovered = month.month"
                @mouseleave="hovered = null"
                @focus="hovered = month.month"
                @blur="hovered = null"
            >
                <div class="monthly-chart__track">
                    <div class="monthly-chart__zero">
                        <div class="monthly-chart__window monthly-chart__window--above">
                            <div class="monthly-chart__bar monthly-chart__bar--gain" />
                        </div>
                        <div class="monthly-chart__window monthly-chart__window--below">
                            <div class="monthly-chart__bar monthly-chart__bar--loss" />
                        </div>
                        <div class="monthly-chart__tip">
                            <span
                                v-if="month.result !== 0"
                                :class="['monthly-chart__value', month.result > 0 ? 'monthly-chart__value--gain' : 'monthly-chart__value--loss']"
                                aria-hidden="true"
                            >{{ formatWholeCents(month.result) }}</span>
                        </div>
                    </div>
                </div>
                <div v-if="hovered === month.month" class="monthly-chart__tooltip" role="tooltip">
                    <strong>{{ monthName(month.month) }}</strong>
                    <span>{{ t('dashboard.chart.turnover', { amount: formatCents(month.turnover + month.commissions) }) }}</span>
                    <span>{{ t('dashboard.chart.result', { amount: formatCents(month.result) }) }}</span>
                </div>
            </div>
        </div>
        <div class="monthly-chart__axis" aria-hidden="true">
            <span v-for="month in months" :key="month.month" class="monthly-chart__column">
                <span class="monthly-chart__month">{{ monthName(month.month) }}</span>
            </span>
        </div>
    </figure>
</template>

<style scoped>
.monthly-chart { --track-height: 10rem; --bar-min: 0.1875rem; margin: 0; }

.monthly-chart__plot {
    position: relative;
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: var(--space-2);
}

.monthly-chart__slot { position: relative; container-type: inline-size; border-radius: var(--radius); }
.monthly-chart__slot:hover,
.monthly-chart__slot:focus-visible { background: var(--color-bg); }
.monthly-chart__slot:hover,
.monthly-chart__slot:focus { z-index: 2; }

.monthly-chart__track { position: relative; height: var(--track-height); margin-block: var(--space-5); }
.monthly-chart__track::before { content: ''; position: absolute; inset: 0 calc(-1 * var(--space-1)); border-top: 0.0625rem solid var(--color-border-strong); translate: 0 round(var(--track-height) * var(--zero), 0.0625rem); pointer-events: none; }

.monthly-chart__zero { position: absolute; inset: 0; translate: 0 round(var(--track-height) * var(--zero), 0.0625rem); pointer-events: none; }
.monthly-chart__window { position: absolute; right: 0; left: 0; height: 100%; overflow: clip; }
.monthly-chart__window--above { bottom: 100%; }
.monthly-chart__window--below { top: 0; }

.monthly-chart__bar { position: absolute; left: 50%; width: min(56%, 3.5rem); height: 100%; translate: -50% calc(-1 * var(--reach)); }
.monthly-chart__bar--gain { top: 100%; background: var(--color-accent); border-radius: var(--radius-sm) var(--radius-sm) 0 0; }
.monthly-chart__bar--loss { bottom: 100%; background: var(--color-danger); border-radius: 0 0 var(--radius-sm) var(--radius-sm); }

.monthly-chart__tip { position: absolute; top: 0; left: 50%; translate: 0 calc(-1 * var(--reach)); }

.monthly-chart__value {
    position: absolute;
    top: 0;
    left: 0;
    font-size: var(--font-size-xs);
    font-weight: 600;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
    translate: -50% calc(var(--side) * (100% + var(--space-2)) - 100% - var(--space-1));
}

.monthly-chart__value--gain { --side: 0; color: var(--color-ink); }
.monthly-chart__value--loss { --side: 1; color: var(--color-danger); }

.monthly-chart__tooltip {
    position: absolute;
    bottom: calc(100% + var(--space-1));
    left: calc(var(--at) * 100%);
    z-index: 2;
    display: flex;
    flex-direction: column;
    padding: var(--space-2) var(--space-3);
    transform: translateX(calc(var(--at) * -100%));
    white-space: nowrap;
    background: var(--color-ink);
    color: var(--color-surface);
    font-size: var(--font-size-sm);
    border-radius: var(--radius);
    pointer-events: none;
}

.monthly-chart__axis {
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: var(--space-2);
    text-align: center;
    font-size: var(--font-size-xs);
    color: var(--color-muted);
}

.monthly-chart__column { container-type: inline-size; }

@media (prefers-reduced-motion: no-preference) {
    .monthly-chart__track::before,
    .monthly-chart__zero,
    .monthly-chart__bar,
    .monthly-chart__tip,
    .monthly-chart__value { transition: translate var(--duration-280) var(--ease-in-out); }
}

@container (width < 4rem) {
    .monthly-chart--gains .monthly-chart__track { margin-top: calc(var(--space-7) + var(--space-5)); }
    .monthly-chart--losses .monthly-chart__track { margin-bottom: calc(var(--space-7) + var(--space-5)); }
    .monthly-chart__value { writing-mode: vertical-rl; transform: rotate(180deg); }
    .monthly-chart__month { display: inline-block; writing-mode: vertical-rl; transform: rotate(180deg); }
}
</style>
