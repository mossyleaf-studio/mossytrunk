<script setup lang="ts">
import { computed } from 'vue';
import { I18nT, useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import EmptyState from '../ui/EmptyState.vue';
import ExternalItemRow from './ExternalItemRow.vue';
import { isToLink } from '../../../domain/serviceImport.ts';
import type { ExternalItem, LinkedLine } from '../../../domain/serviceImport.ts';
import type { ProductChoice } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{
    label: string;
    items: ExternalItem[];
    products: ProductChoice[];
    submit: (id: string, lines: LinkedLine[], outsideCatalogue: boolean) => Promise<unknown>;
    importing?: boolean | undefined;
    canImport?: boolean | undefined;
}>(), { importing: false, canImport: true });
const emit = defineEmits<{ linked: [item: ExternalItem]; reimport: [] }>();
const { t } = useI18n();

const unlinked = computed(() => props.items.filter(isToLink));
const linked = computed(() => props.items.filter((item) => !isToLink(item)));
</script>

<template>
    <div class="item-linker">
        <I18nT keypath="import.linker.intro" tag="p" class="item-linker__intro">
            <template #service>{{ label }}</template>
            <template #example><code>STI-MOUSSE</code></template>
        </I18nT>

        <section v-if="unlinked.length" :aria-label="t('import.linker.unlinked')">
            <ul class="item-linker__list">
                <ExternalItemRow v-for="item in unlinked" :key="item.id" :item="item" :products="products" :submit="submit" @linked="emit('linked', $event)" />
            </ul>
        </section>
        <EmptyState v-else>{{ t('import.linker.allLinked', { service: label }) }}</EmptyState>

        <details v-if="linked.length" class="item-linker__linked">
            <summary>{{ t('import.linker.linked', { count: linked.length }) }}</summary>
            <ul class="item-linker__list">
                <ExternalItemRow v-for="item in linked" :key="item.id" :item="item" :products="products" :submit="submit" @linked="emit('linked', $event)" />
            </ul>
        </details>

        <div v-if="canImport" class="actions-row">
            <BaseButton :loading="importing" @click="emit('reimport')">{{ t('import.linker.reimport', { service: label }) }}</BaseButton>
        </div>
    </div>
</template>

<style scoped>
.item-linker { display: flex; flex-direction: column; gap: var(--space-4); }
.item-linker__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.item-linker__intro code { padding: 0 var(--space-1); border-radius: var(--radius-sm); background: var(--color-bg); color: var(--color-ink); }
.item-linker__list { margin: 0; padding: 0; list-style: none; }
.item-linker__linked summary { color: var(--color-muted); cursor: pointer; }
</style>
