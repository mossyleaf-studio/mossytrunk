<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import CategoryMark from '../ui/CategoryMark.vue';
import { formatCents } from '../../../i18n/useMoney.ts';
import type { Dashboard } from '../../../domain/dashboard.ts';

const props = defineProps<{
    products: Dashboard['products'];
    categories: Dashboard['categories'];
    categoryColors: Map<string | null, string>;
}>();

const { t } = useI18n();

const withShares = <R extends { sales: number }>(rows: R[]) => {
    const top = Math.max(1, ...rows.map((row) => row.sales));
    return rows.map((row) => ({ ...row, share: `${(row.sales / top) * 100}%` }));
};

const groups = computed(() => [
    { key: 'products', title: 'dashboard.bestSellers.products', rows: withShares(props.products.map((product) => ({ key: product.id, ...product, color: props.categoryColors.get(product.categoryName) }))) },
    { key: 'categories', title: 'dashboard.bestSellers.categories', rows: withShares(props.categories.map((category) => ({ key: category.name ?? '', ...category, name: category.name ?? t('dashboard.bestSellers.noCategory'), color: props.categoryColors.get(category.name) }))) },
]);
</script>

<template>
    <div class="best-sellers">
        <section v-for="group in groups" :key="group.key" :aria-labelledby="`best-sellers-${group.key}`">
            <h3 :id="`best-sellers-${group.key}`" class="best-sellers__heading">{{ t(group.title) }}</h3>
            <ol class="best-sellers__list">
                <li v-for="row in group.rows" :key="row.key" class="best-sellers__item">
                    <span class="best-sellers__name" :title="row.name"><CategoryMark :color="row.color" /><span class="best-sellers__label">{{ row.name }}</span></span>
                    <span class="best-sellers__quantity">{{ t('dashboard.bestSellers.sold', row.quantity) }}</span>
                    <span class="best-sellers__sales">{{ formatCents(row.sales) }}</span>
                    <span class="best-sellers__bar" :style="{ width: row.share, background: row.color }" aria-hidden="true" />
                </li>
            </ol>
        </section>
    </div>
</template>

<style scoped>
.best-sellers { display: flex; flex-direction: column; gap: var(--space-5); }

.best-sellers__heading { margin: 0 0 var(--space-2); color: var(--color-muted); }
.best-sellers__list { display: flex; flex-direction: column; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }

.best-sellers__item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto 6.5rem;
    align-items: baseline;
    column-gap: var(--space-3);
    row-gap: 0.1875rem;
}

.best-sellers__name { display: flex; align-items: center; gap: var(--space-2); min-width: 0; white-space: nowrap; }
.best-sellers__label { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
.best-sellers__quantity { color: var(--color-muted); font-size: var(--font-size-md); font-variant-numeric: tabular-nums; }
.best-sellers__sales { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
.best-sellers__bar { grid-column: 1 / -1; height: 0.25rem; border-radius: 0.125rem; background: var(--color-border-strong); }
</style>
