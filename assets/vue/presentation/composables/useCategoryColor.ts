import { present } from '../../domain/present.ts';
import { computed } from 'vue';
import { t } from '../../i18n/index.ts';
import type { Category } from '../../domain/product.ts';
import { useCategories } from '../../application/useCategories.ts';

export const CATEGORY_COLORS = [
    { value: '#5b7f3a', name: 'moss' },
    { value: '#b5654a', name: 'terracotta' },
    { value: '#4f6d8f', name: 'slate' },
    { value: '#c29a2e', name: 'ochre' },
    { value: '#8a6d8f', name: 'lavender' },
    { value: '#2f7f7a', name: 'teal' },
    { value: '#7a5238', name: 'walnut' },
    { value: '#c07a8a', name: 'dustyRose' },
    { value: '#a3485a', name: 'raspberry' },
    { value: '#6b7a2f', name: 'olive' },
    { value: '#3f5a4c', name: 'fir' },
    { value: '#9c7b5b', name: 'sand' },
];

export const customColorLabel = (color: string) => t('products.colors.customNamed', { color: color.toUpperCase() });

export function availableCategoryColors(categories: Pick<Category, 'color'>[], ...extra: (string | null | undefined)[]) {
    const known = new Set(CATEGORY_COLORS.map((color) => color.value));
    const custom = [...categories.map((category) => category.color), ...extra]
        .filter((color): color is string => Boolean(color))
        .map((color) => color.toLowerCase())
        .filter((color) => !known.has(color) && known.add(color));

    return [...CATEGORY_COLORS.map(({ value, name }) => ({ value, label: t(`products.colors.${name}`) })), ...custom.map((color) => ({ value: color, label: customColorLabel(color) }))];
}

export const nextCategoryColor = (categories: unknown[]) => present(CATEGORY_COLORS[categories.length % CATEGORY_COLORS.length]).value;

export function categoryColors(categories: Pick<Category, 'name' | 'color'>[]) {
    return new Map(categories.map((category) => [category.name, category.color]));
}

export function useCategoryColors() {
    const { categories, load } = useCategories();
    const colors = computed(() => categoryColors(categories.value));

    return { colors, load };
}
