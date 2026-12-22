<script setup lang="ts">
import { Pencil, Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import IconButton from '../ui/IconButton.vue';

defineProps<{ note: string | null }>();
defineEmits<{ edit: [] }>();

const { t } = useI18n();
</script>

<template>
    <BaseCard v-if="note" :title="t('orders.note.title')">
        <template #actions>
            <IconButton :icon="Pencil" :label="t('orders.note.edit')" @click="$emit('edit')" />
        </template>
        <p class="order-note">{{ note }}</p>
    </BaseCard>
    <BaseButton v-else variant="ghost" class="order-note__add" @click="$emit('edit')"><Plus size="1rem" aria-hidden="true" /> {{ t('orders.note.add') }}</BaseButton>
</template>

<style scoped>
.order-note { margin: 0; white-space: pre-line; overflow-wrap: anywhere; font-style: italic; }
.order-note__add { align-self: flex-start; }
</style>
