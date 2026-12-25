<script setup lang="ts">
import SortButton from './SortButton.vue';
import type { Direction } from '../../composables/useSort.ts';

withDefaults(defineProps<{ sort: Direction | 'none'; numeric?: boolean }>(), { numeric: false });
const emit = defineEmits<{ sort: [] }>();
</script>

<template>
    <th :aria-sort="sort" :class="{ 'data-table__cell--number': numeric }">
        <SortButton :sort="sort" :numeric="numeric" @sort="emit('sort')"><slot /></SortButton>
    </th>
</template>
