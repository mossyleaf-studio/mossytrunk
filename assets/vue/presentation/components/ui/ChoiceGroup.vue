<script setup lang="ts">
import { ToggleGroupRoot } from 'reka-ui';

const model = defineModel<string | number>({ required: true });
const choose = (value: unknown) => { if (typeof value === 'string' || typeof value === 'number') model.value = value; };
</script>

<template>
    <ToggleGroupRoot type="single" :model-value="model" @update:model-value="choose"><slot /></ToggleGroupRoot>
</template>
