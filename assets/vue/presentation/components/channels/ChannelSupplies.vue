<script setup lang="ts">
import { computed } from 'vue';
import { ToggleGroupItem, ToggleGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import EmptyState from '../ui/EmptyState.vue';
import type { ProductChoice } from '../../../domain/product.ts';

const props = defineProps<{ supplies: Pick<ProductChoice, 'id' | 'displayName'>[]; offered: { id: string }[] }>();
const emit = defineEmits<{ change: [ids: string[]] }>();
const { t } = useI18n();

const offeredIds = computed(() => props.offered.map((supply) => supply.id));

function change(ids: unknown) {
    if (Array.isArray(ids)) emit('change', ids.filter((id): id is string => typeof id === 'string'));
}
</script>

<template>
    <EmptyState v-if="supplies.length === 0">
        <a href="/products?kind=supply">{{ t('channels.supplies.none') }}</a>
    </EmptyState>
    <ToggleGroupRoot
        v-else
        :model-value="offeredIds"
        type="multiple"
        class="channel-supplies"
        :aria-label="t('channels.supplies.title')"
        @update:model-value="change"
    >
        <ToggleGroupItem v-for="supply in supplies" :key="supply.id" :value="supply.id" class="chip chip--name">{{ supply.displayName }}</ToggleGroupItem>
    </ToggleGroupRoot>
</template>

<style scoped>
.channel-supplies { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
