<script setup lang="ts" generic="Value extends string | number">
import { ToggleGroupRoot } from 'reka-ui';

const model = defineModel<Value>({ required: true });
const isChoice = (value: unknown): value is Value => typeof value === 'string' || typeof value === 'number';
const choose = (value: unknown) => { if (isChoice(value)) model.value = value; };
</script>

<template>
    <ToggleGroupRoot type="single" :model-value="model" @update:model-value="choose"><slot /></ToggleGroupRoot>
</template>
