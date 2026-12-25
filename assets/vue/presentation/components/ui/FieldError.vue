<script setup lang="ts">
defineSlots<{ default?(): unknown }>();
</script>

<template>
    <span class="field-error" role="alert"><slot /></span>
</template>

<style scoped>
.field-error { display: block; color: var(--color-danger); font-size: var(--font-size-md); overflow-wrap: anywhere; }
</style>
