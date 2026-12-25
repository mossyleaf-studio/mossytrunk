<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(defineProps<{ tracks?: string }>(), { tracks: '1 1' });

const columns = computed(() => props.tracks.split(' ').map((weight) => `minmax(0, ${weight}fr)`).join(' '));
</script>

<template>
    <div class="form-row" :style="{ '--form-row-columns': columns }"><slot /></div>
</template>

<style scoped>
.form-row { display: grid; grid-template-columns: var(--form-row-columns); gap: var(--space-3) var(--space-4); }
.form-row > :slotted(.form-field) { display: grid; grid-row: span 2; grid-template-rows: subgrid; row-gap: var(--space-1); }

@container form (max-width: 28rem) {
    .form-row { grid-template-columns: minmax(0, 1fr); }
}
</style>
