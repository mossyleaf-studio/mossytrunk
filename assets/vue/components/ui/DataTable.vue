<script setup>
import { computed } from 'vue';
import { ScrollAreaRoot, ScrollAreaScrollbar, ScrollAreaThumb, ScrollAreaViewport } from 'reka-ui';
import LoadFailure from './LoadFailure.vue';
import TablePagination from './TablePagination.vue';
import { PAGE_SIZES, usePagination } from '../../composables/usePagination.ts';
import { queryNumber } from '../../composables/useQueryState.ts';

const props = defineProps({
    items: { type: Array, default: null },
    pageSize: { type: Number, default: 20 },
    rememberPage: { type: Boolean, default: false },
    dense: { type: Boolean, default: false },
    fit: { type: Boolean, default: false },
    fixed: { type: Boolean, default: false },
    error: { type: Error, default: null },
});
const emit = defineEmits(['retry']);
const pagination = usePagination(
    computed(() => props.items ?? []),
    props.pageSize,
    props.rememberPage ? { page: queryNumber('page', 1), pageSize: queryNumber('perPage', props.pageSize) } : undefined,
);
const paginated = computed(() => props.items !== null);
const showPagination = computed(() => !props.error && paginated.value && pagination.total.value > PAGE_SIZES[0]);
</script>

<template>
    <div :class="['data-table', { 'data-table--dense': dense, 'data-table--fit': fit, 'data-table--fixed': fixed }]">
        <LoadFailure v-if="error" :error="error" @retry="emit('retry')" />
        <ScrollAreaRoot v-else class="data-table__scroll" type="auto">
            <ScrollAreaViewport class="data-table__viewport">
                <table class="data-table__table">
                    <thead class="data-table__head"><slot name="head" /></thead>
                    <tbody class="data-table__body">
                        <slot v-if="paginated" :rows="pagination.pageItems.value" />
                        <slot v-else />
                    </tbody>
                    <tfoot v-if="$slots.foot" class="data-table__foot"><slot name="foot" /></tfoot>
                </table>
            </ScrollAreaViewport>
            <ScrollAreaScrollbar class="data-table__scrollbar" orientation="horizontal">
                <ScrollAreaThumb class="data-table__thumb" />
            </ScrollAreaScrollbar>
            <ScrollAreaScrollbar class="data-table__scrollbar data-table__scrollbar--vertical" orientation="vertical">
                <ScrollAreaThumb class="data-table__thumb" />
            </ScrollAreaScrollbar>
        </ScrollAreaRoot>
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
.data-table__scroll { position: relative; overflow: hidden; }
.data-table :deep(.data-table__scroll:has(.data-table__scrollbar:not(.data-table__scrollbar--vertical)) .data-table__viewport) { padding-bottom: var(--space-3); }
.data-table :deep(.data-table__viewport) { width: 100%; max-height: calc(100vh - 8rem); scroll-padding-top: 2.5rem; }

.data-table__scrollbar {
    display: flex;
    height: 0.5rem;
    padding: 0.0625rem;
    user-select: none;
    touch-action: none;
}

.data-table__scrollbar--vertical { flex-direction: column; width: 0.5rem; height: auto; }

.data-table__thumb {
    position: relative;
    flex: 1;
    border-radius: var(--radius-pill);
    background: var(--color-border-strong);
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
</style>
