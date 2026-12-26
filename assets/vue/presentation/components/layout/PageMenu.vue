<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { DropdownMenuArrow, DropdownMenuContent, DropdownMenuItem, DropdownMenuPortal, DropdownMenuRoot, DropdownMenuTrigger } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';

defineProps<{
    items: ({ label: string; href: string; download?: boolean } | { label: string; href?: undefined; select: () => void })[];
}>();
const { t } = useI18n();
</script>

<template>
    <DropdownMenuRoot v-if="items.length">
        <DropdownMenuTrigger as-child>
            <BaseButton variant="secondary">{{ t('common.more') }} <ChevronDown size="1rem" aria-hidden="true" /></BaseButton>
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent class="popover page-menu" align="end" :side-offset="4">
                <template v-for="item in items" :key="item.label">
                    <DropdownMenuItem v-if="item.href" as-child class="popover__item">
                        <a :href="item.href" :download="item.download ? '' : undefined" :data-turbo="item.download ? 'false' : undefined">{{ item.label }}</a>
                    </DropdownMenuItem>
                    <DropdownMenuItem v-else class="popover__item" @select="'select' in item && item.select()">{{ item.label }}</DropdownMenuItem>
                </template>
                <DropdownMenuArrow :width="0" :height="0" />
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>

<style>
.page-menu { min-width: 12rem; padding: var(--space-1); }
.page-menu .popover__item { text-decoration: none; }
</style>
