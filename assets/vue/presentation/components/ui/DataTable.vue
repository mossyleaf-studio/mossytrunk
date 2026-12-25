<script setup lang="ts" generic="Row">
import { computed, onBeforeUnmount, onMounted, onUpdated, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import LoadFailure from './LoadFailure.vue';
import TablePagination from './TablePagination.vue';
import { PAGE_SIZES, usePagination } from '../../composables/usePagination.ts';
import { queryNumber } from '../../../application/useQueryState.ts';

const props = withDefaults(defineProps<{
    items: Row[];
    pageSize?: number;
    rememberPage?: boolean;
    dense?: boolean;
    fit?: boolean;
    fixed?: boolean;
    pinFirst?: boolean;
    error?: Error | null | undefined;
}>(), { pageSize: 20, error: null });
const emit = defineEmits<{ retry: [] }>();
defineSlots<{ head?(): unknown; default(props: { rows: Row[] }): unknown; foot?(): unknown }>();
const pagination = usePagination(
    computed(() => props.items),
    props.pageSize,
    props.rememberPage ? { page: queryNumber('page', 1), pageSize: queryNumber('perPage', props.pageSize) } : undefined,
);
const { t } = useI18n();
const scroller = ref<HTMLElement | null>(null);
const wide = ref(false);
const unreachable = ref(false);
const measure = () => {
    const element = scroller.value;
    wide.value = element !== null && element.scrollWidth > element.clientWidth;
    unreachable.value = wide.value && !element?.querySelector('a[href], button:not(:disabled), input:not(:disabled), select, textarea, [tabindex]:not([tabindex="-1"])');
    element?.style.setProperty('--data-table-pinned', `${element.querySelector<HTMLElement>('tr > :first-child')?.offsetWidth ?? 0}px`);
};
const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(measure);
watch(scroller, (element) => {
    observer?.disconnect();
    if (element) [element, element.firstElementChild, element.querySelector('tr > :first-child')].forEach((node) => node && observer?.observe(node));
}, { flush: 'post' });
onMounted(measure);
onUpdated(measure);
onBeforeUnmount(() => observer?.disconnect());
const reveal = ({ target }: FocusEvent) => {
    if (props.pinFirst && wide.value && target instanceof HTMLElement && target.matches(':focus-visible')) target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
};
const showPagination = computed(() => !props.error && pagination.total.value > Math.min(PAGE_SIZES[0], props.pageSize));
</script>

<template>
    <div :class="['data-table', { 'data-table--dense': dense, 'data-table--fit': fit, 'data-table--fixed': fixed, 'data-table--pin-first': pinFirst }]">
        <LoadFailure v-if="error" :error="error" @retry="emit('retry')" />
        <div v-else ref="scroller" :class="['data-table__scroll', { 'data-table__scroll--wide': wide }]" @focusin="reveal" v-bind="unreachable ? { tabindex: 0, role: 'group', 'aria-label': t('ui.table.scrollable') } : {}">
            <table class="data-table__table">
                <thead class="data-table__head"><slot name="head" /></thead>
                <tbody class="data-table__body">
                    <slot :rows="pagination.pageItems.value" />
                </tbody>
                <tfoot v-if="$slots['foot']" class="data-table__foot"><slot name="foot" /></tfoot>
            </table>
        </div>
        <TablePagination
            v-if="showPagination"
            v-model:page-size="pagination.pageSize.value"
            :page="pagination.page.value"
            :from="pagination.from.value"
            :to="pagination.to.value"
            :total="pagination.total.value"
            @go="pagination.goTo"
        />
    </div>
</template>

<style scoped>
.data-table__scroll--wide {
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: var(--color-border-strong) transparent;
}

.data-table__table { width: 100%; min-width: 40rem; border-collapse: collapse; }
.data-table--fit .data-table__table { min-width: 0; }
.data-table--fixed .data-table__table { table-layout: fixed; }

.data-table :deep(th),
.data-table :deep(td) {
    height: 3rem;
    padding: 0 var(--space-4);
    text-align: left;
    border-bottom: 0.0625rem solid var(--color-border);
    vertical-align: middle;
}

.data-table :deep(th) {
    font-size: var(--font-size-sm);
    font-weight: 500;
    color: var(--color-muted);
    white-space: nowrap;
    border-bottom-color: var(--color-border-strong);
}

.data-table__head :deep(th) {
    position: sticky;
    top: 0;
    z-index: 1;
    height: 2.5rem;
    background: var(--color-surface);
    box-shadow: inset 0 -0.0625rem 0 var(--color-border-strong);
}

.data-table--dense :deep(th),
.data-table--dense :deep(td) { height: auto; padding: 0.4375rem var(--space-2); }

.data-table__body :deep(tr) { transition: background var(--transition); }
.data-table__body :deep(tr:hover) { background: var(--color-hover); }

.data-table :deep(.data-table__band > *) {
    height: 2.5rem;
    background: var(--color-bg);
    color: var(--color-ink);
    font-size: var(--font-size-md);
    font-weight: 600;
    white-space: normal;
}

.data-table__body :deep(.data-table__band:hover) { background: var(--color-bg); }

.data-table :deep(.data-table__cell--number) { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.data-table :deep(.data-table__cell--wrap) { overflow-wrap: anywhere; }
.data-table :deep(.data-table__cell--actions) { text-align: right; white-space: nowrap; }
.data-table :deep(.data-table__cell--actions > * + *) { margin-left: var(--space-3); }

.data-table :deep(.data-table__cell--truncate) {
    max-width: var(--column-max, 16rem);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.data-table :deep(.data-table__name),
.data-table :deep(.data-table__code) {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    line-height: 1.2;
}

.data-table :deep(.data-table__name) { font-size: var(--font-size-md); font-weight: 500; }
.data-table :deep(.data-table__code) { color: var(--color-muted); font-size: var(--font-size-2xs); letter-spacing: 0.02rem; }

.data-table__foot :deep(td) { font-weight: 700; border-bottom: none; }

:where(.data-table--pin-first .data-table__scroll--wide) :deep(tr) { background: var(--color-surface); }

.data-table--pin-first .data-table__scroll--wide { scroll-padding-left: var(--data-table-pinned); }
.data-table--pin-first .data-table__scroll--wide :deep(tr > :first-child *) { scroll-margin-left: calc(-1 * var(--data-table-pinned)); }

.data-table--pin-first .data-table__scroll--wide :deep(tr:not(.data-table__band) > :first-child) {
    position: sticky;
    left: 0;
    z-index: 1;
    background: inherit;
    box-shadow: inset -0.0625rem 0 0 var(--color-border);
}

.data-table--pin-first .data-table__scroll--wide .data-table__head :deep(tr > :first-child) {
    z-index: 2;
    box-shadow: inset 0 -0.0625rem 0 var(--color-border-strong), inset -0.0625rem 0 0 var(--color-border);
}

.data-table--pin-first :deep(.data-table__row--selected > :first-child) { box-shadow: inset 0.125rem 0 0 var(--color-accent); }
.data-table--pin-first .data-table__scroll--wide :deep(.data-table__row--selected > :first-child) { box-shadow: inset 0.125rem 0 0 var(--color-accent), inset -0.0625rem 0 0 var(--color-border); }

@media (width < 40rem) {
    .data-table--pin-first :deep(tr > :first-child > *) { min-width: 6rem; max-width: 8rem; overflow-wrap: break-word; }
}
</style>
