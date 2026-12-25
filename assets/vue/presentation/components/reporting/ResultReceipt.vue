<script setup lang="ts">
import { computed, useSlots } from 'vue';
import { useI18n } from 'vue-i18n';
import { ChevronRight } from '@lucide/vue';
import { CollapsibleContent, CollapsibleRoot, CollapsibleTrigger } from 'reka-ui';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatRatio } from '../../../i18n/useMoney.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { ResultGroup } from '../../composables/useResultLines.ts';

const props = withDefaults(defineProps<{
    title: string;
    turnover: Cents;
    groups: ResultGroup[];
    result: Cents;
    resultTest?: string | null | undefined;
}>(), { resultTest: null });

const { t } = useI18n();
const slots = useSlots();
const hasDetail = (key: string) => Boolean(slots[`detail-${key}`]);
const expandable = computed(() => props.groups.some((group) => group.lines.some((line) => hasDetail(line.key))));
</script>

<template>
    <section :class="['receipt', { 'receipt--expandable': expandable }]" :aria-label="title">
        <div class="receipt__summary">
            <h2 class="receipt__title">{{ title }}</h2>
            <p class="receipt__result" :data-test="resultTest"><MoneyAmount :cents="result" signed /></p>
            <p v-if="turnover > 0" class="receipt__ratio">{{ t('reporting.receipt.ratio', { ratio: formatRatio(result, turnover) }) }}</p>
            <slot name="summary" />
        </div>

        <div class="receipt__ledger">
            <component :is="group.title ? 'section' : 'div'" v-for="group in groups" :key="group.key" class="receipt__group" :aria-label="group.title">
                <h3 v-if="group.title" class="receipt__group-title">{{ group.title }}</h3>
                <template v-for="line in group.lines" :key="line.key">
                    <component :is="hasDetail(line.key) ? CollapsibleRoot : 'div'" class="receipt__entry" v-bind="hasDetail(line.key) ? { defaultOpen: line.open ?? false } : {}">
                        <component :is="hasDetail(line.key) ? CollapsibleTrigger : 'div'" :class="['receipt__line', { 'receipt__line--toggle': hasDetail(line.key) }]">
                            <ChevronRight v-if="hasDetail(line.key)" class="receipt__chevron" size="1rem" aria-hidden="true" />
                            <span v-else class="receipt__chevron" aria-hidden="true" />
                            <span class="receipt__label">{{ line.label }}<span v-if="line.hint" class="receipt__hint">{{ line.hint }}</span></span>
                            <span class="receipt__sign">{{ line.sign ?? '' }}</span>
                            <MoneyAmount :cents="line.amount" class="receipt__amount" />
                        </component>
                        <CollapsibleContent v-if="hasDetail(line.key)" class="receipt__detail"><slot :name="`detail-${line.key}`" /></CollapsibleContent>
                    </component>
                </template>
                <div v-if="group.title" class="receipt__line receipt__line--subtotal">
                    <span class="receipt__chevron" aria-hidden="true" />
                    <span class="receipt__label">{{ t('reporting.receipt.subtotal') }}</span>
                    <span class="receipt__sign">=</span>
                    <MoneyAmount v-if="group.result !== undefined" :cents="group.result" signed class="receipt__amount" />
                </div>
            </component>
            <div class="receipt__line receipt__line--result">
                <span class="receipt__chevron" aria-hidden="true" />
                <span class="receipt__label">{{ t('reporting.receipt.result') }}</span>
                <span class="receipt__sign">=</span>
                <MoneyAmount :cents="result" signed class="receipt__amount" />
            </div>
        </div>
    </section>
</template>

<style scoped>
.receipt {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-6);
    padding: var(--space-6);
    background: var(--color-surface);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
}

.receipt__summary { display: flex; flex: 2 1 0; flex-direction: column; gap: var(--space-1); min-width: min(100%, 18rem); container-type: inline-size; }
.receipt__title { margin: 0; font-size: var(--font-size-xl); color: var(--color-muted); }

.receipt__result {
    margin: 0;
    font-family: var(--font-display);
    font-size: min(3.25rem, 15.6cqi);
    line-height: 1.05;
    color: var(--color-ink);
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.receipt__ratio { margin: 0 0 var(--space-2); color: var(--color-muted); }
.receipt__summary :deep(p) { margin: 0; }

.receipt__ledger { display: flex; flex: 3 1 0; flex-direction: column; align-self: center; min-width: min(100%, 27rem); }

.receipt__line {
    display: grid;
    grid-template-columns: 0 minmax(0, 1fr) 1.25rem 7.5rem;
    align-items: baseline;
    column-gap: var(--space-2);
    width: 100%;
    padding: var(--space-2) 0;
    border: none;
    border-bottom: 0.0625rem dashed var(--color-border-strong);
    background: none;
    color: inherit;
    font: inherit;
    text-align: left;
}

.receipt--expandable .receipt__line { grid-template-columns: 1rem minmax(0, 1fr) 1.25rem 7.5rem; }

.receipt__line--toggle { cursor: pointer; }
.receipt__line--toggle:hover .receipt__label { text-decoration: underline; text-decoration-color: var(--color-border-strong); text-underline-offset: 0.1875rem; }

.receipt__chevron { align-self: center; color: var(--color-muted); transition: transform var(--transition); }
.receipt__line--toggle[data-state="open"] .receipt__chevron { transform: rotate(90deg); }

.receipt__hint { margin-left: var(--space-2); color: var(--color-muted); font-size: var(--font-size-md); }
.receipt__sign { color: var(--color-muted); text-align: center; }
.receipt__amount { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }

.receipt__detail { padding: var(--space-2) 0 var(--space-4) var(--space-5); border-bottom: 0.0625rem dashed var(--color-border-strong); }

.receipt__group + .receipt__group { margin-top: var(--space-5); }
.receipt__group-title { margin: 0; font-size: var(--font-size-lg); }
.receipt__line--subtotal { border-bottom: none; font-weight: 600; }

.receipt__line--result {
    margin-top: 0.1875rem;
    padding-top: var(--space-3);
    border-top: 0.1875rem double var(--color-ink);
    border-bottom: none;
    font-size: var(--font-size-lg);
    font-weight: 700;
}

@media (max-width: 56rem) {
    .receipt { gap: var(--space-4); padding: var(--space-5); }
    .receipt__result { font-size: min(var(--font-size-4xl), 15.6cqi); }
}

@media (max-width: 30rem) {
    .receipt__line,
    .receipt--expandable .receipt__line { grid-template-columns: 1rem minmax(0, 1fr) 1rem 6.5rem; column-gap: var(--space-1); }

    .receipt .receipt__line--subtotal,
    .receipt .receipt__line--result { grid-template-columns: 1rem minmax(0, 1fr) 1rem 8.75rem; }

    .receipt__detail { padding-left: 0; }
}
</style>
