<script setup>
import { provideModalDirty } from '../../composables/dirtyForms.ts';
import BaseModal from './BaseModal.vue';

const open = defineModel('open', { type: Boolean, required: true });
const dirty = provideModalDirty();
</script>

<template>
    <BaseModal v-model:open="open" :dirty="dirty">
        <slot />
    </BaseModal>
</template>
