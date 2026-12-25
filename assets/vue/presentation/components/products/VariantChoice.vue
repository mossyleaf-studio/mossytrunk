<script setup lang="ts">
import { computed } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import ChoiceGroup from '../ui/ChoiceGroup.vue';

const props = withDefaults(defineProps<{ options: string[]; none?: string | null | undefined }>(), { none: null });
const model = defineModel<string>({ default: '' });

const NONE = '__none__';
const chosen = computed({
    get: () => model.value || (props.none ? NONE : ''),
    set: (value: string) => { model.value = value === NONE ? '' : value; },
});
</script>

<template>
    <ChoiceGroup v-model="chosen" class="variant-choice">
        <ToggleGroupItem v-if="none" :value="NONE" class="chip chip--name">{{ none }}</ToggleGroupItem>
        <ToggleGroupItem v-for="option in options" :key="option" :value="option" class="chip chip--name">{{ option }}</ToggleGroupItem>
    </ChoiceGroup>
</template>

<style scoped>
.variant-choice { display: flex; flex-wrap: wrap; gap: var(--space-1); }
</style>
