<script setup>
import SortButton from './SortButton.vue';

defineProps({
    sort: { type: String, required: true },
    numeric: { type: Boolean, default: false },
});
const emit = defineEmits(['sort']);
</script>

<template>
    <th :aria-sort="sort" :class="{ 'data-table__cell--number': numeric }">
        <SortButton :sort="sort" :numeric="numeric" @sort="emit('sort')"><slot /></SortButton>
    </th>
</template>
